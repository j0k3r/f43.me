<?php

namespace App\HttpClient;

use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Clock\MonotonicClock;

final class ExtractionBudget
{
    private ?float $deadline = null;
    private int $requests = 0;
    private int $bytes = 0;
    private bool $exceeded = false;

    public function __construct(private readonly ClockInterface $clock = new MonotonicClock())
    {
    }

    public function __invoke(callable $handler): \Closure
    {
        return function (RequestInterface $request, array $options) use ($handler) {
            if (null === $this->deadline) {
                return $handler($request, $options);
            }

            ++$this->requests;
            // Avoid late decompression bypassing the write cap when Guzzle falls back to PHP streams.
            $request = $request->withHeader('Accept-Encoding', 'identity');
            $options['decode_content'] = false;
            $options['timeout'] = min(10, $this->check());
            $options['connect_timeout'] = min(5, $options['timeout']);
            $options['progress'] = function (): void { $this->check(); };
            $options['on_headers'] = function (ResponseInterface $response): void {
                $encoding = strtolower(trim($response->getHeaderLine('Content-Encoding')));
                if (!\in_array($encoding, ['', 'identity'], true) || (float) $response->getHeaderLine('Content-Length') > 5 * 1024 * 1024) {
                    $this->exceeded = true;
                    $this->check();
                }
            };
            $stream = Utils::streamFor();
            $responseBytes = 0;
            $options['sink'] = FnStream::decorate($stream, [
                'write' => function (string $chunk) use ($stream, &$responseBytes): int {
                    $responseBytes += \strlen($chunk);
                    $this->bytes += \strlen($chunk);
                    $this->exceeded = $responseBytes > 5 * 1024 * 1024 || $this->bytes > 10 * 1024 * 1024;
                    $this->check();

                    return $stream->write($chunk);
                },
            ]);

            return $handler($request, $options)->then(function (ResponseInterface $response): ResponseInterface {
                $this->check();

                return $response;
            });
        };
    }

    public function start(): void
    {
        $this->deadline = (float) $this->clock->now()->format('U.u') + 20;
        $this->requests = $this->bytes = 0;
        $this->exceeded = false;
    }

    public function stop(): void
    {
        $this->deadline = null;
    }

    public function check(): float
    {
        $remaining = ($this->deadline ?? \PHP_FLOAT_MAX) - (float) $this->clock->now()->format('U.u');
        if ($this->exceeded || $remaining <= 0 || $this->requests > 10) {
            throw new ExtractionLimitException('Extraction budget exceeded (20 seconds, 10 requests, 5 MiB per response, 10 MiB total).');
        }

        return $remaining;
    }
}
