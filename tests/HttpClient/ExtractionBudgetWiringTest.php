<?php

namespace App\Tests\HttpClient;

use App\HttpClient\ExtractionBudget;
use App\HttpClient\ExtractionLimitException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ExtractionBudgetWiringTest extends KernelTestCase
{
    public function testSharedGrabyAndImgurClientsConsumeTheSameWireBudget(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        foreach (['test.http_stack', 'test.imgur_stack'] as $id) {
            $stack = $container->get($id);
            $this->assertInstanceOf(HandlerStack::class, $stack);
            $stack->setHandler(new MockHandler(array_fill(0, 10, new Response(200, [], '{"data":{}}'))));
        }
        $budget = $container->get(ExtractionBudget::class);
        $budget->start();
        $shared = $container->get('httplug.client.default.http_methods');
        $graby = $container->get('app.graby_http_client');
        $imgur = $container->get('imgur.client')->getHttpClient();

        try {
            for ($i = 0; $i < 3; ++$i) {
                $shared->get('https://8.8.8.8/article');
                $graby->sendRequest(new Request('GET', 'https://8.8.8.8/article'));
                $imgur->get('image/test');
            }
            $shared->get('https://8.8.8.8/article');
            $this->expectException(ExtractionLimitException::class);
            $imgur->get('image/test');
        } finally {
            $budget->stop();
        }
    }
}
