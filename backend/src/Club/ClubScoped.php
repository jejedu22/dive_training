<?php
namespace App\Club;

use App\Entity\Club;

/**
 * Donnée rattachée à un club : filtrée automatiquement sur le club courant (ClubFilter)
 * et rattachée au club courant à sa création (ClubContext::prePersist).
 */
interface ClubScoped
{
    public function getClub(): ?Club;
    public function setClub(Club $club): static;
}
