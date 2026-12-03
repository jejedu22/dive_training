<?php
namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Demande de création de club, envoyée depuis le formulaire public. Traitée par le super administrateur
 * (acceptée : club créé ; refusée). Supprimée 12 mois après son traitement (app:rgpd:purge).
 */
#[ORM\Entity]
class ClubRequest
{
    public const NEW = 'new', ACCEPTED = 'accepted', REJECTED = 'rejected';
    public const STATUSES = [self::NEW, self::ACCEPTED, self::REJECTED];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 120)]
    private string $clubName;
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $city = null;
    /** Fédération d'affiliation (facultatif). */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $affiliation = null;
    #[ORM\Column(length: 120)]
    private string $contactName;
    #[ORM\Column(length: 180)]
    private string $email;
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;
    #[ORM\Column(length: 10)]
    private string $status = 'new';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $handledAt = null;
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $handledBy = null;
    /** Club créé à partir de la demande. */
    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Club $club = null;

    public function __construct(string $clubName, string $contactName, string $email)
    {
        $this->clubName = $clubName;
        $this->contactName = $contactName;
        $this->email = mb_strtolower(trim($email));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getClubName(): string { return $this->clubName; }
    public function getCity(): ?string { return $this->city; }
    public function setCity(?string $v): static { $this->city = $v; return $this; }
    public function getAffiliation(): ?string { return $this->affiliation; }
    public function setAffiliation(?string $v): static { $this->affiliation = $v; return $this; }
    public function getContactName(): string { return $this->contactName; }
    public function getEmail(): string { return $this->email; }
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $v): static { $this->phone = $v; return $this; }
    public function getMessage(): ?string { return $this->message; }
    public function setMessage(?string $v): static { $this->message = $v; return $this; }
    public function getStatus(): string { return $this->status; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getHandledAt(): ?\DateTimeImmutable { return $this->handledAt; }
    public function getHandledBy(): ?string { return $this->handledBy; }
    public function getClub(): ?Club { return $this->club; }
    public function handle(string $status, string $by, ?Club $club = null): static
    {
        $this->status = $status;
        // remise en attente : plus de date de traitement (la purge compte à partir de cette date)
        $this->handledBy = $status === self::NEW ? null : $by;
        $this->handledAt = $status === self::NEW ? null : new \DateTimeImmutable();
        $this->club = $club;
        return $this;
    }
}
