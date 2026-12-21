<?php

namespace App\Tests\Monolog;

use App\Monolog\RedactedExceptionEventProcessor;
use App\Monolog\SecretRedactionProcessor;
use GuzzleHttp\Psr7\Request;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Sentry\Event;

class SecretRedactionProcessorTest extends TestCase
{
    public function testSecretsAreRemovedBeforeHandlersReceiveTheRecord(): void
    {
        $secret = 'dummy-tumblr-key-never-use';
        $url = 'https://api.tumblr.com/post?api_key=' . $secret . '&limit=5';
        $handler = new TestHandler();
        $logger = new Logger('test', [$handler], [new SecretRedactionProcessor($secret)]);
        $exception = new \RuntimeException($url, previous: new \RuntimeException('api_key=' . $secret));

        $logger->error('Request failed: ' . $url, [
            'uri' => $url,
            'exception' => $exception,
            'request' => new Request('GET', $url, ['Authorization' => 'Bearer hidden-token']),
            'nested' => ['api_key' => 'another-secret', 'password' => 'hidden-password', '_auth_code' => 'dummy-otp', '_password' => 'dummy-password'],
        ]);
        $record = $handler->getRecords()[0];
        $serialized = json_encode($record->toArray(), \JSON_THROW_ON_ERROR);
        foreach ([$secret, 'hidden-token', 'hidden-password', 'another-secret', 'dummy-otp', 'dummy-password'] as $value) {
            $this->assertStringNotContainsString($value, $serialized);
        }
        $this->assertStringContainsString('limit=5', $serialized);
        $this->assertStringContainsString('RuntimeException', $serialized);
        $this->assertSame($url, $exception->getMessage());
        $this->assertIsArray($record->context['redacted_exception']);
    }

    public function testSentryRetainsStructuredExceptionsWithoutSecrets(): void
    {
        $processor = new SecretRedactionProcessor('dummy-secret-key');
        $record = new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, 'HTTP failed', [
            'exception' => new \InvalidArgumentException('https://example.test/?api_key=dummy-secret-key', previous: new \RuntimeException('Previous error')),
        ]);
        $clean = $processor($record);
        $event = Event::createEvent();
        $event->setExtra(['monolog.context' => $clean->context]);
        $event = (new RedactedExceptionEventProcessor())($event);
        $exceptions = $event->getExceptions();
        $this->assertCount(2, $exceptions);
        $this->assertSame(\InvalidArgumentException::class, $exceptions[1]->getType());
        $this->assertStringNotContainsString('dummy-secret-key', $exceptions[1]->getValue());
        $this->assertNotNull($exceptions[1]->getStacktrace());
        $this->assertSame([], $exceptions[1]->getStacktrace()->getFrame(0)->getVars());
    }

    public function testEncodedParameterNamesAndExtraFieldsAreRedacted(): void
    {
        $processor = new SecretRedactionProcessor('');
        $record = new LogRecord(new \DateTimeImmutable(), 'test', Level::Error, 'https://example.test/?api%5Fkey=hidden&limit=2', extra: ['client_secret' => 'hidden']);
        $clean = $processor($record);
        $this->assertSame('https://example.test/?api%5Fkey=[redacted]&limit=2', $clean->message);
        $this->assertSame('[redacted]', $clean->extra['client_secret']);
    }
}
