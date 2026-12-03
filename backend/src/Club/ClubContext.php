<?php
namespace App\Club;

use App\Entity\{Club, Membership, User};
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\{JsonResponse, RequestStack};
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Club courant de la requête.
 * - Le navigateur envoie le club choisi dans l'en-tête X-Club-Id ; il est retenu si le compte en est membre actif
 *   (club non archivé) ou super administrateur ; sinon, club par défaut du compte.
 * - Le filtre Doctrine « club » limite toutes les données ClubScoped à ce club ; sans club, il ne laisse rien passer.
 * - Toute donnée ClubScoped créée est rattachée au club courant.
 * Le club est déterminé au chargement du compte (UserProvider), avant le calcul de ses droits.
 */
#[AsDoctrineListener(event: Events::prePersist)]
final class ClubContext
{
    public const HEADER = 'X-Club-Id';
    private static ?Club $club = null;

    public function __construct(private EntityManagerInterface $em, private RequestStack $requests, private TokenStorageInterface $tokens) {}

    /** Oublie le club courant (démarrage du noyau). */
    public static function reset(): void { self::$club = null; }

    /** Club courant (null : hors club). */
    public static function club(): ?Club { return self::$club; }

    /** Entre dans un club (ou en sort avec null) : filtre Doctrine sur ce club. */
    public function enter(?Club $club): void
    {
        self::$club = $club;
        $filters = $this->em->getFilters();
        $filter = $filters->isEnabled('club') ? $filters->getFilter('club') : $filters->enable('club');
        $filter->setParameter('club', $club?->getId() ?? 0, 'integer');
    }

    /** Exécute $fn sans le filtre « club » (recherches globales : comptes, liens de partage…). */
    public function unfiltered(callable $fn): mixed
    {
        $filters = $this->em->getFilters();
        $was = $filters->isEnabled('club');
        if ($was) $filters->disable('club');
        try {
            return $fn();
        } finally {
            if ($was) $this->enter(self::$club);
        }
    }

    /** Clubs accessibles au compte (super administrateur : tous, archivés compris). @return Club[] */
    public function clubsOf(User $u): array
    {
        return $this->unfiltered(function () use ($u) {
            if ($u->isSuperAdmin()) return $this->em->getRepository(Club::class)->findBy([], ['name' => 'ASC']);
            $clubs = [];
            foreach ($this->em->getRepository(Membership::class)->findBy(['user' => $u, 'active' => true]) as $m) {
                if (!$m->getClub()->isArchived()) $clubs[] = $m->getClub();
            }
            usort($clubs, fn (Club $a, Club $b) => strcmp($a->getName(), $b->getName()));
            return $clubs;
        });
    }

    /** Choisit et active le club courant pour ce compte (en-tête X-Club-Id, sinon club par défaut). */
    public function enterFor(User $u): ?Club
    {
        // charge toutes les appartenances du compte (sans filtre) pour le calcul de ses droits
        $this->unfiltered(fn () => $u->getMemberships()->count());
        $clubs = $this->clubsOf($u);
        $wanted = (int) ($this->requests->getMainRequest()?->headers->get(self::HEADER) ?? 0);
        $club = null;
        foreach ($clubs as $c) if ($c->getId() === $wanted) $club = $c;
        $club ??= $clubs[0] ?? null;
        $this->enter($club);
        return $club;
    }

    /** Début de requête : aucun club tant que le compte n'est pas chargé. */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 1000)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) $this->enter(null);
    }

    /** Après le pare-feu : un compte connecté sans club n'accède qu'à son profil (et aux clubs s'il est super administrateur). */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 3)]
    public function requireClub(RequestEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!$event->isMainRequest() || !str_starts_with($path, '/api/') || self::$club) return;
        $user = $this->tokens->getToken()?->getUser();
        if (!$user instanceof User || preg_match('#^/api/(me|clubs)(/|$)#', $path)) return;
        $event->setResponse(new JsonResponse(['code' => 409, 'message' => 'Aucun club : ce compte n\'est rattaché à aucun club actif.'], 409));
    }

    /** Nouvelle donnée d'un club : rattachée au club courant. */
    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof ClubScoped || $entity->getClub()) return;
        if (!self::$club) throw new \LogicException('Aucun club courant pour ' . $entity::class);
        $entity->setClub($this->em->contains(self::$club) ? self::$club : $this->em->getReference(Club::class, self::$club->getId()));
    }
}
