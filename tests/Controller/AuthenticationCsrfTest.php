<?php

namespace App\Tests\Controller;

use Symfony\Component\Security\Core\Exception\LogoutException;

class AuthenticationCsrfTest extends FeedWebTestCase
{
    public function testLoginRejectsMissingTokenAndForeignOrigin(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $client->setServerParameter('REMOTE_ADDR', '203.0.113.10');

        foreach ([
            ['http://localhost', []],
            ['https://attacker.example', ['_csrf_token' => 'csrf-token']],
        ] as [$origin, $token]) {
            $client->request('POST', '/login_check', $token + ['_username' => 'admin', '_password' => 'testadmin'], [], ['HTTP_ORIGIN' => $origin, 'HTTP_REFERER' => $origin . '/login']);
            $this->assertResponseRedirects('http://localhost/login');
            $client->followRedirect();
            $this->assertSelectorTextContains('.error', 'Invalid CSRF token.');
        }

        $crawler = $client->request('GET', '/login');
        $this->assertCount(1, $crawler->filter('input[name="_csrf_token"]'));
        $client->submit($crawler->filter('form button')->form(), ['_username' => 'admin', '_password' => 'wrong-password'], ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertResponseRedirects('http://localhost/login');
        $client->followRedirect();
        $this->assertSelectorTextContains('.error', 'Invalid credentials.');
    }

    public function testLogoutRequiresTokenAndSameOrigin(): void
    {
        $client = $this->getAuthorizedClient();
        $client->catchExceptions(false);

        foreach (['/logout', '/logout?_csrf_token=csrf-token'] as $url) {
            try {
                $client->request('GET', $url, [], [], ['HTTP_REFERER' => 'https://attacker.example']);
                $this->fail('Cross-origin logout must be rejected.');
            } catch (LogoutException) {
                // Authentication must survive a rejected logout.
            }
            $client->request('GET', '/login');
            $this->assertResponseRedirects('/dashboard');
        }

        $crawler = $client->request('GET', '/feed/test');
        $link = $crawler->selectLink('Logout')->link();
        $this->assertStringContainsString('_csrf_token=', $link->getUri());
        $client->request('GET', $link->getUri(), [], [], ['HTTP_REFERER' => 'http://localhost/feed/test']);
        $this->assertResponseRedirects('http://localhost/');
        $client->catchExceptions(true);
        $client->request('GET', '/dashboard');
        $this->assertResponseRedirects('http://localhost/login');
    }
}
