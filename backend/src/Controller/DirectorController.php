<?php
namespace App\Controller;

use App\Entity\{ClubSlot, DiveDirector, User};
use App\Service\SlotService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Directeur de plongée (DP) des dates d'activité : un par date, inscrit par un référent,
 * choisi parmi les encadrants actifs de niveau E1 ou plus.
 */
class DirectorController extends ApiController
{
    public function __construct(private EntityManagerInterface $em, private SlotService $slots) {}

    /** Encadrants pouvant être DP (actifs, niveau renseigné E1 à E4). */
    #[Route('/api/directors/eligible', methods: 'GET'), IsGranted('ROLE_REFERENT')]
    public function eligible(): JsonResponse
    {
        $users = array_filter($this->em->getRepository(User::class)->findBy(['active' => true], ['name' => 'ASC']), fn (User $u) => $u->getLevel() !== null);
        return $this->json(array_values(array_map(fn (User $u) => ['id' => $u->getId(), 'name' => $u->getName(), 'level' => $u->getLevel()], $users)));
    }

    /**
     * Inscrit (ou retire avec userId null) le DP d'une date : {"userId":3, "note"?, "repeatUntil"?: "2027-01-31"}.
     * repeatUntil : inscrit aussi le DP sur les dates suivantes du même créneau, même jour de la semaine, qui n'ont pas encore de DP.
     */
    #[Route('/api/slots/{id}/dates/{date}/director', methods: 'PUT', requirements: ['id' => '\d+']), IsGranted('ROLE_REFERENT')]
    public function assign(ClubSlot $slot, string $date, Request $req): JsonResponse
    {
        $day = $this->day($date);
        if (!$this->occurs($slot, $day, $day)) throw new BadRequestHttpException('Le créneau n\'a pas lieu ce jour-là');
        $d = $this->body($req);
        $repo = $this->em->getRepository(DiveDirector::class);
        $current = $repo->findOneBy(['slot' => $slot, 'date' => $day]);

        if (empty($d['userId'])) {
            if ($current) $this->em->remove($current);
            $this->em->flush();
            return $this->json(['director' => null, 'repeated' => 0]);
        }
        $user = $this->em->find(User::class, (int) $d['userId']) ?? throw $this->createNotFoundException('Encadrant introuvable');
        if (!$user->isActive() || $user->getLevel() === null) throw new BadRequestHttpException('Le DP doit être un encadrant actif de niveau E1 ou plus (niveau à renseigner dans Comptes)');
        $note = trim((string) ($d['note'] ?? ''));
        if (mb_strlen($note) > 160) throw new BadRequestHttpException('Note : 160 caractères maximum');
        $by = $this->getUser()->getName();

        $dates = [$day];
        if (!empty($d['repeatUntil'])) {
            $until = $this->day($d['repeatUntil']);
            if ($until <= $day) throw new BadRequestHttpException('La date de fin doit être après cette date');
            if ($until > $day->modify('+1 year')) throw new BadRequestHttpException('Répétition : un an au plus');
            $weekday = $day->format('N');
            foreach ($this->occurs($slot, $day->modify('+1 day'), $until) as $ymd) {
                $other = new \DateTimeImmutable($ymd);
                if ($other->format('N') === $weekday && !$repo->findOneBy(['slot' => $slot, 'date' => $other])) $dates[] = $other;
            }
        }
        foreach ($dates as $i => $x) {
            $dd = $i === 0 && $current ? $current : new DiveDirector($slot, $x);
            $dd->setUser($user, $by)->setNote($note !== '' ? $note : null);
            $this->em->persist($dd);
        }
        $this->em->flush();
        return $this->json(['director' => self::present($dates[0] === $day && $current ? $current : $repo->findOneBy(['slot' => $slot, 'date' => $day])), 'repeated' => count($dates) - 1]);
    }

    public static function present(?DiveDirector $d): ?array
    {
        return $d ? ['userId' => $d->getUser()->getId(), 'name' => $d->getUser()->getName(), 'level' => $d->getUser()->getLevel(), 'note' => $d->getNote(),
            'assignedBy' => $d->getAssignedBy(), 'assignedAt' => $d->getAssignedAt()->format(\DATE_ATOM)] : null;
    }

    /** Dates (Y-m-d, fuseau du club) où le créneau a lieu (non annulé) entre $from et $to inclus. @return string[] */
    private function occurs(ClubSlot $slot, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $tz = $this->slots->timezone();
        $start = new \DateTimeImmutable($from->format('Y-m-d') . ' 00:00', $tz);
        $end = new \DateTimeImmutable($to->format('Y-m-d') . ' 23:59', $tz);
        return array_values(array_unique(array_map(fn ($o) => $o['start']->setTimezone($tz)->format('Y-m-d'), $this->slots->occurrences($start, $end, false, $slot))));
    }

    private function day(mixed $v): \DateTimeImmutable
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) throw new BadRequestHttpException('Date invalide (AAAA-MM-JJ)');
        return new \DateTimeImmutable($v);
    }
}
