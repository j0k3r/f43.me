<?php

namespace App\Tests\Security;

use App\Security\AdminUser;
use App\Security\PreventTotpCodeReuse;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Security\Authentication\Exception\ReusedTwoFactorCodeException;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorCodeEvent;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

class PreventTotpCodeReuseTest extends TestCase
{
    public function testEquivalentCodesCannotBeReused(): void
    {
        $listener = new PreventTotpCodeReuse(new ArrayAdapter(), new LockFactory(new InMemoryStore()));
        $user = new AdminUser('dummy-password', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
        $listener(new TwoFactorCodeEvent($user, '123456'));
        $this->expectException(ReusedTwoFactorCodeException::class);
        $listener(new TwoFactorCodeEvent($user, '123 456'));
    }

    public function testCacheWriteFailureRefusesAuthentication(): void
    {
        $cache = $this->createMock(\Psr\Cache\CacheItemPoolInterface::class);
        $cache->method('getItem')->willReturn((new ArrayAdapter())->getItem('test'));
        $cache->expects($this->once())->method('save')->willReturn(false);
        $listener = new PreventTotpCodeReuse($cache, new LockFactory(new InMemoryStore()));
        $user = new AdminUser('dummy-password', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
        $this->expectException(\Symfony\Component\Security\Core\Exception\AuthenticationServiceException::class);
        $listener(new TwoFactorCodeEvent($user, '123456'));
    }

    public function testSimultaneousValidationCannotPassTheSameLock(): void
    {
        $factory = new LockFactory(new InMemoryStore());
        $user = new AdminUser('dummy-password', 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
        $key = 'totp.' . hash('sha256', "admin\0" . '123456');
        $firstRequest = $factory->createLock($key);
        $this->assertTrue($firstRequest->acquire());
        try {
            $listener = new PreventTotpCodeReuse(new ArrayAdapter(), $factory);
            $this->expectException(ReusedTwoFactorCodeException::class);
            $listener(new TwoFactorCodeEvent($user, '123456'));
        } finally {
            $firstRequest->release();
        }
    }
}
