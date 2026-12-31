<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use App\Validator\UniqueEmailOrGuest;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\Index(name: 'idx_users_email', columns: ['email'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEmailOrGuest]
#[UniqueEntity(fields: ['pseudo'], message: 'Ce pseudo est deja utilise')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /** Domain of the generated addresses of guests who have no email. */
    public const PLACEHOLDER_EMAIL_DOMAIN = '@tournament.local';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'email', type: 'string', length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email;

    #[ORM\Column(name: 'password', type: 'string')]
    private string $password;

    /** @var array<string> */
    #[ORM\Column(name: 'roles', type: 'json')]
    private array $roles = [];

    #[ORM\Column(name: 'pseudo', type: 'string', length: 50, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 50)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9_-]+$/', message: 'Pseudo can only contain letters, numbers, underscores and dashes')]
    private string $pseudo;

    #[ORM\Column(name: 'name', type: 'string', length: 100, nullable: true)]
    private ?string $name = null;

    #[ORM\Column(name: 'avatar', type: 'string', length: 255, nullable: true)]
    private ?string $avatar = null;

    #[ORM\Column(name: 'team_tag', type: 'string', length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9_-]*$/', message: 'Le tag ne peut contenir que des lettres, chiffres, tirets et underscores')]
    private ?string $teamTag = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'is_verified', type: 'boolean')]
    private bool $isVerified = false;

    /**
     * Notification preferences (FR67).
     *
     * @var array{d_minus_1: bool, h_minus_1: bool, round_start: bool, channels: array{email: bool, push: bool}}
     */
    #[ORM\Column(name: 'notification_preferences', type: 'json')]
    private array $notificationPreferences = [
        'd_minus_1' => true,
        'h_minus_1' => true,
        'round_start' => true,
        'channels' => [
            'email' => true,
            'push' => false,
        ],
    ];

    /**
     * User's preferred theme color.
     * Valid values: orange, blue, green, purple, rose
     */
    #[ORM\Column(name: 'theme_color', type: 'string', length: 20, nullable: true)]
    private ?string $themeColor = 'orange';

    /**
     * User's preferred theme mode.
     * Valid values: light, dark
     */
    #[ORM\Column(name: 'theme_mode', type: 'string', length: 10, nullable: true)]
    private ?string $themeMode = 'light';

    /**
     * Privacy settings for GDPR compliance.
     *
     * @var array{show_real_name: bool, show_in_results: bool, show_match_history: bool}
     */
    #[ORM\Column(name: 'privacy_settings', type: 'json')]
    private array $privacySettings = [
        'show_real_name' => false,
        'show_in_results' => true,
        'show_match_history' => true,
    ];

    /**
     * Whether this user is a guest (created by organizer, no real account).
     */
    #[ORM\Column(name: 'is_guest', type: 'boolean', options: ['default' => false])]
    private bool $isGuest = false;

    /**
     * Token for claiming a guest account (bulk import feature).
     */
    #[ORM\Column(name: 'claim_token', type: 'string', length: 64, nullable: true, unique: true)]
    private ?string $claimToken = null;

    /**
     * Expiration date for the claim token.
     */
    #[ORM\Column(name: 'claim_token_expires_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $claimTokenExpiresAt = null;

    /**
     * Whether this user was created via OAuth (no local password initially).
     */
    #[ORM\Column(name: 'created_via_oauth', type: 'boolean', options: ['default' => false])]
    private bool $createdViaOauth = false;

    /** @var Collection<int, UserOAuthLink> */
    #[ORM\OneToMany(targetEntity: UserOAuthLink::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $oauthLinks;

    /** @var Collection<int, Registration> */
    #[ORM\OneToMany(targetEntity: Registration::class, mappedBy: 'player', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $registrations;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->roles = ['ROLE_USER'];
        $this->registrations = new ArrayCollection();
        $this->oauthLinks = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /**
     * @see UserInterface
     *
     * @return array<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        if (!in_array('ROLE_USER', $roles, true)) {
            $roles[] = 'ROLE_USER';
        }

        return array_unique($roles);
    }

    /**
     * @param array<string> $roles
     */
    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    public function addRole(string $role): self
    {
        if (!in_array($role, $this->roles, true)) {
            $this->roles[] = $role;
        }

        return $this;
    }

    public function removeRole(string $role): self
    {
        if ($role === 'ROLE_USER') {
            return $this; // Cannot remove ROLE_USER
        }

        $this->roles = array_filter($this->roles, fn (string $r) => $r !== $role);

        return $this;
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles(), true);
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    public function getPseudo(): string
    {
        return $this->pseudo;
    }

    public function setPseudo(string $pseudo): self
    {
        $this->pseudo = $pseudo;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function setAvatar(?string $avatar): self
    {
        $this->avatar = $avatar;

        return $this;
    }

    public function getTeamTag(): ?string
    {
        return $this->teamTag;
    }

    public function setTeamTag(?string $teamTag): self
    {
        $this->teamTag = $teamTag;

        return $this;
    }

    /**
     * Get display name with team tag if set.
     * Format: [TAG] Pseudo or just Pseudo if no tag.
     * For guest accounts, returns their real name instead.
     */
    public function getDisplayName(): string
    {
        // For guests, return their real name
        if ($this->isGuest && $this->name) {
            return $this->name;
        }

        if ($this->teamTag) {
            return '[' . $this->teamTag . '] ' . $this->pseudo;
        }

        return $this->pseudo;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): self
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    /**
     * Whether emails can reach this user. Guests imported with their own address have one,
     * guests added by name only have a generated placeholder.
     */
    public function hasRealEmail(): bool
    {
        return !str_ends_with(strtolower($this->email), self::PLACEHOLDER_EMAIL_DOMAIN);
    }

    public function isGuest(): bool
    {
        return $this->isGuest;
    }

    public function setIsGuest(bool $isGuest): self
    {
        $this->isGuest = $isGuest;

        return $this;
    }

    public function getClaimToken(): ?string
    {
        return $this->claimToken;
    }

    public function setClaimToken(?string $claimToken): self
    {
        $this->claimToken = $claimToken;

        return $this;
    }

    public function getClaimTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->claimTokenExpiresAt;
    }

    public function setClaimTokenExpiresAt(?\DateTimeImmutable $claimTokenExpiresAt): self
    {
        $this->claimTokenExpiresAt = $claimTokenExpiresAt;

        return $this;
    }

    /**
     * Generate a new claim token for guest account activation.
     * Token expires after 6 months.
     */
    public function generateClaimToken(): void
    {
        $this->claimToken = Uuid::v4()->toRfc4122();
        $this->claimTokenExpiresAt = new \DateTimeImmutable('+6 months');
    }

    /**
     * Check if this account can be claimed (is a guest with valid token).
     */
    public function isClaimable(): bool
    {
        return $this->isGuest
            && $this->claimToken !== null
            && $this->claimTokenExpiresAt !== null
            && $this->claimTokenExpiresAt > new \DateTimeImmutable();
    }

    /**
     * Claim this guest account by setting pseudo and password.
     * Converts the guest account to a full account.
     *
     * @throws \LogicException if account is not claimable
     */
    public function claim(string $pseudo, string $hashedPassword): void
    {
        if (!$this->isClaimable()) {
            throw new \LogicException('Account is not claimable');
        }

        $this->pseudo = $pseudo;
        $this->password = $hashedPassword;
        $this->isGuest = false;
        $this->claimToken = null;
        $this->claimTokenExpiresAt = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @return Collection<int, Registration>
     */
    public function getRegistrations(): Collection
    {
        return $this->registrations;
    }

    public function addRegistration(Registration $registration): self
    {
        if (!$this->registrations->contains($registration)) {
            $this->registrations->add($registration);
        }

        return $this;
    }

    public function removeRegistration(Registration $registration): self
    {
        $this->registrations->removeElement($registration);

        return $this;
    }

    /**
     * Get notification preferences (FR67).
     *
     * @return array{d_minus_1: bool, h_minus_1: bool, round_start: bool, channels: array{email: bool, push: bool}}
     */
    public function getNotificationPreferences(): array
    {
        return $this->notificationPreferences;
    }

    /**
     * Set notification preferences (FR67).
     *
     * @param array{d_minus_1?: bool, h_minus_1?: bool, round_start?: bool, channels?: array{email?: bool, push?: bool}} $notificationPreferences
     */
    public function setNotificationPreferences(array $notificationPreferences): self
    {
        $this->notificationPreferences = array_merge($this->notificationPreferences, $notificationPreferences);

        return $this;
    }

    /**
     * Check if a specific notification type is enabled.
     */
    public function isNotificationEnabled(string $type): bool
    {
        return $this->notificationPreferences[$type] ?? true;
    }

    /**
     * Check if email channel is enabled.
     */
    public function isEmailNotificationEnabled(): bool
    {
        return $this->notificationPreferences['channels']['email'] ?? true;
    }

    /**
     * Check if push channel is enabled.
     */
    public function isPushNotificationEnabled(): bool
    {
        return $this->notificationPreferences['channels']['push'] ?? false;
    }

    /**
     * Set a specific notification preference.
     */
    public function setNotificationPreference(string $key, bool $value): self
    {
        if (str_starts_with($key, 'channels.')) {
            $channel = substr($key, strlen('channels.'));
            $this->notificationPreferences['channels'][$channel] = $value;
        } else {
            $this->notificationPreferences[$key] = $value;
        }

        return $this;
    }

    /**
     * Get privacy settings.
     *
     * @return array{show_real_name: bool, show_in_results: bool, show_match_history: bool}
     */
    public function getPrivacySettings(): array
    {
        return $this->privacySettings;
    }

    /**
     * Set privacy settings.
     *
     * @param array{show_real_name?: bool, show_in_results?: bool, show_match_history?: bool} $privacySettings
     */
    public function setPrivacySettings(array $privacySettings): self
    {
        $this->privacySettings = array_merge($this->privacySettings, $privacySettings);

        return $this;
    }

    /**
     * Check if real name should be displayed publicly.
     */
    public function shouldShowRealName(): bool
    {
        return $this->privacySettings['show_real_name'] ?? false;
    }

    /**
     * Check if user should appear in public results.
     */
    public function shouldShowInResults(): bool
    {
        return $this->privacySettings['show_in_results'] ?? true;
    }

    /**
     * Check if match history should be public.
     */
    public function shouldShowMatchHistory(): bool
    {
        return $this->privacySettings['show_match_history'] ?? true;
    }

    /**
     * Get user's preferred theme color.
     */
    public function getThemeColor(): string
    {
        return $this->themeColor ?? 'orange';
    }

    /**
     * Set user's preferred theme color.
     */
    public function setThemeColor(?string $themeColor): self
    {
        $validColors = ['orange', 'blue', 'green', 'purple', 'rose'];
        if ($themeColor === null || in_array($themeColor, $validColors, true)) {
            $this->themeColor = $themeColor;
        }

        return $this;
    }

    /**
     * Get user's preferred theme mode.
     */
    public function getThemeMode(): string
    {
        return $this->themeMode ?? 'light';
    }

    /**
     * Set user's preferred theme mode.
     */
    public function setThemeMode(?string $themeMode): self
    {
        $validModes = ['light', 'dark'];
        if ($themeMode === null || in_array($themeMode, $validModes, true)) {
            $this->themeMode = $themeMode;
        }

        return $this;
    }

    /**
     * Check if this user was created via OAuth.
     */
    public function isCreatedViaOauth(): bool
    {
        return $this->createdViaOauth;
    }

    /**
     * Set whether this user was created via OAuth.
     */
    public function setCreatedViaOauth(bool $createdViaOauth): self
    {
        $this->createdViaOauth = $createdViaOauth;

        return $this;
    }

    /**
     * Check if user has a local password set.
     * Users created via OAuth initially have no password (empty or placeholder hash).
     */
    public function hasLocalPassword(): bool
    {
        // If not created via OAuth, they have a password
        if (!$this->createdViaOauth) {
            return true;
        }

        // Check if password is set and not empty/placeholder
        return $this->password !== '' && $this->password !== 'OAUTH_NO_PASSWORD';
    }

    /**
     * @return Collection<int, UserOAuthLink>
     */
    public function getOauthLinks(): Collection
    {
        return $this->oauthLinks;
    }

    /**
     * Get OAuth link for a specific provider.
     */
    public function getOAuthLink(string $provider): ?UserOAuthLink
    {
        foreach ($this->oauthLinks as $link) {
            if ($link->getProvider() === $provider) {
                return $link;
            }
        }

        return null;
    }

    /**
     * Check if user has an OAuth link for a specific provider.
     */
    public function hasOAuthLink(string $provider): bool
    {
        return $this->getOAuthLink($provider) !== null;
    }

    /**
     * Add an OAuth link.
     */
    public function addOauthLink(UserOAuthLink $oauthLink): self
    {
        if (!$this->oauthLinks->contains($oauthLink)) {
            $this->oauthLinks->add($oauthLink);
            $oauthLink->setUser($this);
        }

        return $this;
    }

    /**
     * Remove an OAuth link.
     */
    public function removeOauthLink(UserOAuthLink $oauthLink): self
    {
        $this->oauthLinks->removeElement($oauthLink);

        return $this;
    }
}
