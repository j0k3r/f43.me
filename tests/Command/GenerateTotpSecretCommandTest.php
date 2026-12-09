<?php

namespace App\Tests\Command;

use App\Command\GenerateTotpSecretCommand;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\Console\Tester\CommandTester;

class GenerateTotpSecretCommandTest extends TestCase
{
    public function testGenerationUsesThePackageAndDoesNotPersistASecret(): void
    {
        $authenticator = $this->createMock(TotpAuthenticatorInterface::class);
        $authenticator->expects($this->once())->method('generateSecret')->willReturn('dummy-new-secret');
        $command = new CommandTester(new GenerateTotpSecretCommand($authenticator));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
        $this->assertSame("dummy-new-secret\n", $command->getDisplay());
    }
}
