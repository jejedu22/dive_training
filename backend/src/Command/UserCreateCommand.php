<?php
namespace App\Command;

use App\Club\{ClubContext, ClubService};
use App\Entity\Club;
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface, InputOption};
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:user:create', description: 'Crée un encadrant. Droits possibles : ROLE_PLANNING, ROLE_TRAINING, ROLE_ADMIN, ROLE_VIEWER (consultation)')]
class UserCreateCommand extends Command
{
    public function __construct(private UserManager $users, private EntityManagerInterface $em, private ClubContext $clubs, private ClubService $clubService) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED)->addArgument('name', InputArgument::REQUIRED)
            ->addArgument('password', InputArgument::REQUIRED)->addArgument('roles', InputArgument::IS_ARRAY)
            ->addOption('club', null, InputOption::VALUE_REQUIRED, 'Club (nom ou identifiant) ; par défaut le premier club');
    }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $wanted = $in->getOption('club');
        $repo = $this->em->getRepository(Club::class);
        $club = $wanted !== null ? ($repo->find((int) $wanted) ?? $repo->findOneBy(['name' => $wanted])) : ($repo->findBy([], ['id' => 'ASC'], 1)[0] ?? null);
        if ($wanted !== null && !$club) {
            $out->writeln("<error>Club introuvable : $wanted</error>");
            return Command::FAILURE;
        }
        // première installation sans club : création du club par défaut
        $club ??= $this->clubService->create(getenv('CLUB_NAME') ?: 'Mon club');
        $this->clubs->enter($club);
        try {
            $u = $this->users->create($in->getArgument('email'), $in->getArgument('name'), $in->getArgument('password'), $in->getArgument('roles'));
        } catch (\Throwable $e) {
            $out->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        $out->writeln(sprintf('Compte créé : %s (%s)%s', $u->getEmail(), implode(', ', $u->getRoles()), $club ? ' — club ' . $club->getName() : ' — sans club'));
        return Command::SUCCESS;
    }
}
