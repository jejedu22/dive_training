<?php
namespace App\Controller;

use App\Entity\ClubRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException, TooManyRequestsHttpException};
use Symfony\Component\Routing\Attribute\Route;

/**
 * Site public (sans compte) : identité de l'éditeur pour les mentions légales et formulaire de demande de création de club.
 * Les informations légales viennent de l'environnement (LEGAL_*), à renseigner par l'exploitant de l'instance.
 */
#[Route('/api/site')]
class SiteController extends ApiController
{
    public const AFFILIATIONS = ['FFESSM', 'FSGT', 'UCPA', 'ANMP', 'Autre', 'Aucune'];
    /** Demandes acceptées par e-mail et par jour, et au total par jour (limite le spam). */
    private const PER_EMAIL_PER_DAY = 3;
    private const PER_DAY = 50;

    public function __construct(private EntityManagerInterface $em) {}

    public static function env(string $name): ?string
    {
        $v = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);
        $v = is_string($v) ? trim($v) : '';
        return $v === '' ? null : $v;
    }

    #[Route('/info', methods: 'GET')]
    public function info(): JsonResponse
    {
        $e = fn (string $n) => self::env('LEGAL_' . $n);
        return $this->json([
            'name' => 'Dive Training',
            'publisher' => ['name' => $e('PUBLISHER'), 'status' => $e('STATUS'), 'address' => $e('ADDRESS'), 'siret' => $e('SIRET'),
                'email' => $e('EMAIL'), 'director' => $e('DIRECTOR')],
            'host' => ['name' => $e('HOST'), 'address' => $e('HOST_ADDRESS'), 'contact' => $e('HOST_CONTACT')],
            'dpoEmail' => $e('DPO_EMAIL') ?? $e('EMAIL'),
            'affiliations' => self::AFFILIATIONS,
            'updatedAt' => $e('UPDATED_AT'),
        ]);
    }

    /**
     * Demande de création de club, traitée par le super administrateur :
     * {"clubName","city"?,"affiliation"?,"contactName","email","phone"?,"message"?,"consent":true,"website":""}
     * "website" est un champ piège invisible : rempli, la demande est ignorée (réponse identique, pour ne rien apprendre aux robots).
     */
    #[Route('/club-requests', methods: 'POST')]
    public function request(Request $req): JsonResponse
    {
        $d = $this->body($req);
        if (trim((string) ($d['website'] ?? '')) !== '') return $this->json(['ok' => true], 201);
        if (($d['consent'] ?? false) !== true) throw new BadRequestHttpException('Merci d\'accepter le traitement de vos données pour que nous puissions vous recontacter');
        $email = mb_strtolower(trim((string) ($d['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) throw new BadRequestHttpException('Adresse e-mail invalide');

        $since = new \DateTimeImmutable('-1 day');
        $count = function (?string $email) use ($since): int {
            $qb = $this->em->createQueryBuilder()->select('COUNT(r.id)')->from(ClubRequest::class, 'r')
                ->where('r.createdAt > :since')->setParameter('since', $since);
            if ($email !== null) $qb->andWhere('r.email = :email')->setParameter('email', $email);
            return (int) $qb->getQuery()->getSingleScalarResult();
        };
        if ($count($email) >= self::PER_EMAIL_PER_DAY || $count(null) >= self::PER_DAY) {
            throw new TooManyRequestsHttpException(3600, 'Trop de demandes : réessayez plus tard');
        }

        $r = new ClubRequest($this->text($d['clubName'] ?? '', 120, 'Nom du club', true), $this->text($d['contactName'] ?? '', 120, 'Votre nom', true), $email);
        $r->setCity($this->text($d['city'] ?? '', 120, 'Ville'));
        $aff = $this->text($d['affiliation'] ?? '', 30, 'Fédération');
        if ($aff !== null && !in_array($aff, self::AFFILIATIONS, true)) throw new BadRequestHttpException('Fédération inconnue');
        $r->setAffiliation($aff);
        $phone = $this->text($d['phone'] ?? '', 30, 'Téléphone');
        if ($phone !== null && !preg_match('/^[0-9 +().-]{6,30}$/', $phone)) throw new BadRequestHttpException('Téléphone invalide');
        $r->setPhone($phone);
        $r->setMessage($this->text($d['message'] ?? '', 2000, 'Message'));
        $this->em->persist($r);
        $this->em->flush();
        return $this->json(['ok' => true], 201);
    }

    private function text(mixed $v, int $max, string $label, bool $required = false): ?string
    {
        $v = trim(strip_tags((string) $v));
        if ($v === '') {
            if ($required) throw new BadRequestHttpException("Champ requis : $label");
            return null;
        }
        if (mb_strlen($v) > $max) throw new BadRequestHttpException("$label : $max caractères maximum");
        return $v;
    }
}
