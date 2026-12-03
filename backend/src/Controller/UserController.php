<?php
namespace App\Controller;

use App\Club\ClubContext;
use App\Entity\{Membership, Section, User};
use App\Service\{Presenter, UserImporter, UserManager};
use App\Training\Mft;
use App\Security\Impersonation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, BadRequestHttpException, ConflictHttpException};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Gestion des comptes encadrants : réservée aux administrateurs. */
#[Route('/api/users'), IsGranted('ROLE_ADMIN')]
class UserController extends ApiController
{
    #[Route('', methods: 'GET')]
    public function list(EntityManagerInterface $em): JsonResponse
    {
        // Sections encadrées par chaque compte
        $led = [];
        foreach ($em->getRepository(Section::class)->findBy([], ['name' => 'ASC']) as $s) {
            foreach ($s->getInstructors() as $i) $led[$i->getId()][] = ['id' => $s->getId(), 'name' => $s->getName(), 'color' => $s->getColor()];
        }
        // membres du club courant (filtre « club »)
        $users = array_map(fn (Membership $m) => $m->getUser(), $em->getRepository(Membership::class)->findAll());
        usort($users, fn (User $a, User $b) => strcmp($a->getName(), $b->getName()));
        return $this->json(array_map(fn (User $u) => $this->present($u) + ['sections' => $led[$u->getId()] ?? []], $users));
    }

    /**
     * {"email","name","password","roles":["ROLE_PLANNING","ROLE_TRAINING"]} (ROLE_ADMIN, ROLE_VIEWER).
     * E-mail déjà connu (compte d'un autre club) : le compte est rattaché au club, sans changer son nom ni son mot de passe.
     */
    #[Route('', methods: 'POST')]
    public function create(Request $req, UserManager $users, EntityManagerInterface $em, ClubContext $clubs): JsonResponse
    {
        $d = $this->body($req);
        $this->required($d, 'email', 'name');
        $email = mb_strtolower(trim((string) $d['email']));
        $existing = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existing) {
            if ($existing->membership()) throw new ConflictHttpException('Ce compte fait déjà partie du club');
            $existing->setRoles((array) ($d['roles'] ?? []));
            $this->applyClub($existing, $d);
            $em->flush();
            return $this->json($this->present($existing) + ['joined' => true], 201);
        }
        $this->required($d, 'password');
        $user = $users->create($d['email'], $d['name'], $d['password'], (array) ($d['roles'] ?? []));
        $this->applyPersonal($user, $d);
        $this->applyClub($user, $d);
        $em->flush();
        return $this->json($this->present($user), 201);
    }

    /**
     * Import de comptes depuis un tableur (lu par le navigateur) : {"rows":[{line, email, name, phone, level, role, tsi, sections}],
     * "update": false, "dryRun": true}. 50 lignes au plus par appel (le navigateur envoie par lots).
     */
    #[Route('/import', methods: 'POST')]
    public function import(Request $req, UserImporter $importer): JsonResponse
    {
        $d = $this->body($req);
        $rows = array_values(array_filter((array) ($d['rows'] ?? []), 'is_array'));
        if (!$rows) throw new BadRequestHttpException('Aucune ligne à importer');
        if (count($rows) > UserImporter::MAX_ROWS) throw new BadRequestHttpException(sprintf('%d lignes au plus par envoi', UserImporter::MAX_ROWS));
        return $this->json($importer->import($rows, (bool) ($d['update'] ?? false), (bool) ($d['dryRun'] ?? true), $this->getUser()));
    }

    /** « Voir en tant que » : jeton de connexion au nom de ce compte, en lecture seule, valable 1 heure. */
    #[Route('/{id}/impersonate', methods: 'POST', requirements: ['id' => '\d+'])]
    public function impersonate(User $user, Impersonation $impersonation): JsonResponse
    {
        $this->member($user);
        return $this->json(['token' => $impersonation->start($this->getUser(), $user), 'user' => $this->present($user), 'expiresIn' => Impersonation::TTL]);
    }

    /**
     * {"name"?, "email"?, "phone"?, "password"?, "level"?: "E1"…"E4"|null, "tsi"?} : données personnelles, modifiables
     * seulement si le compte n'appartient qu'à ce club (ou par le super administrateur) ;
     * {"roles"?, "active"?, "dp"?, "canIssue"?} : propres au club.
     */
    #[Route('/{id}', methods: 'PUT')]
    public function update(User $user, Request $req, UserManager $users, EntityManagerInterface $em, ClubContext $clubs): JsonResponse
    {
        $m = $this->member($user);
        $d = $this->body($req);
        $self = $user === $this->getUser();
        $wasActiveAdmin = $user->isAdmin() && $m->isActive();

        $personal = array_intersect_key($d, array_flip(['name', 'email', 'phone', 'password', 'level', 'tsi']));
        if ($personal && !$self && !$this->getUser()->isSuperAdmin() && count($clubs->unfiltered(fn () => $em->getRepository(Membership::class)->findBy(['user' => $user]))) > 1) {
            // compte partagé : ses données personnelles regardent aussi les autres clubs
            $changed = $this->personalChanges($user, $personal);
            if ($changed) throw new AccessDeniedHttpException('Ce compte appartient aussi à d\'autres clubs : son nom, son e-mail, son téléphone, son mot de passe et ses qualifications se modifient dans « Mon compte » ou par le super administrateur.');
        } else {
            $users->updateProfile($user, array_intersect_key($d, array_flip(['name', 'email', 'phone'])));
            if (!empty($d['password'])) $users->setPassword($user, $d['password']);
            $this->applyPersonal($user, $d);
        }
        if (isset($d['roles'])) $user->setRoles((array) $d['roles']);
        if (isset($d['active'])) {
            if ($self && !$d['active']) throw new BadRequestHttpException('Vous ne pouvez pas désactiver votre propre compte');
            $m->setActive((bool) $d['active']); // désactivé dans ce club seulement
        }
        $this->applyClub($user, $d);

        if ($wasActiveAdmin && !($user->isAdmin() && $m->isActive()) && $users->countActiveAdmins() <= 1) {
            throw new BadRequestHttpException('Il doit rester au moins un administrateur actif dans le club');
        }
        $em->flush();
        return $this->json($this->present($user));
    }

    /** Données personnelles réellement modifiées (le formulaire renvoie aussi les valeurs inchangées). */
    private function personalChanges(User $u, array $d): array
    {
        $current = ['name' => $u->getName(), 'email' => $u->getEmail(), 'phone' => $u->getPhone() ?? '', 'level' => $u->getLevel() ?? '', 'tsi' => $u->isTsi()];
        $changed = [];
        foreach ($d as $k => $v) {
            if ($k === 'password') { if (!empty($v)) $changed[] = $k; continue; }
            $new = $k === 'tsi' ? (bool) $v : ($k === 'email' ? mb_strtolower(trim((string) $v)) : trim((string) ($v ?? '')));
            if ($new !== $current[$k]) $changed[] = $k;
        }
        return $changed;
    }

    /** Appartenance du compte au club courant, sinon 404 (un administrateur ne voit que les comptes de son club). */
    private function member(User $user): Membership
    {
        return $user->membership() ?? throw $this->createNotFoundException('Compte introuvable dans ce club');
    }

    private function present(User $u): array
    {
        return Presenter::user($u) + ['otherClubs' => $u->getMemberships()->count() > 1];
    }

    /** Qualifications personnelles : niveau d'encadrement (E1 à E4), tuteur de stage initiateur. */
    private function applyPersonal(User $user, array $d): void
    {
        if (array_key_exists('level', $d)) {
            if ($d['level'] !== null && $d['level'] !== '' && !in_array($d['level'], Mft::LEVELS, true)) throw new BadRequestHttpException('Niveau d\'encadrement invalide (E1 à E4)');
            $user->setLevel($d['level'] ?: null);
        }
        if (isset($d['tsi'])) $user->setTsi((bool) $d['tsi']);
    }

    /** Propre au club : délivrance du N1 (président), case DP. */
    private function applyClub(User $user, array $d): void
    {
        if (isset($d['canIssue'])) $user->setCanIssue((bool) $d['canIssue']);
        if (isset($d['dp'])) $user->setDp((bool) $d['dp']);
    }
}
