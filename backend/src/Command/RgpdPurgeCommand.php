<?php
namespace App\Command;

use App\Club\ClubContext;
use App\Entity\{ClubRequest, Diver, Presence, ShareLink, User};
use App\Privacy\Eraser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Durées de conservation (RGPD) : supprime les données devenues inutiles. Lancée à chaque démarrage du backend ;
 * peut aussi être planifiée (cron) : php bin/console app:rgpd:purge
 */
#[AsCommand(name: 'app:rgpd:purge', description: 'Supprime les données dont la durée de conservation est dépassée (stagiaires archivés, présences, liens expirés, demandes de club, comptes inactifs)')]
class RgpdPurgeCommand extends Command
{
    /** Durées de conservation : à reporter dans la politique de confidentialité et le registre (docs/RGPD.md). */
    public const RETENTION = [
        'archivedDivers' => '3 years',   // élèves / stagiaires archivés, à compter de l'archivage
        'presences' => '2 years',        // « qui fait bouteille », à compter de la date du créneau
        'expiredLinks' => '3 months',    // liens de partage, à compter de leur expiration
        'clubRequests' => '1 year',      // demandes de création de club, à compter du traitement (ou du dépôt si jamais traitée)
        'inactiveAccounts' => '3 years', // comptes sans aucun club actif, à compter de la dernière connexion
    ];

    public function __construct(private EntityManagerInterface $em, private ClubContext $clubs, private Eraser $eraser) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche ce qui serait supprimé, sans rien supprimer');
    }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $dry = (bool) $in->getOption('dry-run');
        $limit = fn (string $k) => new \DateTimeImmutable('-' . self::RETENTION[$k]);
        $counts = $this->clubs->unfiltered(function () use ($dry, $limit) {
            $n = [];
            // stagiaires archivés depuis plus de 3 ans
            $divers = $this->em->createQueryBuilder()->select('d')->from(Diver::class, 'd')
                ->where('d.archived = true AND d.archivedAt IS NOT NULL AND d.archivedAt < :l')->setParameter('l', $limit('archivedDivers'))->getQuery()->getResult();
            $n['élèves archivés'] = count($divers);
            if (!$dry) foreach ($divers as $d) $this->eraser->eraseDiver($d);

            $n['présences'] = $this->delete(Presence::class, 'x.date < :l', $limit('presences'), $dry);
            $n['liens de partage expirés'] = $this->delete(ShareLink::class, 'x.expiresAt IS NOT NULL AND x.expiresAt < :l', $limit('expiredLinks'), $dry);
            $n['demandes de club'] = $this->delete(ClubRequest::class, '(x.handledAt IS NOT NULL AND x.handledAt < :l) OR (x.handledAt IS NULL AND x.createdAt < :l)', $limit('clubRequests'), $dry);

            // comptes sans club actif (ni super administrateur), sans connexion depuis 3 ans
            $users = array_filter($this->em->getRepository(User::class)->findBy(['superAdmin' => false]), fn (User $u) =>
                !array_filter($u->getMemberships()->toArray(), fn ($m) => $m->isActive() && !$m->getClub()->isArchived())
                && ($u->getLastLoginAt() ?? $u->getCreatedAt() ?? new \DateTimeImmutable()) < $limit('inactiveAccounts'));
            $n['comptes inactifs'] = count($users);
            if (!$dry) foreach ($users as $u) $this->eraser->eraseUser($u);
            return $n;
        });
        $out->writeln(($dry ? '[simulation] ' : '') . 'Purge RGPD : ' . implode(', ', array_map(fn ($k, $v) => "$v $k", array_keys($counts), $counts)));
        return Command::SUCCESS;
    }

    private function delete(string $class, string $where, \DateTimeImmutable $limit, bool $dry): int
    {
        $qb = $this->em->createQueryBuilder()->from($class, 'x')->where($where)->setParameter('l', $limit);
        if ($dry) return (int) (clone $qb)->select('COUNT(x)')->getQuery()->getSingleScalarResult();
        return (int) $qb->delete()->getQuery()->execute();
    }
}
