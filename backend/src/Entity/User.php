<?php
namespace App\Entity;

use App\Club\ClubContext;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Encadrant. Seuls les encadrants ont accès à l'application. */
#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 180, unique: true)]
    private string $email = '';
    #[ORM\Column(length: 120)]
    private string $name = '';
    #[ORM\Column]
    private string $password = '';
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;
    /** Couleur de l'avatar choisie par l'utilisateur (#rrggbb). */
    #[ORM\Column(length: 7, nullable: true)]
    private ?string $avatarColor = null;
    /** Préférences d'affichage (voir DEFAULT_PREFERENCES). */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $preferences = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;
    /** Niveau d'encadrement FFESSM : E1 (initiateur) à E4 (MF2) ; détermine les prérogatives de validation. */
    #[ORM\Column(length: 2, nullable: true)]
    private ?string $level = null;
    /** Titulaire de l'attestation de tuteur de stage initiateur (TSI). */
    #[ORM\Column(options: ['default' => false])]
    private bool $tsi = false;
    /** Super administrateur : accède à tous les clubs avec tous les droits, crée les clubs. */
    #[ORM\Column(options: ['default' => false])]
    private bool $superAdmin = false;
    /** @var Collection<int, Membership> clubs du compte (avec les droits propres à chacun) */
    #[ORM\OneToMany(targetEntity: Membership::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    private Collection $memberships;

    /**
     * Droits dans l'application, propres à chaque club (Membership), cumulables :
     *  - ROLE_PLANNING : créneaux, bassins, exceptions, DP, partage du planning, création des sections ;
     *  - ROLE_TRAINING : pédagogie — tous les stagiaires, encadrants et responsables des sections, cursus, examens ;
     *  - ROLE_ADMIN    : comptes, import, « voir en tant que », et tous les autres droits ;
     *  - ROLE_VIEWER   : compte de consultation (bureau…) : lecture seule, exclusif des autres.
     * Tout compte non « consultation » est encadrant (ROLE_INSTRUCTOR) : ses sections, ses stagiaires.
     */
    public const ROLES = Membership::ROLES;
    /** Préférences et valeurs autorisées (la première est la valeur par défaut). */
    public const PREFERENCES = [
        'homePage' => ['planning', 'sections'],
        'planningView' => ['month', 'week'],
        'onlyMine' => [false, true],
    ];
    private const AVATAR_COLORS = ['#0b6aa8', '#1e8449', '#7d3c98', '#c0392b', '#d35400', '#0e8a96', '#3949ab', '#8d5524'];

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->memberships = new ArrayCollection();
    }

    // ---------------------------------------------------------------- club courant

    /**
     * Appartenance au club courant (ClubContext) ; $create : la crée si besoin (comptes, import).
     * Les droits, la case DP et la fonction de président viennent de cette appartenance.
     */
    public function membership(bool $create = false): ?Membership
    {
        $club = ClubContext::club();
        if (!$club) return null;
        foreach ($this->memberships as $m) if ($m->getClub() === $club || ($club->getId() && $m->getClub()?->getId() === $club->getId())) return $m;
        if (!$create) return null;
        $m = new Membership($this, $club);
        $this->memberships->add($m);
        return $m;
    }
    /** @return Collection<int, Membership> */
    public function getMemberships(): Collection { return $this->memberships; }
    public function isSuperAdmin(): bool { return $this->superAdmin; }
    public function setSuperAdmin(bool $b): static { $this->superAdmin = $b; return $this; }
    /** Membre actif du club courant (ou super administrateur). */
    public function inClub(): bool { return $this->superAdmin || (bool) $this->membership()?->isActive(); }
    private function hasRole(string $r): bool { return (bool) $this->membership()?->isActive() && $this->membership()->has($r); }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $e): static { $this->email = mb_strtolower(trim($e)); return $this; }
    public function getName(): string { return $this->name; }
    public function setName(string $n): static { $this->name = $n; return $this; }
    /** Rôles Symfony dans le club courant (hors club : ROLE_USER seulement, ou super administrateur). */
    public function getRoles(): array
    {
        if ($this->superAdmin) return ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_PLANNING', 'ROLE_TRAINING', 'ROLE_INSTRUCTOR', 'ROLE_USER'];
        $m = $this->membership();
        if (!$m || !$m->isActive()) return ['ROLE_USER'];
        if ($m->has('ROLE_VIEWER')) return ['ROLE_VIEWER', 'ROLE_USER'];
        return array_values(array_unique([...$m->getRoles(), 'ROLE_INSTRUCTOR', 'ROLE_USER']));
    }
    /** Droits dans le club courant (crée l'appartenance si besoin). */
    public function setRoles(array $r): static { $this->membership(true)->setRoles($r); return $this; }
    /** Droits enregistrés dans le club courant (sans ROLE_INSTRUCTOR implicite). */
    public function getStoredRoles(): array { return $this->membership()?->getRoles() ?? []; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $a): static { $this->active = $a; return $this; }
    public function isAdmin(): bool { return $this->superAdmin || $this->hasRole('ROLE_ADMIN'); }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $p): static { $this->password = $p; return $this; }
    public function getUserIdentifier(): string { return $this->email; }
    public function eraseCredentials(): void {}
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $p): static { $this->phone = ($p !== null && trim($p) !== '') ? trim($p) : null; return $this; }
    public function getAvatarColor(): string { return $this->avatarColor ?? self::AVATAR_COLORS[($this->id ?? 0) % count(self::AVATAR_COLORS)]; }
    public function setAvatarColor(?string $c): static { $this->avatarColor = $c !== null ? strtolower($c) : null; return $this; }
    /** Préférences complètes (valeurs par défaut pour celles non choisies). */
    public function getPreferences(): array
    {
        $out = [];
        // une valeur qui n'existe plus (ancienne version) reprend la valeur par défaut
        foreach (self::PREFERENCES as $key => $allowed) $out[$key] = in_array($this->preferences[$key] ?? null, $allowed, true) ? $this->preferences[$key] : $allowed[0];
        return $out;
    }
    public function setPreferences(array $p): static { $this->preferences = $p; return $this; }
    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function getLastLoginAt(): ?\DateTimeImmutable { return $this->lastLoginAt; }
    public function setLastLoginAt(\DateTimeImmutable $d): static { $this->lastLoginAt = $d; return $this; }
    public function getLevel(): ?string { return $this->level; }
    public function setLevel(?string $l): static { $this->level = $l; return $this; }
    public function isTsi(): bool { return $this->tsi; }
    public function setTsi(bool $b): static { $this->tsi = $b; return $this; }
    /** Case DP dans le club courant. */
    public function isDp(): bool { return (bool) $this->membership()?->isDp(); }
    public function setDp(bool $b): static { $this->membership(true)->setDp($b); return $this; }
    /** Président (ou délégué) du club courant. */
    public function canIssue(): bool { return (bool) $this->membership()?->canIssue(); }
    public function setCanIssue(bool $b): static { $this->membership(true)->setCanIssue($b); return $this; }
    /** Compte de consultation dans le club courant : lecture seule, pas encadrant. */
    public function isViewer(): bool { return !$this->superAdmin && $this->hasRole('ROLE_VIEWER'); }
    /** Droit Planning (ou administrateur). */
    public function canPlan(): bool { return $this->hasRole('ROLE_PLANNING') || $this->isAdmin(); }
    /** Droit Pédagogie (ou administrateur). */
    public function canTeach(): bool { return $this->hasRole('ROLE_TRAINING') || $this->isAdmin(); }
}
