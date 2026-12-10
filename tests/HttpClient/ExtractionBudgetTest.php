<?php

namespace App\Tests\HttpClient;

use App\HttpClient\ExtractionBudget;
use App\HttpClient\ExtractionLimitException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class ExtractionBudgetTest extends TestCase
{
    public function testTheEleventhWireRequestIsNotSent(): void
    {
        $budget = new ExtractionBudget();
        $sent = 0;
        $handler = $budget(static function () use (&$sent) {
            ++$sent;

            return Create::promiseFor(new Response());
        });
        $budget->start();
        try {
            for ($i = 0; $i < 11; ++$i) {
                $handler(new Request('GET', 'https://example.test/'), [])->wait();
            }
            $this->fail('The request budget must be enforced.');
        } catch (ExtractionLimitException) {
            $this->assertSame(10, $sent);
        } finally {
            $budget->stop();
        }
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
        $this->assertSame(11, $sent);
    }

    public function testNetworkDeadlineUsesTheRemainingBudget(): void
    {
        $clock = new MockClock();
        $budget = new ExtractionBudget($clock);
        $handler = $budget(function ($request, array $options) {
            $this->assertSame(2.0, $options['timeout']);
            $this->assertSame(2.0, $options['connect_timeout']);

            return Create::promiseFor(new Response());
        });
        $budget->start();
        $clock->sleep(18);
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
        $clock->sleep(2);
        $this->expectException(ExtractionLimitException::class);
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
    }

    public function testDecodedBodyIsCappedDuringWriting(): void
    {
        $budget = new ExtractionBudget();
        $handler = $budget(static function ($request, array $options) {
            $options['sink']->write(str_repeat('x', 5 * 1024 * 1024));
            $options['sink']->write('x');

            return Create::promiseFor(new Response());
        });
        $budget->start();
        $this->expectException(ExtractionLimitException::class);
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
    }

    public function testTotalBytesAcrossResponsesAreCapped(): void
    {
        $budget = new ExtractionBudget();
        $handler = $budget(static function ($request, array $options) {
            $options['sink']->write(str_repeat('x', 4 * 1024 * 1024));

            return Create::promiseFor(new Response());
        });
        $budget->start();
        for ($i = 0; $i < 2; ++$i) {
            $handler(new Request('GET', 'https://example.test/'), [])->wait();
        }
        $this->expectException(ExtractionLimitException::class);
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
    }

    public function testCompressionCannotBypassTheStreamingLimit(): void
    {
        $budget = new ExtractionBudget();
        $handler = $budget(function ($request, array $options) {
            $this->assertSame('identity', $request->getHeaderLine('Accept-Encoding'));
            $this->assertFalse($options['decode_content']);
            ($options['on_headers'])(new Response(200, ['Content-Encoding' => 'gzip']));

            return Create::promiseFor(new Response());
        });
        $budget->start();
        $this->expectException(ExtractionLimitException::class);
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
    }

    public function testOversizedContentLengthIsRejectedBeforeReading(): void
    {
        $budget = new ExtractionBudget();
        $handler = $budget(static function ($request, array $options) {
            ($options['on_headers'])(new Response(200, ['Content-Length' => (string) (6 * 1024 * 1024)]));

            return Create::promiseFor(new Response());
        });
        $budget->start();
        $this->expectException(ExtractionLimitException::class);
        $handler(new Request('GET', 'https://example.test/'), [])->wait();
    }
}
