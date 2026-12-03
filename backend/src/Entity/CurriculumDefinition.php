<?php
namespace App\Entity;

use App\Club\{ClubOwned, ClubScoped};
use Doctrine\ORM\Mapping as ORM;

/**
 * Cursus d'un club : copie des cursus du MFT faite à la création du club (puis modifiable par le droit Pédagogie),
 * ou cursus créé par le club. Sans enregistrement, le cursus prend les valeurs par défaut du MFT (App\Training\Mft::defaults()).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['club_id', 'code'])]
class CurriculumDefinition implements ClubScoped
{
    use ClubOwned;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 10)]
    private string $code;
    #[ORM\Column(type: 'json')]
    private array $data = [];
    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $updatedBy = null;

    public function __construct(string $code) { $this->code = $code; $this->updatedAt = new \DateTimeImmutable(); }
    public function getCode(): string { return $this->code; }
    public function getData(): array { return $this->data; }
    public function setData(array $d, ?string $by): static { $this->data = $d; $this->updatedAt = new \DateTimeImmutable(); $this->updatedBy = $by; return $this; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getUpdatedBy(): ?string { return $this->updatedBy; }
}
