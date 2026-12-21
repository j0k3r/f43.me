<?php

namespace App\Tests\Monolog;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class SecretRedactionWiringTest extends KernelTestCase
{
    public function testApplicationAndGrabyLoggersRedactBeforeTheirHandlers(): void
    {
        self::bootKernel();
        foreach (['logger', 'monolog.logger.graby'] as $id) {
            $handler = new TestHandler();
            $logger = static::getContainer()->get($id);
            $this->assertInstanceOf(Logger::class, $logger);
            $logger->pushHandler($handler);
            $logger->error('https://example.test/?api_key=never-log-this');
            $this->assertStringNotContainsString('never-log-this', $handler->getRecords()[0]->message);
        }
    }
}
