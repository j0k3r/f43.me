<?php

namespace App\Tests\Configuration;

use PHPUnit\Framework\TestCase;

class SecurityTxtTest extends TestCase
{
    public function testDisclosureContactAndExpiryRemainValid(): void
    {
        $root = \dirname(__DIR__, 2);
        $this->assertFileExists($root . '/public/.well-known/security.txt');
        $content = file_get_contents($root . '/public/.well-known/security.txt');
        $this->assertNotFalse($content);
        $this->assertMatchesRegularExpression('//u', $content);
        $contact = 'https://github.com/j0k3r/f43.me/security/advisories/new';
        $this->assertStringContainsString('Contact: ' . $contact . "\n", $content);
        $this->assertStringContainsString($contact, (string) file_get_contents($root . '/SECURITY.md'));
        $this->assertStringContainsString("Canonical: https://f43.me/.well-known/security.txt\n", $content);
        $this->assertStringContainsString("Policy: https://github.com/j0k3r/f43.me/security/policy\n", $content);
        $this->assertSame(1, preg_match_all('/^Expires: (.+)$/m', $content, $matches));

        $expires = new \DateTimeImmutable($matches[1][0]);
        $this->assertSame($matches[1][0], $expires->format('Y-m-d\TH:i:s\Z'));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->assertGreaterThan($now, $expires, 'Renew security.txt before its contact information expires.');
        $this->assertLessThan($now->modify('+1 year'), $expires);
    }
}
