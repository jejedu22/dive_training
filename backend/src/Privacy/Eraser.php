<?php
namespace App\Privacy;

use App\Entity\{DiveDirector, Diver, Evaluation, Presence, Section, ShareLink, TeachingSession, User};
use Doctrine\ORM\EntityManagerInterface;

/** Effacements définitifs (droit à l'effacement, purge des durées de conservation). À appeler hors filtre « club » pour un compte. */
final class Eraser
{
    public function __construct(private EntityManagerInterface $em) {}

    /** Élève / stagiaire et tout ce qui s'y rattache : cursus, évaluations, séances, présences, liens vers son livret. */
    public function eraseDiver(Diver $d): void
    {
        $this->em->createQuery('DELETE FROM ' . Presence::class . ' p WHERE p.diver = :d')->setParameter('d', $d)->execute();
        $this->em->createQuery('DELETE FROM ' . ShareLink::class . ' l WHERE l.diver = :d')->setParameter('d', $d)->execute();
        foreach ($this->em->getRepository(Section::class)->findAll() as $s) $s->removeDiver($d);
        $this->em->remove($d); // cursus, évaluations et séances : suppression en cascade
        $this->em->flush();
    }

    /**
     * Compte : adhésions, inscriptions DP et rattachements aux sections sont supprimés ;
     * les évaluations et séances restent dans les livrets des stagiaires (traçabilité des validations) : le nom de l'encadrant y figure, sans lien vers le compte.
     */
    public function eraseUser(User $u): void
    {
        foreach ([Evaluation::class => 'instructor', TeachingSession::class => 'instructor', ShareLink::class => 'createdBy', Section::class => 'manager'] as $class => $field) {
            $this->em->createQuery("UPDATE $class x SET x.$field = NULL WHERE x.$field = :u")->setParameter('u', $u)->execute();
        }
        $this->em->createQuery('DELETE FROM ' . DiveDirector::class . ' d WHERE d.user = :u')->setParameter('u', $u)->execute();
        foreach ($this->em->getRepository(Section::class)->findAll() as $s) $s->removeInstructor($u);
        $this->em->remove($u); // adhésions supprimées avec le compte
        $this->em->flush();
    }
}
