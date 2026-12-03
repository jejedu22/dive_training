<?php
namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use App\Club\{ClubOwned, ClubScoped};
use Doctrine\ORM\Mapping as ORM;

/** Directeur de plongée (DP) d'une date d'activité : un par créneau et par date, inscrit par le droit Planning. */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['slot_id', 'date'])]
class DiveDirector implements ClubScoped
{
    use ClubOwned;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ClubSlot $slot;
    /** Date de l'occurrence (fuseau du club). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $note = null;
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $assignedBy = null;
    #[ORM\Column]
    private \DateTimeImmutable $assignedAt;
    /** Affecté par la répartition automatique (remplaçable par une nouvelle répartition), sinon inscrit à la main. */
    #[ORM\Column(options: ['default' => false])]
    private bool $auto = false;

    public function __construct(ClubSlot $slot, \DateTimeImmutable $date)
    {
        $this->slot = $slot;
        $this->date = $date;
        $this->assignedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getSlot(): ClubSlot { return $this->slot; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
    public function getUser(): User { return $this->user; }
    public function setUser(User $u, ?string $by): static { $this->user = $u; $this->assignedBy = $by; $this->assignedAt = new \DateTimeImmutable(); return $this; }
    public function isAuto(): bool { return $this->auto; }
    public function setAuto(bool $a): static { $this->auto = $a; return $this; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $n): static { $this->note = $n; return $this; }
    public function getAssignedBy(): ?string { return $this->assignedBy; }
    public function getAssignedAt(): \DateTimeImmutable { return $this->assignedAt; }
}
