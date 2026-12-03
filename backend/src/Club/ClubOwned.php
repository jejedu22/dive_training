<?php
namespace App\Club;

use App\Entity\Club;
use Doctrine\ORM\Mapping as ORM;

/** Implémentation de ClubScoped : colonne club_id (suppression du club = suppression de ses données). */
trait ClubOwned
{
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Club $club = null;

    public function getClub(): ?Club { return $this->club; }
    public function setClub(Club $club): static { $this->club = $club; return $this; }
}
