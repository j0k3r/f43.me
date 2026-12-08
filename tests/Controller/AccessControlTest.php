<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcher\PathRequestMatcher;
use Symfony\Component\Security\Http\AccessMap;
use Symfony\Component\Yaml\Yaml;

class AccessControlTest extends WebTestCase
{
    public static function dataProtectedPaths(): array
    {
        return [
            ['/dashboard'],
            ['/feeds'],
            ['/feed/example/edit'],
            ['/feed/example.xml/edit'],
            ['/feed/test.xml/edit'],
            ['/item/1/preview'],
            ['/logs'],
        ];
    }

    #[DataProvider('dataProtectedPaths')]
    public function testAnonymousCannotAccessAdministration(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        $this->assertResponseRedirects('/login');
    }

    public function testPreviewRejectsNonNumericIdentifiers(): void
    {
        $client = static::createClient();
        $client->request('GET', '/item/1.xml/preview');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testAccessRulesArePublicOnlyForExactPublicPaths(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/packages/security.yaml');
        $accessMap = new AccessMap();
        foreach ($config['security']['access_control'] as $rule) {
            $accessMap->add(new PathRequestMatcher($rule['path']), [$rule['roles']]);
        }

        foreach (['/', '/example.xml', '/login', '/login_check', '/feed/test'] as $path) {
            $this->assertSame(['PUBLIC_ACCESS'], $accessMap->getPatterns(Request::create($path))[0], $path);
        }
        foreach (['/item/1.xml/preview', '/feed/test/extra', '/login/extra', '/future-admin-route'] as $path) {
            $this->assertSame(['ROLE_ADMIN'], $accessMap->getPatterns(Request::create($path))[0], $path);
        }
    }
}
