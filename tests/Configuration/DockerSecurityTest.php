<?php

namespace App\Tests\Configuration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class DockerSecurityTest extends TestCase
{
    public function testDatabaseIsPrivateAndRequiresExplicitPasswords(): void
    {
        $services = Yaml::parseFile(\dirname(__DIR__, 2) . '/docker-compose.yml')['services'];
        $database = $services['database'];

        $this->assertArrayNotHasKey('ports', $database);
        $this->assertSame('f43me', $database['environment']['MARIADB_USER']);
        $this->assertStringContainsString('${DATABASE_PASSWORD:?', $database['environment']['MARIADB_PASSWORD']);
        $this->assertStringContainsString('${DATABASE_ROOT_PASSWORD:?', $database['environment']['MARIADB_ROOT_PASSWORD']);
        $this->assertStringStartsWith('mysql://f43me:${DATABASE_PASSWORD:?', $services['nginx-php']['environment']['DATABASE_URL']);
        $this->assertSame(['CMD', 'healthcheck.sh', '--connect', '--innodb_initialized'], $database['healthcheck']['test']);
    }
}
