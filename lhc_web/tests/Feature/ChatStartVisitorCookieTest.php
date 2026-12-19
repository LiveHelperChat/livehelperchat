<?php

namespace Tests\Feature;

use Tests\Unit\LegacyTestCase;

/**
 * End-to-end: real HTTP requests to chat/start through index.php on PHP's built-in web server.
 *
 * chat/start issued 20 char `lhc_vid` cookies. handleRequest replaces any vid of 20 chars or less,
 * but the cookie was not updated, so every chat of a returning visitor created a new online visitor.
 * The `lhc_vid` cookie and the page must carry the vid that is stored for the online visitor.
 */
class ChatStartVisitorCookieTest extends LegacyTestCase
{
    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    private static $server = null;

    private static $baseUrl = null;

    private $vids = [];

    private $maxOnlineUserId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $probe = @stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            return;
        }
        $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $root = realpath(__DIR__ . '/../..');

        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root, $root . '/tests/fixtures/e2e-router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $root,
            array_merge(getenv(), ['LHC_E2E_ROOT' => $root])
        );

        for ($i = 0; $i < 50 && is_resource(self::$server); $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                self::$baseUrl = 'http://127.0.0.1:' . $port;
                return;
            }
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        self::$server = null;
        self::$baseUrl = null;

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$baseUrl === null) {
            $this->markTestSkipped('Could not start PHP built-in web server');
        }

        if ((int)\erLhcoreClassModelChatConfig::fetch('track_online_visitors')->current_value !== 1) {
            $this->markTestSkipped('track_online_visitors is disabled in the test database');
        }

        $db = \ezcDbInstance::get();
        $this->maxOnlineUserId = (int)$db->query('SELECT MAX(`id`) FROM `lh_chat_online_user`')->fetchColumn();
    }

    protected function tearDown(): void
    {
        foreach (array_unique($this->vids) as $vid) {
            foreach (\erLhcoreClassModelChatOnlineUser::getList(['filter' => ['vid' => $vid]]) as $onlineUser) {
                $onlineUser->removeThis();
            }
        }

        // Records whose vid never reached the browser (the bug this test covers) are found by the test user agent
        foreach (\erLhcoreClassModelChatOnlineUser::getList(['limit' => false, 'filtergt' => ['id' => $this->maxOnlineUserId], 'filter' => ['user_agent' => self::USER_AGENT]]) as $onlineUser) {
            $onlineUser->removeThis();
        }

        parent::tearDown();
    }

    /**
     * @return array{status: int, cookie: ?string, page_vid: ?string}
     */
    private function requestChatStart($cookieVid = null)
    {
        $headers = ['User-Agent: ' . self::USER_AGENT];
        if ($cookieVid !== null) {
            $headers[] = 'Cookie: lhc_vid=' . rawurlencode($cookieVid);
        }

        $body = file_get_contents(self::$baseUrl . '/index.php/chat/start', false, stream_context_create(['http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
            'timeout' => 20,
        ]]));

        $responseHeaders = $http_response_header ?? [];

        $status = 0;
        if (isset($responseHeaders[0]) && preg_match('/^HTTP\/\S+\s+(\d+)/', $responseHeaders[0], $matches)) {
            $status = (int)$matches[1];
        }

        $cookie = null;
        foreach ($responseHeaders as $header) {
            if (preg_match('/^Set-Cookie:\s*lhc_vid=([^;]*)/i', $header, $matches)) {
                $cookie = rawurldecode($matches[1]);
            }
        }

        // The widget is bootstrapped with the vid from the page
        $pageVid = null;
        if (is_string($body) && preg_match('/"vid":"([^"]*)"/', $body, $matches)) {
            $pageVid = $matches[1];
        }

        $this->assertSame(200, $status, 'chat/start response: ' . substr((string)$body, 0, 500));

        if ($cookie !== null) {
            $this->vids[] = $cookie;
        }

        return ['status' => $status, 'cookie' => $cookie, 'page_vid' => $pageVid];
    }

    private function onlineUsersByVid($vid)
    {
        return array_values(\erLhcoreClassModelChatOnlineUser::getList(['filter' => ['vid' => $vid]]));
    }

    public function test_new_visitor_gets_secure_vid_matching_stored_record()
    {
        $response = $this->requestChatStart();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string)$response['cookie']);
        $this->assertSame($response['cookie'], $response['page_vid']);
        $this->assertCount(1, $this->onlineUsersByVid($response['cookie']), 'Online visitor is stored with the cookie vid');
    }

    /**
     * Reporter scenario: browser keeps sending a legacy 20 char `lhc_vid`.
     */
    public function test_legacy_cookie_is_rotated_and_visitor_kept_across_visits()
    {
        $legacyVid = substr(sha1(random_bytes(16)), 0, 20);
        $this->vids[] = $legacyVid;

        $legacyRecord = new \erLhcoreClassModelChatOnlineUser();
        $legacyRecord->vid = $legacyVid;
        $legacyRecord->ip = '127.0.0.1';
        $legacyRecord->first_visit = time();
        $legacyRecord->last_visit = time();
        $legacyRecord->last_check_time = time();
        $legacyRecord->total_visits = 1;
        $legacyRecord->saveThis();

        $first = $this->requestChatStart($legacyVid);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string)$first['cookie'], 'Legacy cookie is replaced');
        $this->assertSame($first['cookie'], $first['page_vid']);

        $rotated = $this->onlineUsersByVid($first['cookie']);
        $this->assertCount(1, $rotated);
        $this->assertSame((int)$legacyRecord->id, (int)$rotated[0]->id, 'Existing online visitor is reused, not duplicated');
        $this->assertCount(0, $this->onlineUsersByVid($legacyVid));

        // Returning visitor with the rotated cookie keeps the same identity
        $second = $this->requestChatStart($first['cookie']);

        $this->assertSame($first['cookie'], $second['cookie']);
        $this->assertSame($first['cookie'], $second['page_vid']);

        $again = $this->onlineUsersByVid($first['cookie']);
        $this->assertCount(1, $again);
        $this->assertSame((int)$legacyRecord->id, (int)$again[0]->id);
    }

    public function test_legacy_cookie_without_record_is_rotated()
    {
        $legacyVid = substr(sha1(random_bytes(16)), 0, 20);
        $this->vids[] = $legacyVid;

        $first = $this->requestChatStart($legacyVid);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string)$first['cookie']);
        $this->assertCount(1, $this->onlineUsersByVid($first['cookie']));
        $this->assertCount(0, $this->onlineUsersByVid($legacyVid), 'No record is left with the legacy vid');

        $second = $this->requestChatStart($first['cookie']);
        $this->assertSame($first['cookie'], $second['cookie']);
        $this->assertCount(1, $this->onlineUsersByVid($first['cookie']));
    }

    public function test_invalid_cookie_is_replaced()
    {
        $response = $this->requestChatStart('"><svg onload=alert(1)>' . str_repeat('a', 30));

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string)$response['cookie']);
        $this->assertSame($response['cookie'], $response['page_vid']);
    }
}
