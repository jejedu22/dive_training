<?php
namespace App\Controller;

use App\Entity\{ClubSlot, DiveDirector, User};
use App\Service\{DirectorService, SlotService};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{JsonResponse, Request};
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Directeur de plongée (DP) des dates d'activité : un par date, inscrit par le droit Planning,
 * choisi parmi les encadrants actifs de niveau E1 ou plus.
 */
class DirectorController extends ApiController
{
    public function __construct(private EntityManagerInterface $em, private SlotService $slots, private DirectorService $directors) {}

    /** Encadrants pouvant être DP : case « DP » cochée dans Comptes, niveau E1 à E4. */
    #[Route('/api/directors/eligible', methods: 'GET'), IsGranted('ROLE_PLANNING')]
    public function eligible(): JsonResponse
    {
        return $this->json(array_map(fn (User $u) => ['id' => $u->getId(), 'name' => $u->getName(), 'level' => $u->getLevel()], $this->directors->eligible()));
    }

    /**
     * Planning des DP : les dates d'activité de la période et leur DP, et le nombre de dates par encadrant.
     * ?from=2026-09-01&to=2027-08-31 (dates incluses, 400 jours au plus)
     */
    #[Route('/api/directors', methods: 'GET')]
    public function list(Request $req): JsonResponse
    {
        [$from, $to] = $this->period($req->query->get('from'), $req->query->get('to'));
        $dates = $this->directors->dates($from, $to);
        $counts = [];
        foreach ($this->directors->eligible() as $u) $counts[$u->getId()] = ['userId' => $u->getId(), 'name' => $u->getName(), 'level' => $u->getLevel(), 'count' => 0, 'eligible' => true];
        foreach ($dates as $x) if ($d = $x['director']) {
            $u = $d->getUser();
            $counts[$u->getId()] ??= ['userId' => $u->getId(), 'name' => $u->getName(), 'level' => $u->getLevel(), 'count' => 0, 'eligible' => false];
            $counts[$u->getId()]['count']++;
        }
        usort($counts, fn ($a, $b) => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);
        return $this->json([
            'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            'dates' => array_map(fn ($x) => ['slotId' => $x['slot']->getId(), 'label' => $x['slot']->getLabel() ?? 'Créneau club', 'date' => $x['date'],
                'start' => $x['start']->format(\DATE_ATOM), 'end' => $x['end']->format(\DATE_ATOM),
                'director' => $x['director'] ? self::present($x['director']) + ['auto' => $x['director']->isAuto()] : null], $dates),
            'counts' => array_values($counts),
        ]);
    }

    /**
     * Répartition automatique et équitable des DP :
     * {"from","to","userIds":[…] (défaut : tous les encadrants DP), "mode":"fill"|"redistribute", "dryRun":true}
     */
    #[Route('/api/directors/auto', methods: 'POST'), IsGranted('ROLE_PLANNING')]
    public function auto(Request $req): JsonResponse
    {
        $d = $this->body($req);
        [$from, $to] = $this->period($d['from'] ?? null, $d['to'] ?? null);
        $from = max($from, new \DateTimeImmutable('today', $this->slots->timezone())); // jamais dans le passé
        $mode = $d['mode'] ?? 'fill';
        if (!in_array($mode, ['fill', 'redistribute'], true)) throw new BadRequestHttpException('Mode invalide');
        $eligible = $this->directors->eligible();
        $users = isset($d['userIds']) ? array_values(array_filter($eligible, fn (User $u) => in_array($u->getId(), array_map('intval', (array) $d['userIds']), true))) : $eligible;
        if (!$users) throw new BadRequestHttpException('Choisissez au moins un encadrant DP (case « DP » cochée dans Comptes, niveau E1 à E4)');
        $r = $this->directors->distribute($from, $to, $users, $mode, (bool) ($d['dryRun'] ?? true), $this->getUser()->getName());
        $names = [];
        foreach ($users as $u) $names[$u->getId()] = ['userId' => $u->getId(), 'name' => $u->getName(), 'level' => $u->getLevel()];
        return $this->json(['assignments' => $r['assignments'], 'counts' => array_values(array_map(fn ($id, $n) => $names[$id] + ['count' => $n], array_keys($r['counts']), $r['counts']))]);
    }

    /**
     * Inscrit (ou retire avec userId null) le DP d'une date : {"userId":3, "note"?, "repeatUntil"?: "2027-01-31"}.
     * repeatUntil : inscrit aussi le DP sur les dates suivantes du même créneau, même jour de la semaine, qui n'ont pas encore de DP.
     */
    #[Route('/api/slots/{id}/dates/{date}/director', methods: 'PUT', requirements: ['id' => '\d+']), IsGranted('ROLE_PLANNING')]
    public function assign(ClubSlot $slot, string $date, Request $req): JsonResponse
    {
        $day = $this->day($date);
        if (!$slot->needsDirector()) throw new BadRequestHttpException('Ce créneau n\'a pas besoin de directeur de plongée (voir Créneaux)');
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
        if (!$user->isActive() || !$user->membership()?->isActive() || !$user->isDp() || $user->getLevel() === null) throw new BadRequestHttpException('Le DP doit être un encadrant actif, case « DP » cochée et niveau E1 à E4 renseigné dans Comptes');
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
            $dd->setUser($user, $by)->setAuto(false)->setNote($note !== '' ? $note : null);
            $this->em->persist($dd);
        }
        $this->em->flush();
        return $this->json(['director' => self::present($dates[0] === $day && $current ? $current : $repo->findOneBy(['slot' => $slot, 'date' => $day])), 'repeated' => count($dates) - 1]);
    }

    /** Période de dates (incluses), 400 jours au plus ; par défaut aujourd'hui + 1 an. @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable} */
    private function period(mixed $from, mixed $to): array
    {
        $tz = $this->slots->timezone();
        $f = $from ? $this->day($from) : new \DateTimeImmutable('today');
        $t = $to ? $this->day($to) : $f->modify('+1 year -1 day');
        if ($t < $f) throw new BadRequestHttpException('La fin de la période doit être après le début');
        if ($f->diff($t)->days > 400) throw new BadRequestHttpException('Période : 400 jours au plus');
        return [new \DateTimeImmutable($f->format('Y-m-d') . ' 00:00', $tz), new \DateTimeImmutable($t->format('Y-m-d') . ' 23:59:59', $tz)];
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
