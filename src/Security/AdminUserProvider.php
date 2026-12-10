<?php

namespace App\Security;

use Scheb\TwoFactorBundle\Model\PersisterInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<AdminUser> */
final class AdminUserProvider implements UserProviderInterface, PersisterInterface
{
    public function __construct(#[\SensitiveParameter] private readonly string $password, #[\SensitiveParameter] private readonly string $totpSecret)
    {
    }

    public function loadUserByIdentifier(string $identifier): AdminUser
    {
        if ('admin' !== strtolower($identifier)) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);
            throw $exception;
        }

        return new AdminUser($this->password, $this->totpSecret);
    }

    public function refreshUser(UserInterface $user): AdminUser
    {
        if ($user instanceof InMemoryUser) {
            throw new UserNotFoundException('Sign in again to complete two-factor authentication.');
        }
        if (!$user instanceof AdminUser) {
            throw new UnsupportedUserException('Unsupported administrator user.');
        }

        $refreshedUser = $this->loadUserByIdentifier($user->getUserIdentifier());
        if (!$user->isEqualTo($refreshedUser)) {
            // Scheb's in-progress token is not an AbstractToken: Symfony doesn't compare it itself.
            throw new UserNotFoundException('Administrator credentials changed; sign in again.');
        }

        return $refreshedUser;
    }

    public function supportsClass(string $class): bool
    {
        return \in_array($class, [AdminUser::class, InMemoryUser::class], true);
    }

    public function persist(object $user): void
    {
        throw new \LogicException('The administrator is configured through environment secrets, not a database.');
    }
}
