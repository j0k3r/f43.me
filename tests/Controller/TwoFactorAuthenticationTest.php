<?php

namespace App\Tests\Controller;

use App\Security\AdminUserProvider;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

class TwoFactorAuthenticationTest extends WebTestCase
{
    public function testPasswordAloneDoesNotGrantAdminAccess(): void
    {
        $client = $this->passwordLogin('203.0.113.20');
        $this->assertResponseRedirects('/2fa');
        $client->followRedirect();
        $this->assertSelectorExists('input[name="_auth_code"][autocomplete="one-time-code"][inputmode="numeric"]');
        $this->assertSelectorCount(2, 'article.grid > div');
        $this->assertSelectorExists('article.grid form button.contrast');
        $this->assertSelectorExists('link[rel="stylesheet"][href*="/styles/login"]');
        $client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/2fa');
        $client->request('GET', '/feed/test');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/feed/new"]');

        $this->submitCode($client, $this->currentCode());
        $this->assertResponseRedirects('/dashboard');
        $client->request('GET', '/login');
        $this->assertResponseRedirects('/dashboard');
    }

    #[TestWith(['/'])]
    #[TestWith(['/feed/test'])]
    public function testPublicRefererDoesNotSkipTheTotpPrompt(string $referer): void
    {
        $client = $this->passwordLogin('203.0.113.24', $referer);
        $this->assertResponseRedirects('/2fa');
        $client->followRedirect();
        $this->assertSelectorExists('input[name="_auth_code"]');
    }

    public function testExistingPasswordOnlySessionMustSignInAgain(): void
    {
        $client = static::createClient();
        $client->loginUser(new InMemoryUser('admin', 'testadmin', ['ROLE_ADMIN']));
        $client->request('GET', '/login');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="_password"]');
        $client->request('GET', '/dashboard');
        $this->assertResponseRedirects('http://localhost/login');
    }

    public function testMissingCsrfTokenDoesNotCompleteAuthentication(): void
    {
        $client = $this->passwordLogin('203.0.113.21');
        $client->request('POST', '/2fa_check', ['_auth_code' => $this->currentCode()]);
        $this->assertResponseRedirects('/2fa');
        $client->followRedirect();
        $this->assertSelectorExists('.error');
        $client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/2fa');
    }

    public function testOtpAttemptsAreThrottled(): void
    {
        $client = $this->passwordLogin('203.0.113.22');
        for ($i = 0; $i < 5; ++$i) {
            $this->submitCode($client, 'not-a-code');
            $this->assertResponseRedirects('/2fa');
        }

        $this->submitCode($client, $this->currentCode());
        $client->followRedirect();
        $this->assertSelectorTextContains('.error', 'Too many');
        $client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/2fa');
    }

    public function testUsedCodeCannotBeReplayedInAnotherSession(): void
    {
        $client = $this->passwordLogin('203.0.113.23');
        $code = $this->currentCode();
        $this->submitCode($client, $code);
        $this->assertResponseRedirects('/dashboard');
        $crawler = $client->request('GET', '/feed/test');
        $client->click($crawler->selectLink('Logout')->link());
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->filter('form button')->form(), ['_username' => 'admin', '_password' => 'testadmin'], ['HTTP_ORIGIN' => 'http://localhost']);
        $this->submitCode($client, $code);
        $this->assertResponseRedirects('/2fa');
        $client->followRedirect();
        $this->assertSelectorTextContains('.error', 'already been used');
        $client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/2fa');
    }

    private function passwordLogin(string $ip, string $referer = '/login'): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::getContainer()->get('app.totp_reuse_cache')->clear();
        $client->setServerParameter('REMOTE_ADDR', $ip);
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->filter('form button')->form(), ['_username' => 'admin', '_password' => 'testadmin'], ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_REFERER' => 'http://localhost' . $referer]);

        return $client;
    }

    private function currentCode(): string
    {
        $user = static::getContainer()->get(AdminUserProvider::class)->loadUserByIdentifier('admin');

        $configuration = $user->getTotpAuthenticationConfiguration();
        $this->assertNotNull($configuration);
        $secret = $configuration->getSecret();
        $this->assertNotSame('', $secret);

        return TOTP::createFromSecret($secret)->now();
    }

    private function submitCode(KernelBrowser $client, string $code): void
    {
        $crawler = $client->request('GET', '/2fa');
        $client->submit($crawler->filter('form button')->form(), ['_auth_code' => $code]);
    }
}
