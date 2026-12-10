<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class LoginThrottlingTest extends WebTestCase
{
    public function testSixthAttemptIsBlockedEvenWithTheCorrectPassword(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $client->setServerParameter('REMOTE_ADDR', '203.0.113.1');
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $client->request('POST', '/login_check', ['_csrf_token' => 'csrf-token', '_username' => 'admin', '_password' => 'wrong-password']);
            $this->assertResponseRedirects('http://localhost/login');
            $client->followRedirect();
            $this->assertSelectorTextContains('.error', 'Invalid credentials.');
        }

        $client->request('POST', '/login_check', ['_csrf_token' => 'csrf-token', '_username' => 'admin', '_password' => 'testadmin']);
        $this->assertResponseRedirects('http://localhost/login');
        $client->followRedirect();
        $this->assertSelectorTextContains('.error', 'Too many failed login attempts');

        $client->setServerParameter('REMOTE_ADDR', '203.0.113.2');
        $client->request('POST', '/login_check', ['_csrf_token' => 'csrf-token', '_username' => 'admin', '_password' => 'testadmin']);
        $client->request('GET', '/login');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.error');
    }

    public function testRotatingUsernamesCannotBypassTheIpLimit(): void
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $client->setServerParameter('REMOTE_ADDR', '203.0.113.3');
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');

        for ($attempt = 0; $attempt < 25; ++$attempt) {
            $client->request('POST', '/login_check', ['_csrf_token' => 'csrf-token', '_username' => 'unknown-' . $attempt, '_password' => 'wrong-password']);
            $client->followRedirect();
            $this->assertSelectorTextContains('.error', 'Invalid credentials.');
        }

        $client->request('POST', '/login_check', ['_csrf_token' => 'csrf-token', '_username' => 'another-account', '_password' => 'wrong-password']);
        $client->followRedirect();
        $this->assertSelectorTextContains('.error', 'Too many failed login attempts');
    }
}
