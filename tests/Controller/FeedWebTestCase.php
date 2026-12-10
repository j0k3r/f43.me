<?php

namespace App\Tests\Controller;

use App\Security\AdminUserProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class FeedWebTestCase extends WebTestCase
{
    public function getAuthorizedClient(): KernelBrowser
    {
        $client = static::createClient();

        $client->loginUser(static::getContainer()->get(AdminUserProvider::class)->loadUserByIdentifier('admin'));

        return $client;
    }
}
