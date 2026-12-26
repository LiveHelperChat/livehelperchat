<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * `strict_url` option. Every page has to be reachable by one URL form only.
 */
class StrictUrlTest extends LegacyTestCase
{
    private const SITE_ACCESS = ['eng', 'lit', 'site_admin', 'fr'];

    public static function allowedUrls(): array
    {
        return array_map(static fn($params) => (array)$params, [
            '/',
            '/?theme=1',
            '/site_admin',
            '/site_admin/',
            '/site_admin/user/login',
            '/site_admin/user/login?r=/index.php/user/login',
            '/site_admin/user/login/(r)/Y2hhdC9saXN0%2FYQ%3D%3D',
            '/site_admin/chat/list/(nick)/John%20Doe//(page)/2',
            '/chat/start/(theme)/1/(department)/1/2',
            '/lit/chat/start',
            '/fr/chat/start',
            '/restapi/chats',
            '/webhooks/incoming/abc.def',
            ['/chat', '/chat'],
            ['/lhc/', '/lhc'],
            ['/lhc/site_admin/user/login', 'lhc'],
        ]);
    }

    public static function deniedUrls(): array
    {
        return array_map(static fn($params) => (array)$params, [
            '',
            '/index.php',
            '/index.php/site_admin/user/login',
            '/index.php?a=1',
            '/INDEX.PHP/site_admin/user/login',
            '/lhc_web/index.php/site_admin/system/configuration',
            '/webhooks/incoming/index.php/site_admin/user/login',
            '/webhooks/incoming/index%2Ephp/site_admin/user/login',
            '/webhooks/incoming/x%2Findex.php%2Fsite_admin%2Fuser%2Flogin',
            '//site_admin/user/login',
            '/site_admin//user/login',
            '/%2Fsite_admin/user/login',
            '/%2F%2Fhost/site_admin/user/login',
            '/%73ite_admin/user/login',
            '/site_admin/%75ser/login',
            '/site_admin/user/login%3Fa',
            '/site_admin/user/login%0A',
            '/./site_admin/user/login',
            '/xx/user/login',
            'http://example.com/site_admin/user/login',
            '/site_admin#/user/login',
            ['/site_admin/user/login', 'lhc'],
            ['/any/lhc/site_admin/user/login', 'lhc'],
            ['/lhcother/user/login', 'lhc'],
        ]);
    }

    #[DataProvider('allowedUrls')]
    public function test_canonical_url_is_allowed($url, $wwwDir = '')
    {
        $this->assertTrue(\erLhcoreClassSystem::isStrictURL($url, $wwwDir, self::SITE_ACCESS));
    }

    #[DataProvider('deniedUrls')]
    public function test_alternative_url_is_denied($url, $wwwDir = '')
    {
        $this->assertFalse(\erLhcoreClassSystem::isStrictURL($url, $wwwDir, self::SITE_ACCESS));
    }
}
