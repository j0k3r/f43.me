<?php

namespace App\Security;

use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class AdminUser implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface, TwoFactorInterface
{
    private string $credentialVersion;

    public function __construct(#[\SensitiveParameter] private ?string $password, #[\SensitiveParameter] private ?string $totpSecret)
    {
        if (null === $totpSecret || !preg_match('/^[A-Z2-7]{32,}$/D', $totpSecret)) {
            throw new \LogicException('Configure ADMIN_TOTP_SECRET with a generated Base32 secret before signing in.');
        }
        $this->credentialVersion = hash('sha256', $password . "\0" . $totpSecret);
    }

    public function __serialize(): array
    {
        // Refresh from the provider each request; keep neither authentication secret in session files.
        return ['credentialVersion' => $this->credentialVersion];
    }

    public function __unserialize(array $data): void
    {
        $this->credentialVersion = $data['credentialVersion'];
        $this->password = $this->totpSecret = null;
    }

    public function getUserIdentifier(): string
    {
        return 'admin';
    }

    public function getRoles(): array
    {
        return ['ROLE_ADMIN'];
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return true;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->getUserIdentifier();
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        return null === $this->totpSecret ? null : new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && hash_equals($this->credentialVersion, $user->credentialVersion);
    }
}
