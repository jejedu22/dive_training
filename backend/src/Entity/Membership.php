<?php
namespace App\Entity;

use App\Club\{ClubOwned, ClubScoped};
use Doctrine\ORM\Mapping as ORM;

/**
 * Appartenance d'un compte à un club, avec ce qui dépend du club :
 * droits (Planning, Pédagogie, Administration, Consultation), case DP, fonction de président, compte actif dans ce club.
 * Le niveau E1-E4 et le TSI sont personnels (User).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['user_id', 'club_id'])]
class Membership implements ClubScoped
{
    use ClubOwned;

    public const ROLES = ['ROLE_PLANNING', 'ROLE_TRAINING', 'ROLE_ADMIN', 'ROLE_VIEWER'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(inversedBy: 'memberships'), ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;
    /** @var string[] */
    #[ORM\Column(type: 'json')]
    private array $roles = [];
    #[ORM\Column(options: ['default' => false])]
    private bool $dp = false;
    #[ORM\Column(options: ['default' => false])]
    private bool $canIssue = false;
    /** Désactivé dans ce club : n'y a plus accès (ses autres clubs ne changent pas). */
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, Club $club)
    {
        $this->user = $user;
        $this->club = $club;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getRoles(): array { return $this->roles; }
    public function setRoles(array $r): static
    {
        $r = array_values(array_intersect(array_unique($r), self::ROLES));
        $this->roles = in_array('ROLE_VIEWER', $r, true) ? ['ROLE_VIEWER'] : $r; // consultation : exclusif
        return $this;
    }
    public function has(string $role): bool { return in_array($role, $this->roles, true); }
    public function isDp(): bool { return $this->dp; }
    public function setDp(bool $b): static { $this->dp = $b; return $this; }
    public function canIssue(): bool { return $this->canIssue; }
    public function setCanIssue(bool $b): static { $this->canIssue = $b; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $b): static { $this->active = $b; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
