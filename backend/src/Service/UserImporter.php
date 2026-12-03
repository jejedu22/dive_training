<?php
namespace App\Service;

use App\Entity\{Section, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Import de comptes encadrants depuis un tableau (CSV / Excel lu par le navigateur).
 * Chaque ligne : email, name, phone?, level? (E1-E4, initiateur, MF1, MF2), role? (encadrant, planning, pédagogie, administrateur, consultation — plusieurs possibles ; « référent » = planning + pédagogie),
 * tsi? (oui/non), dp? (oui/non : peut être directeur de plongée), sections? (noms séparés par « ; » ou « , »).
 * Un e-mail déjà connu dans un autre club : le compte est rattaché au club (action « join »).
 * dryRun : vérifie tout sans rien enregistrer. Sinon crée les comptes (mot de passe provisoire généré, renvoyé une seule fois)
 * et, si $update, met à jour les comptes existants (nom, téléphone, niveau, TSI, rôle, sections ajoutées).
 */
final class UserImporter
{
    public const MAX_ROWS = 50;

    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher, private UserManager $users) {}

    /** @return array{results: list<array>, created: int, updated: int, skipped: int, errors: int} */
    public function import(array $rows, bool $update, bool $dryRun, User $by): array
    {
        $sections = [];
        foreach ($this->em->getRepository(Section::class)->findAll() as $s) $sections[$this->norm($s->getName())] = $s;
        $seen = [];
        $results = [];
        $count = ['created' => 0, 'joined' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

        foreach ($rows as $i => $raw) {
            $line = (int) ($raw['line'] ?? $i + 1);
            $r = ['line' => $line, 'email' => null, 'name' => null, 'action' => 'error', 'messages' => [], 'password' => null];
            try {
                $name = trim(preg_replace('/\s+/', ' ', (string) ($raw['name'] ?? '')));
                $r['name'] = $name;
                $email = mb_strtolower(trim((string) ($raw['email'] ?? '')));
                $r['email'] = $email;
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException($email === '' ? 'E-mail manquant' : 'E-mail invalide');
                if (isset($seen[$email])) throw new \InvalidArgumentException("E-mail en double dans le fichier (ligne {$seen[$email]})");
                $seen[$email] = $line;

                $phone = trim((string) ($raw['phone'] ?? ''));
                if ($phone !== '' && preg_match('/^\d{9}$/', $phone)) $phone = '0' . $phone; // 06… lu comme nombre par Excel
                if ($phone !== '' && !preg_match('/^[0-9+().\s-]{6,30}$/', $phone)) throw new \InvalidArgumentException("Téléphone invalide : $phone");
                $level = $this->level((string) ($raw['level'] ?? ''));
                $roles = $this->roles((string) ($raw['role'] ?? ''));
                $tsi = $this->bool($raw['tsi'] ?? null, 'TSI');
                $dp = $this->bool($raw['dp'] ?? null, 'DP');
                $wanted = [];
                foreach (preg_split('/[;,|]/', (string) ($raw['sections'] ?? '')) as $sn) {
                    if (trim($sn) === '') continue;
                    if (isset($sections[$this->norm($sn)])) $wanted[] = $sections[$this->norm($sn)];
                    else $r['messages'][] = 'Section inconnue ignorée : ' . trim($sn);
                }

                $existing = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
                if ($existing && !$existing->membership()) {
                    // compte d'un autre club : rattaché à ce club, sans toucher à ses données personnelles
                    $r['action'] = 'join';
                    $r['messages'][] = 'Compte existant (autre club) : ajouté au club';
                    if (!$dryRun) {
                        $existing->setRoles($roles ?? []);
                        if ($dp !== null) $existing->setDp($dp);
                        foreach ($wanted as $s) $s->addInstructor($existing);
                    }
                    $count['joined']++;
                } elseif ($existing) {
                    if (!$update) { $r['action'] = 'skip'; $r['messages'][] = 'Compte déjà existant'; $count['skipped']++; $results[] = $r; continue; }
                    $r['action'] = 'update';
                    if (!$dryRun) {
                        // données personnelles : seulement pour un compte de ce seul club
                        if ($existing->getMemberships()->count() <= 1 || $by->isSuperAdmin()) {
                            if ($name !== '') $existing->setName(mb_substr($name, 0, 120));
                            if ($phone !== '') $existing->setPhone($phone);
                            if ($level !== false) $existing->setLevel($level);
                            if ($tsi !== null) $existing->setTsi($tsi);
                        }
                        if ($dp !== null) $existing->setDp($dp);
                        // rôle : jamais sur son propre compte, et sans retirer le dernier administrateur
                        if ($roles !== null && $existing !== $by && !($existing->isAdmin() && !in_array('ROLE_ADMIN', $roles, true) && $this->users->countActiveAdmins() <= 1)) $existing->setRoles($roles);
                        foreach ($wanted as $s) $s->addInstructor($existing);
                    }
                    $count['updated']++;
                } else {
                    if ($name === '') throw new \InvalidArgumentException('Nom manquant');
                    if (mb_strlen($name) > 120) throw new \InvalidArgumentException('Nom : 120 caractères maximum');
                    $r['action'] = 'create';
                    if (!$dryRun) {
                        $password = self::password();
                        $u = (new User())->setEmail($email)->setName($name)->setRoles($roles ?? [])->setPhone($phone ?: null)->setLevel($level ?: null)->setTsi((bool) $tsi)->setDp((bool) $dp);
                        $u->setPassword($this->hasher->hashPassword($u, $password));
                        $this->em->persist($u);
                        foreach ($wanted as $s) $s->addInstructor($u);
                        $r['password'] = $password;
                    }
                    $count['created']++;
                }
            } catch (\InvalidArgumentException $e) {
                $r['action'] = 'error';
                $r['messages'][] = $e->getMessage();
                $count['errors']++;
            }
            $results[] = $r;
        }
        if (!$dryRun) $this->em->flush();
        return ['results' => $results] + $count;
    }

    /** Mot de passe provisoire lisible (sans caractères ambigus). */
    public static function password(int $length = 12): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < $length; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
        return $out;
    }

    private function norm(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $s))));
    }

    /** null/'' = non renseigné (false : ne rien changer), sinon E1..E4. */
    private function level(string $v): string|false|null
    {
        $v = $this->norm($v);
        if ($v === '') return false;
        $map = ['e1' => 'E1', 'initiateur' => 'E1', 'e2' => 'E2', 'e3' => 'E3', 'mf1' => 'E3', 'e4' => 'E4', 'mf2' => 'E4'];
        if (!isset($map[$v])) throw new \InvalidArgumentException("Niveau inconnu : $v (E1 à E4, initiateur, MF1, MF2)");
        return $map[$v];
    }

    /** null = non renseigné. Plusieurs droits séparés par « , », « ; », « + », « / » ou « et ». */
    private function roles(string $v): ?array
    {
        $v = $this->norm($v);
        if ($v === '') return null;
        $roles = [];
        foreach (preg_split('/\s*[,;+\/]\s*|\s+et\s+/', $v) as $part) {
            $roles = [...$roles, ...match (true) {
                in_array($part, ['encadrant', 'encadrante', 'moniteur', 'instructeur', ''], true) => [],
                in_array($part, ['planning', 'planification', 'piscine'], true) => ['ROLE_PLANNING'],
                in_array($part, ['pedagogie', 'technique', 'responsable technique'], true) => ['ROLE_TRAINING'],
                in_array($part, ['referent', 'referente'], true) => ['ROLE_PLANNING', 'ROLE_TRAINING'], // ancien rôle
                in_array($part, ['admin', 'administrateur', 'administratrice', 'administration'], true) => ['ROLE_ADMIN'],
                in_array($part, ['consultation', 'lecture', 'lecture seule'], true) => ['ROLE_VIEWER'],
                default => throw new \InvalidArgumentException("Rôle inconnu : $part (encadrant, planning, pédagogie, administrateur, consultation)"),
            }];
        }
        return array_values(array_unique($roles));
    }

    private function bool(mixed $v, string $label): ?bool
    {
        $v = $this->norm((string) ($v ?? ''));
        if ($v === '') return null;
        if (in_array($v, ['oui', 'o', 'x', '1', 'vrai', 'true', 'yes'], true)) return true;
        if (in_array($v, ['non', 'n', '0', 'faux', 'false', 'no'], true)) return false;
        throw new \InvalidArgumentException("$label : oui ou non (« $v »)");
    }
}
