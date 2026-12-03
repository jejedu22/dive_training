<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Club : ses données (sections, créneaux, stagiaires, cursus…) sont indépendantes de celles des autres clubs. */
#[ORM\Entity]
class Club
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 120)]
    private string $name = '';
    /** Club archivé : plus accessible (sauf super administrateur), données conservées. */
    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $name)
    {
        $this->name = $name;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $n): static { $this->name = $n; return $this; }
    public function isArchived(): bool { return $this->archived; }
    public function setArchived(bool $a): static { $this->archived = $a; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
