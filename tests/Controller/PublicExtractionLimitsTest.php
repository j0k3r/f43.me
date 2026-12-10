<?php

namespace App\Tests\Controller;

use App\Content\Extractor;
use App\Content\SiteConfigTest;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PublicExtractionLimitsTest extends WebTestCase
{
    public function testQuotaIsPerDirectIpAndDoesNotTrustForwardedHeaders(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $extractor = $this->createMock(Extractor::class);
        $extractor->expects($this->exactly(11))->method('parseContent')->willReturnSelf();
        static::getContainer()->set(Extractor::class, $extractor);
        $client->setServerParameter('REMOTE_ADDR', '203.0.113.30');
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $client->request('GET', '/feed/test');
        $this->assertResponseIsSuccessful();
        for ($i = 0; $i < 10; ++$i) {
            $client->request('POST', '/feed/test', ['item_test' => ['link' => 'https://example.test/', '_token' => 'csrf-token']]);
            $this->assertResponseIsSuccessful();
        }

        $client->setServerParameter('HTTP_X_FORWARDED_FOR', '203.0.113.31');
        $client->request('POST', '/feed/test', ['item_test' => ['link' => 'https://example.test/', '_token' => 'csrf-token']]);
        $this->assertResponseStatusCodeSame(429);
        $this->assertGreaterThanOrEqual(1, (int) $client->getResponse()->headers->get('Retry-After'));
        $client->request('GET', '/feed/test');
        $this->assertResponseIsSuccessful();
        $client->setServerParameter('REMOTE_ADDR', '203.0.113.32');
        $client->request('POST', '/feed/test', ['item_test' => ['link' => 'https://example.test/', '_token' => 'csrf-token']]);
        $this->assertResponseIsSuccessful();
    }

    public function testOversizedUtf8SiteconfigDoesNotReachExtractionOrDisk(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $extractor = $this->createMock(Extractor::class);
        $extractor->expects($this->never())->method('parseContent');
        static::getContainer()->set(Extractor::class, $extractor);
        $tester = $this->createMock(SiteConfigTest::class);
        $tester->expects($this->never())->method('run');
        static::getContainer()->set(SiteConfigTest::class, $tester);
        $client->request('POST', '/feed/test', ['item_test' => [
            'link' => 'https://example.test/',
            'siteconfig' => str_repeat('é', 32769),
            '_token' => 'csrf-token',
        ]], [], ['HTTP_ORIGIN' => 'http://localhost']);
        $this->assertResponseStatusCodeSame(422);
    }
}
