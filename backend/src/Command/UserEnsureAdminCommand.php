<?php
namespace App\Command;

use App\Club\ClubService;
use App\Entity\{Club, User};
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lancée au démarrage du conteneur.
 * - Aucun administrateur actif (base vide, ou comptes créés sans rôle admin) :
 *   crée le compte ADMIN_EMAIL / ADMIN_PASSWORD, ou s'il existe déjà, le réactive et le promeut
 *   administrateur (sans toucher à son mot de passe).
 * - Sinon : ne modifie rien, mais signale dans les logs ce qui empêcherait l'administrateur de se connecter.
 */
#[AsCommand(name: 'app:user:ensure-admin', description: 'Crée un premier club si besoin, copie les cursus de référence, crée ou promeut ADMIN_EMAIL super administrateur s\'il n\'y en a aucun, et diagnostique le compte admin')]
class UserEnsureAdminCommand extends Command
{
    public function __construct(private UserManager $users, private EntityManagerInterface $em, private ClubService $clubs) { parent::__construct(); }

    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $email = mb_strtolower(trim((string) getenv('ADMIN_EMAIL')));
        $password = (string) getenv('ADMIN_PASSWORD');
        $fix = 'Pour réparer : docker compose exec backend php bin/console app:admin:reset';

        // un club au moins (première installation) ; chaque club a ses cursus
        $clubs = $this->em->getRepository(Club::class)->findAll();
        if (!$clubs) {
            $clubs = [$this->clubs->create(getenv('CLUB_NAME') ?: 'Mon club')];
            $out->writeln(sprintf('Club créé : %s', $clubs[0]->getName()));
        }
        foreach ($clubs as $c) if ($n = $this->clubs->cloneCurricula($c)) $out->writeln(sprintf('%s : %d cursus de référence copiés.', $c->getName(), $n));

        // le compte ADMIN_EMAIL est super administrateur (tous les clubs) s'il n'y en a aucun
        $supers = $this->em->getRepository(User::class)->findBy(['superAdmin' => true, 'active' => true]);
        if (!$supers) {
            if ($email === '' || $password === '') {
                $out->writeln("<error>Aucun super administrateur. Définissez ADMIN_EMAIL et ADMIN_PASSWORD dans .env puis redémarrez le backend. $fix</error>");
                return Command::SUCCESS;
            }
            try {
                $u = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
                if (!$u) {
                    $u = $this->users->create($email, getenv('ADMIN_NAME') ?: 'Administrateur', $password);
                    $u->setSuperAdmin(true);
                    $this->em->flush();
                    $out->writeln(sprintf('Super administrateur créé : %s (mot de passe de %d caractères).', $u->getEmail(), mb_strlen($password)));
                } else {
                    $u->setSuperAdmin(true)->setActive(true);
                    $this->em->flush();
                    $out->writeln("Le compte existant $email est maintenant super administrateur (mot de passe inchangé).");
                }
            } catch (\Throwable $e) {
                $out->writeln('<error>Super administrateur non créé : ' . $e->getMessage() . '</error>');
            }
            return Command::SUCCESS; // ne jamais empêcher le conteneur de démarrer
        }

        if ($email !== '') {
            $u = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
            if (!$u) {
                $out->writeln("<comment>ADMIN_EMAIL ($email) ne correspond à aucun compte : il n'est utilisé qu'au tout premier démarrage. Comptes : app:user:list. $fix</comment>");
            } elseif (!$u->isActive() || !$u->isSuperAdmin()) {
                $out->writeln("<comment>Le compte $email existe mais n'est " . (!$u->isActive() ? 'pas actif' : 'pas super administrateur') . ". $fix</comment>");
            } elseif ($password !== '' && !$this->users->isPasswordValid($u, $password)) {
                $out->writeln("<comment>ADMIN_PASSWORD ne correspond pas au mot de passe de $email (normal s'il a été changé dans l'application ; .env ne sert qu'à la création). $fix</comment>");
            } else {
                $out->writeln("Super administrateur $email : OK.");
            }
        }
        return Command::SUCCESS;
    }
}
