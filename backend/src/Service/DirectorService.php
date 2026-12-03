<?php
namespace App\Service;

use App\Entity\{DiveDirector, Membership, User};
use Doctrine\ORM\EntityManagerInterface;

/**
 * Directeurs de plongée (DP) : liste par date et répartition automatique équitable.
 *
 * Répartition : pour chaque date sans DP (créneau non annulé), dans l'ordre chronologique, on choisit parmi les encadrants
 * retenus celui qui a le moins de dates de DP sur la période (inscriptions manuelles comprises) ; à égalité, celui dont
 * la dernière date de DP est la plus ancienne (pour espacer), puis l'ordre alphabétique.
 */
final class DirectorService
{
    public function __construct(private EntityManagerInterface $em, private SlotService $slots) {}

    /** Encadrants pouvant être DP : actifs, case « DP » cochée, niveau E1 à E4 renseigné. @return User[] */
    public function eligible(): array
    {
        // membres actifs du club courant (filtre « club »)
        $users = array_map(fn (Membership $m) => $m->getUser(), $this->em->getRepository(Membership::class)->findBy(['active' => true, 'dp' => true]));
        $users = array_filter($users, fn (User $u) => $u->isActive() && !$u->isViewer() && $u->getLevel() !== null);
        usort($users, fn (User $a, User $b) => strcmp($a->getName(), $b->getName()));
        return array_values($users);
    }

    /** Dates d'activité de la période (créneaux non annulés) avec leur DP. */
    public function dates(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $tz = $this->slots->timezone();
        $existing = [];
        foreach ($this->em->createQuery('SELECT d FROM ' . DiveDirector::class . ' d WHERE d.date BETWEEN :a AND :b')
            ->setParameter('a', new \DateTimeImmutable($from->setTimezone($tz)->format('Y-m-d')), 'date_immutable')
            ->setParameter('b', new \DateTimeImmutable($to->setTimezone($tz)->format('Y-m-d')), 'date_immutable')->getResult() as $d) {
            $existing[$d->getSlot()->getId() . '|' . $d->getDate()->format('Y-m-d')] = $d;
        }
        $out = [];
        foreach ($this->slots->occurrences($from, $to) as $o) {
            if (!$o['slot']->needsDirector()) continue; // créneau sans DP : hors planning des DP et hors répartition
            $ymd = $o['start']->setTimezone($tz)->format('Y-m-d');
            $out[] = ['slot' => $o['slot'], 'date' => $ymd, 'start' => $o['start'], 'end' => $o['end'], 'director' => $existing[$o['slot']->getId() . '|' . $ymd] ?? null];
        }
        return $out;
    }

    /**
     * Répartit les DP sur la période.
     * $mode : 'fill' (complète les dates sans DP) ou 'redistribute' (refait aussi les affectations automatiques ;
     * les inscriptions faites à la main sont toujours conservées).
     * @param User[] $users encadrants retenus
     * @return array{assignments: list<array>, counts: array<int, int>, unfilled: int}
     */
    public function distribute(\DateTimeImmutable $from, \DateTimeImmutable $to, array $users, string $mode, bool $dryRun, ?string $by): array
    {
        $dates = $this->dates($from, $to);
        $ids = array_map(fn (User $u) => $u->getId(), $users);
        $count = array_fill_keys($ids, 0);
        $last = array_fill_keys($ids, '');
        $todo = [];
        foreach ($dates as $x) {
            $d = $x['director'];
            if ($d && ($mode === 'fill' || !$d->isAuto())) {
                $uid = $d->getUser()->getId();
                if (isset($count[$uid])) { $count[$uid]++; $last[$uid] = max($last[$uid], $x['date']); }
                continue;
            }
            $todo[] = $x;
        }
        $byId = [];
        foreach ($users as $u) $byId[$u->getId()] = $u;
        $assignments = [];
        foreach ($todo as $x) {
            if (!$users) break;
            $best = null;
            foreach ($users as $u) {
                $id = $u->getId();
                if ($best === null) { $best = $id; continue; }
                // moins de dates, puis dernière date la plus ancienne, puis nom
                $cmp = [$count[$id], $last[$id], $u->getName()] <=> [$count[$best], $last[$best], $byId[$best]->getName()];
                if ($cmp < 0) $best = $id;
            }
            $count[$best]++;
            $last[$best] = $x['date'];
            $assignments[] = ['slotId' => $x['slot']->getId(), 'label' => $x['slot']->getLabel() ?? 'Créneau club', 'date' => $x['date'],
                'start' => $x['start']->format(\DATE_ATOM), 'userId' => $best, 'name' => $byId[$best]->getName(), 'replaced' => $x['director']?->getUser()->getName()];
            if (!$dryRun) {
                $dd = $x['director'] ?? new DiveDirector($x['slot'], new \DateTimeImmutable($x['date']));
                $dd->setUser($byId[$best], $by)->setAuto(true)->setNote(null);
                $this->em->persist($dd);
            }
        }
        if (!$dryRun) $this->em->flush();
        return ['assignments' => $assignments, 'counts' => $count, 'unfilled' => $users ? 0 : count($todo)];
    }
}
