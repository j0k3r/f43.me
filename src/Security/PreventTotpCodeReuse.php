<?php

namespace App\Security;

use Psr\Cache\CacheItemPoolInterface;
use Scheb\TwoFactorBundle\Security\Authentication\Exception\ReusedTwoFactorCodeException;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorCodeEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Security\Core\Exception\AuthenticationServiceException;

#[AsEventListener(event: TwoFactorAuthenticationEvents::CODE_VALID)]
final readonly class PreventTotpCodeReuse
{
    public function __construct(private CacheItemPoolInterface $cache, private LockFactory $lockFactory)
    {
    }

    public function __invoke(TwoFactorCodeEvent $event): void
    {
        if (!$event->getUser() instanceof AdminUser) {
            throw new AuthenticationServiceException('Unsupported TOTP user.');
        }

        // Scheb accepts spaces in codes: all equivalent inputs must consume the same single-use marker.
        $key = 'totp.' . hash('sha256', $event->getUser()->getUserIdentifier() . "\0" . str_replace(' ', '', $event->getCode()));
        $lock = $this->lockFactory->createLock($key);
        if (!$lock->acquire()) {
            throw new ReusedTwoFactorCodeException(ReusedTwoFactorCodeException::MESSAGE);
        }

        try {
            $item = $this->cache->getItem($key);
            if ($item->isHit()) {
                throw new ReusedTwoFactorCodeException(ReusedTwoFactorCodeException::MESSAGE);
            }
            $item->set(true)->expiresAfter(60);
            if (!$this->cache->save($item)) {
                throw new AuthenticationServiceException('Unable to store TOTP replay protection.');
            }
        } finally {
            $lock->release();
        }
    }
}
