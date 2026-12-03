<?php
namespace App\Command;

use App\Entity\{Membership, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:user:list', description: 'Liste les comptes (e-mail, rôle, état)')]
class UserListCommand extends Command
{
    public function __construct(private EntityManagerInterface $em) { parent::__construct(); }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        // en ligne de commande, pas de filtre « club » : clubs et droits de chaque compte
        $rows = array_map(fn (User $u) => [
            $u->getEmail(), $u->getName(),
            $u->isSuperAdmin() ? 'SUPER ADMINISTRATEUR (tous les clubs)' : (implode("\n", array_map(fn (Membership $m) => sprintf('%s : %s%s', $m->getClub()->getName(),
                $m->has('ROLE_VIEWER') ? 'consultation' : (implode(', ', array_filter([$m->has('ROLE_ADMIN') ? 'administration' : null, $m->has('ROLE_PLANNING') ? 'planning' : null, $m->has('ROLE_TRAINING') ? 'pédagogie' : null])) ?: 'encadrant'),
                $m->isActive() ? '' : ' (désactivé)'), $u->getMemberships()->getValues())) ?: 'aucun club'),
            $u->isActive() ? 'actif' : 'DÉSACTIVÉ',
        ], $this->em->getRepository(User::class)->findBy([], ['email' => 'ASC']));
        if (!$rows) {
            $out->writeln('Aucun compte. Lancez : php bin/console app:admin:reset vous@club.fr \'motdepasse\'');
            return Command::SUCCESS;
        }
        (new Table($out))->setHeaders(['E-mail', 'Nom', 'Clubs et droits', 'État'])->setRows($rows)->render();
        return Command::SUCCESS;
    }
}
