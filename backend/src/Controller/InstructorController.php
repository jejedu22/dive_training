<?php
namespace App\Controller;

use App\Entity\{Membership, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Liste légère des encadrants actifs (pour les associer aux sections). */
class InstructorController extends ApiController
{
    #[Route('/api/instructors', methods: 'GET')]
    public function list(EntityManagerInterface $em): JsonResponse
    {
        // membres actifs du club courant (filtre « club »), hors comptes de consultation
        $users = array_filter(array_map(fn (Membership $m) => $m->getUser(), $em->getRepository(Membership::class)->findBy(['active' => true])),
            fn (User $u) => $u->isActive() && !$u->isViewer());
        usort($users, fn (User $a, User $b) => strcmp($a->getName(), $b->getName()));
        return $this->json(array_values(array_map(fn (User $u) => ['id' => $u->getId(), 'name' => $u->getName()], $users)));
    }
}
