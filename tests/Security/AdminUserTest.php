<?php

namespace App\Tests\Security;

use App\Security\AdminUser;
use App\Security\AdminUserProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

class AdminUserTest extends TestCase
{
    private const string SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function testSessionContainsNoCredentialsAndRotationInvalidatesIt(): void
    {
        $user = new AdminUser('dummy-password-hash', self::SECRET);
        $serialized = serialize($user);
        $this->assertStringNotContainsString(self::SECRET, $serialized);
        $this->assertStringNotContainsString('dummy-password-hash', $serialized);
        $restored = unserialize($serialized, ['allowed_classes' => [AdminUser::class]]);
        $this->assertTrue($restored->isEqualTo($user));
        $this->assertFalse($restored->isEqualTo(new AdminUser('different-password', self::SECRET)));
        $this->assertFalse($restored->isEqualTo(new AdminUser('dummy-password-hash', str_repeat('A', 32))));
        $provider = new AdminUserProvider('dummy-password-hash', self::SECRET);
        $configuration = $provider->refreshUser($restored)->getTotpAuthenticationConfiguration();
        $this->assertNotNull($configuration);
        $this->assertSame(self::SECRET, $configuration->getSecret());
    }

    public function testRotatingTheSecretRejectsAnExistingUserOnRefresh(): void
    {
        $previous = new AdminUser('dummy-password-hash', self::SECRET);
        $provider = new AdminUserProvider('dummy-password-hash', str_repeat('A', 32));
        $this->expectException(UserNotFoundException::class);
        $provider->refreshUser($previous);
    }

    public function testMissingSecretNeverDisablesMfa(): void
    {
        $this->expectException(\LogicException::class);
        (new AdminUserProvider('dummy-password-hash', ''))->loadUserByIdentifier('admin');
    }
}
