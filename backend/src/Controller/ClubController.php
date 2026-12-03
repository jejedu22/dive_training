<?php
namespace App\Controller;

use App\Club\{ClubContext, ClubService};
use App\Entity\{Club, ClubRequest, Diver, Membership, Section, User};
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException, ConflictHttpException};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Clubs : réservé au super administrateur (création, renommage, archivage, premier administrateur). */
#[Route('/api/clubs'), IsGranted('ROLE_SUPER_ADMIN')]
class ClubController extends ApiController
{
    public function __construct(private EntityManagerInterface $em, private ClubContext $context, private ClubService $clubs) {}

    #[Route('', methods: 'GET')]
    public function list(): JsonResponse
    {
        return $this->json(array_map(fn (Club $c) => $this->present($c), $this->em->getRepository(Club::class)->findBy([], ['name' => 'ASC'])));
    }

    /**
     * Nouveau club, avec ses cursus (copie des cursus de référence) et son premier administrateur :
     * {"name":"Club X","admin":{"email","name","password"},"requestId"?} — e-mail déjà connu : le compte est rattaché au club.
     * "requestId" : demande de création à l'origine du club, marquée acceptée.
     */
    #[Route('', methods: 'POST')]
    public function create(Request $req, UserManager $users): JsonResponse
    {
        $d = $this->body($req);
        $a = (array) ($d['admin'] ?? []);
        $email = mb_strtolower(trim((string) ($a['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new BadRequestHttpException('E-mail du premier administrateur invalide');
        $existing = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$existing && (trim((string) ($a['name'] ?? '')) === '' || empty($a['password']))) throw new BadRequestHttpException('Nouveau compte : nom et mot de passe requis');

        $request = isset($d['requestId']) ? $this->em->find(ClubRequest::class, (int) $d['requestId']) : null;
        if (isset($d['requestId']) && (!$request || $request->getStatus() !== ClubRequest::NEW)) throw new BadRequestHttpException('Demande introuvable ou déjà traitée');

        $club = $this->clubs->create((string) ($d['name'] ?? ''));
        $request?->handle(ClubRequest::ACCEPTED, $this->getUser()->getName(), $club);
        $previous = ClubContext::club();
        $this->context->enter($club);
        try {
            if ($existing) {
                $existing->setRoles(['ROLE_ADMIN']);
                $this->em->flush();
            } else {
                $users->create($email, (string) $a['name'], (string) $a['password'], ['ROLE_ADMIN']);
            }
        } finally {
            $this->context->enter($previous);
        }
        return $this->json($this->present($club) + ['adminJoined' => (bool) $existing], 201);
    }

    /** Demandes de création de club (formulaire public), les plus récentes d'abord. */
    #[Route('/requests', methods: 'GET')]
    public function requests(): JsonResponse
    {
        return $this->json(array_map(fn (ClubRequest $r) => $this->presentRequest($r),
            $this->em->getRepository(ClubRequest::class)->findBy([], ['createdAt' => 'DESC'], 200)));
    }

    /** Refuser une demande, ou la remettre en attente : {"status":"rejected"|"new"}. L'acceptation passe par la création du club. */
    #[Route('/requests/{id}', methods: 'PUT', requirements: ['id' => '\d+'])]
    public function handleRequest(ClubRequest $r, Request $req): JsonResponse
    {
        $status = (string) ($this->body($req)['status'] ?? '');
        if (!in_array($status, [ClubRequest::REJECTED, ClubRequest::NEW], true)) throw new BadRequestHttpException('Statut invalide');
        if ($r->getStatus() === ClubRequest::ACCEPTED) throw new ConflictHttpException('Demande déjà acceptée : le club existe');
        $r->handle($status, $this->getUser()->getName());
        $this->em->flush();
        return $this->json($this->presentRequest($r));
    }

    /** Suppression d'une demande (droit à l'effacement du demandeur). */
    #[Route('/requests/{id}', methods: 'DELETE', requirements: ['id' => '\d+'])]
    public function deleteRequest(ClubRequest $r): JsonResponse
    {
        $this->em->remove($r);
        $this->em->flush();
        return $this->json(null, 204);
    }

    private function presentRequest(ClubRequest $r): array
    {
        return ['id' => $r->getId(), 'clubName' => $r->getClubName(), 'city' => $r->getCity(), 'affiliation' => $r->getAffiliation(),
            'contactName' => $r->getContactName(), 'email' => $r->getEmail(), 'phone' => $r->getPhone(), 'message' => $r->getMessage(),
            'status' => $r->getStatus(), 'createdAt' => $r->getCreatedAt()->format(\DATE_ATOM), 'handledAt' => $r->getHandledAt()?->format(\DATE_ATOM),
            'handledBy' => $r->getHandledBy(), 'club' => $r->getClub() ? ['id' => $r->getClub()->getId(), 'name' => $r->getClub()->getName()] : null];
    }

    /** {"name"?, "archived"?} */
    #[Route('/{id}', methods: 'PUT', requirements: ['id' => '\d+'])]
    public function update(Club $club, Request $req): JsonResponse
    {
        $d = $this->body($req);
        if (isset($d['name'])) {
            $name = trim((string) $d['name']);
            if ($name === '' || mb_strlen($name) > 120) throw new BadRequestHttpException('Nom du club : 1 à 120 caractères');
            $other = $this->em->getRepository(Club::class)->findOneBy(['name' => $name]);
            if ($other && $other !== $club) throw new ConflictHttpException('Un club porte déjà ce nom');
            $club->setName($name);
        }
        if (isset($d['archived'])) $club->setArchived((bool) $d['archived']);
        $this->em->flush();
        return $this->json($this->present($club));
    }

    private function present(Club $c): array
    {
        // chiffres du club (hors filtre : le super administrateur voit tous les clubs)
        [$members, $admins, $sections, $divers] = $this->context->unfiltered(fn () => [
            $this->em->getRepository(Membership::class)->count(['club' => $c, 'active' => true]),
            array_values(array_map(fn (Membership $m) => $m->getUser()->getName(), array_filter($this->em->getRepository(Membership::class)->findBy(['club' => $c, 'active' => true]), fn (Membership $m) => $m->has('ROLE_ADMIN')))),
            $this->em->getRepository(Section::class)->count(['club' => $c]),
            $this->em->getRepository(Diver::class)->count(['club' => $c, 'archived' => false]),
        ]);
        return ['id' => $c->getId(), 'name' => $c->getName(), 'archived' => $c->isArchived(), 'createdAt' => $c->getCreatedAt()->format(\DATE_ATOM),
            'members' => $members, 'admins' => $admins, 'sections' => $sections, 'divers' => $divers];
    }
}
