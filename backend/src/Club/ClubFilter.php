<?php
namespace App\Club;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/** Filtre Doctrine : toute requête sur une donnée ClubScoped est limitée au club courant. */
final class ClubFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if (!$targetEntity->reflClass?->implementsInterface(ClubScoped::class)) return '';
        return sprintf('%s.club_id = %s', $targetTableAlias, $this->getParameter('club'));
    }
}
