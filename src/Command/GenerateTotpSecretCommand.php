<?php

namespace App\Command;

use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:totp:generate', description: 'Generate a NEW TOTP secret locally; does not change configuration.')]
final class GenerateTotpSecretCommand extends Command
{
    public function __construct(private readonly TotpAuthenticatorInterface $authenticator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln($this->authenticator->generateSecret());

        return Command::SUCCESS;
    }
}
