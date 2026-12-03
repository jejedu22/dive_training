<?php
namespace App\Club;

use App\Entity\{Club, CurriculumDefinition};
use App\Training\Mft;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException, ConflictHttpException};

/** Création des clubs : chaque nouveau club reçoit une copie des cursus de référence (MFT), qu'il adapte ensuite. */
final class ClubService
{
    public function __construct(private EntityManagerInterface $em, private ClubContext $context) {}

    public function create(string $name): Club
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) throw new BadRequestHttpException('Nom du club : 1 à 120 caractères');
        if ($this->em->getRepository(Club::class)->findOneBy(['name' => $name])) throw new ConflictHttpException('Un club porte déjà ce nom');
        $club = new Club($name);
        $this->em->persist($club);
        $this->em->flush();
        $this->cloneCurricula($club);
        return $club;
    }

    /** Copie dans le club les cursus de référence qu'il n'a pas encore (idempotent). @return int cursus copiés */
    public function cloneCurricula(Club $club): int
    {
        $previous = ClubContext::club();
        $this->context->enter($club);
        try {
            $n = 0;
            foreach (Mft::defaults() as $code => $data) {
                if ($this->em->getRepository(CurriculumDefinition::class)->findOneBy(['code' => $code])) continue;
                $def = (new CurriculumDefinition($code))->setData($data, null); // updatedBy null : copie non modifiée
                $def->setClub($club);
                $this->em->persist($def);
                $n++;
            }
            $this->em->flush();
            return $n;
        } finally {
            $this->context->enter($previous);
        }
    }
}
