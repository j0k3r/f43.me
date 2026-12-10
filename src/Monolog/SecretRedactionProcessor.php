<?php

namespace App\Monolog;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

#[AsMonologProcessor]
final class SecretRedactionProcessor implements ProcessorInterface
{
    public function __construct(private readonly string $tumblrApiKey)
    {
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;
        if (($context['exception'] ?? null) instanceof \Throwable) {
            // Sentry's Monolog handler skips the reserved exception key when it isn't a Throwable.
            $context['redacted_exception'] = $context['exception'];
            unset($context['exception']);
        }

        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redact($context),
            extra: $this->redact($record->extra),
        );
    }

    private function redact(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 8) {
            return '[truncated]';
        }
        if (\is_string($value)) {
            return $this->redactString($value);
        }
        if ($value instanceof \Throwable) {
            // Keep diagnostic locations, never exception arguments or the original object passed to Sentry.
            $value = [
                'class' => $value::class,
                'message' => $value->getMessage(),
                'file' => $value->getFile(),
                'line' => $value->getLine(),
                'trace' => array_map(static fn (array $frame): array => array_intersect_key($frame, array_flip(['file', 'line', 'class', 'function', 'type'])), $value->getTrace()),
                'previous' => $value->getPrevious(),
            ];
        } elseif ($value instanceof RequestInterface) {
            $value = ['method' => $value->getMethod(), 'uri' => (string) $value->getUri(), 'headers' => $value->getHeaders()];
        } elseif ($value instanceof ResponseInterface) {
            $value = ['status' => $value->getStatusCode(), 'headers' => $value->getHeaders()];
        } elseif ($value instanceof \Stringable) {
            return $this->redactString((string) $value);
        } elseif (\is_object($value)) {
            return '[' . $value::class . ']';
        }

        if (\is_array($value)) {
            foreach ($value as $key => $entry) {
                $value[$key] = \is_string($key) && $this->isSensitiveKey($key) ? '[redacted]' : $this->redact($entry, $depth + 1);
            }
        }

        return $value;
    }

    private function redactString(string $value): string
    {
        if ('' !== $this->tumblrApiKey) {
            $value = str_replace(array_unique([$this->tumblrApiKey, rawurlencode($this->tumblrApiKey), urlencode($this->tumblrApiKey)]), '[redacted]', $value);
        }

        return preg_replace_callback(
            '~([?&](?:amp;)?)([^=&#\s]+)=([^&#\s"\'<>]*)~',
            fn (array $match): string => $match[1] . $match[2] . '=' . ($this->isSensitiveKey(rawurldecode($match[2])) ? '[redacted]' : $match[3]),
            $value,
        ) ?? '[redacted]';
    }

    private function isSensitiveKey(string $key): bool
    {
        return 1 === preg_match('/^(?:api[-_]?key|key|access[-_]?token|refresh[-_]?token|token|client[-_]?secret|_?password|_?auth_code|_?csrf_token|secret|authorization|cookie|set-cookie|admin_totp_secret)$/i', $key);
    }
}
