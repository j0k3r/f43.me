<?php

namespace App\Monolog;

use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;

final class RedactedExceptionEventProcessor
{
    public function __invoke(Event $event): Event
    {
        $data = $event->getExtra()['monolog.context']['redacted_exception'] ?? null;
        $exceptions = [];
        while (\is_array($data) && isset($data['class'], $data['message'], $data['file'], $data['line'])) {
            $frames = [];
            foreach (array_reverse($data['trace'] ?? []) as $frame) {
                $frames[] = new Frame(($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? ''), $frame['file'] ?? '[internal]', $frame['line'] ?? 0);
            }
            $frames[] = new Frame(null, $data['file'], $data['line']);
            // Restore grouping and locations from sanitized metadata, never the original Throwable/arguments.
            $exception = new ExceptionDataBag(new \RuntimeException($data['message']), new Stacktrace($frames));
            $exception->setType($data['class']);
            array_unshift($exceptions, $exception);
            $data = $data['previous'] ?? null;
        }
        if ($exceptions) {
            $event->setExceptions($exceptions);
        }

        return $event;
    }
}
