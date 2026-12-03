<?php
namespace App\Security;

use App\Club\ClubContext;
use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Refuse la connexion (et les jetons déjà émis) des comptes désactivés, ou qui n'ont plus aucun club actif. */
final class UserChecker implements UserCheckerInterface
{
    public function __construct(private ClubContext $clubs) {}

    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) return;
        if (!$user->isActive()) throw new CustomUserMessageAccountStatusException('Compte désactivé.');
        if (!$user->isSuperAdmin() && !$this->clubs->clubsOf($user)) throw new CustomUserMessageAccountStatusException('Compte désactivé : il n\'est plus membre d\'aucun club actif.');
    }

    public function checkPostAuth(UserInterface $user): void {}
}
