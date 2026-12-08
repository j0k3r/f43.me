<?php

namespace App\Tests\HttpClient;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Http\Client\Common\HttpMethodsClientInterface;
use Http\Client\Common\Plugin;
use Http\Client\Common\Plugin\RedirectPlugin;
use Http\Client\Common\PluginClient;
use Http\Client\Exception\RequestException;
use Http\Mock\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

class SsrfProtectionTest extends KernelTestCase
{
    public static function dataPrivateUrls(): array
    {
        return [
            ['http://127.0.0.1/post/1'],
            ['http://10.0.0.1/post/1'],
            ['http://192.168.1.1/post/1'],
            ['http://169.254.169.254/post/1'],
        ];
    }

    #[DataProvider('dataPrivateUrls')]
    public function testPrivateDestinationsNeverReachTheTransport(string $url): void
    {
        $transport = new Client();
        $client = $this->createClient($transport);

        try {
            $client->sendRequest(new Request('GET', $url));
            $this->fail('A private destination must be rejected.');
        } catch (RequestException) {
            $this->assertCount(0, $transport->getRequests());
        }
    }

    public function testRedirectToPrivateDestinationIsRejected(): void
    {
        $transport = new Client();
        $transport->addResponse(new Response(302, ['Location' => 'http://127.0.0.1/post/1']));
        $client = $this->createClient($transport);

        try {
            $client->sendRequest(new Request('GET', 'http://93.184.215.14/post/1'));
            $this->fail('A redirect to a private destination must be rejected.');
        } catch (RequestException) {
            $this->assertCount(1, $transport->getRequests());
        }
    }

    public function testPublicDestinationStillReachesTheTransport(): void
    {
        $transport = new Client();
        $transport->addResponse(new Response(200));
        $response = $this->createClient($transport)->sendRequest(new Request('GET', 'https://93.184.215.14/post/1'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertCount(1, $transport->getRequests());
    }

    public function testConfiguredSharedClientBlocksPrivateDestinations(): void
    {
        self::bootKernel();
        $client = static::getContainer()->get(HttpMethodsClientInterface::class);

        $this->expectException(RequestException::class);
        $client->get('http://127.0.0.1/post/1');
    }

    private function createClient(Client $transport): PluginClient
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/packages/httplug.yaml');
        $this->assertSame('httplug.plugin.ssrf_protection', $config['httplug']['clients']['default']['plugins'][0]);
        $class = $config['services']['httplug.plugin.ssrf_protection']['class'];
        $plugin = new $class();
        $this->assertInstanceOf(Plugin::class, $plugin);

        return new PluginClient($transport, [$plugin, new RedirectPlugin()]);
    }
}
