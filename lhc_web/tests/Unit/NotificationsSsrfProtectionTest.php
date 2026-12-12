<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

class NotificationsSsrfProtectionTest extends LegacyTestCase
{
    private const VALID_CSRF = 'phpunit_notif_csrf_token_0123456789abcdef';

    /** @var array<\erLhcoreClassModelChat> */
    private array $createdChats = [];

    /** @var array<\erLhcoreClassModelNotificationSubscriber> */
    private array $createdSubscribers = [];

    /** @var array<\LiveHelperChat\Models\Notifications\OperatorSubscriber> */
    private array $createdOpSubscribers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$legacyBasePath) {
            chdir(self::$legacyBasePath);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->createdSubscribers as $subscriber) {
            if (!empty($subscriber->id)) {
                try {
                    $subscriber->removeThis();
                } catch (\Throwable $e) {
                }
            }
        }
        $this->createdSubscribers = [];

        foreach ($this->createdOpSubscribers as $subscriber) {
            if (!empty($subscriber->id)) {
                try {
                    $subscriber->removeThis();
                } catch (\Throwable $e) {
                }
            }
        }
        $this->createdOpSubscribers = [];

        foreach ($this->createdChats as $chat) {
            if (!empty($chat->id)) {
                try {
                    $chat->removeThis();
                } catch (\Throwable $e) {
                }
            }
        }
        $this->createdChats = [];

        parent::tearDown();
    }

    public static function validPushEndpointsProvider(): array
    {
        return [
            'fcm legacy send' => ['https://fcm.googleapis.com/fcm/send/dG9rZW4:APA91bF-example_123'],
            'fcm wp endpoint' => ['https://fcm.googleapis.com/wp/dG9rZW4_abc-123'],
            'gcm legacy' => ['https://android.googleapis.com/gcm/send/abc123'],
            'mozilla autopush' => ['https://updates.push.services.mozilla.com/wpush/v2/gAAAAABtestToken'],
            'mozilla subdomain' => ['https://push.push.services.mozilla.com/wpush/v2/test'],
            'apple web push' => ['https://web.push.apple.com/QFHexampleToken123'],
            'apple regional push' => ['https://sg2p.push.apple.com/QFHexampleToken123'],
            'windows wns' => ['https://wns2-bl2p.notify.windows.com/w/?token=BQYexample'],
            'explicit port 443' => ['https://fcm.googleapis.com:443/fcm/send/abc123'],
            'uppercase scheme and host' => ['HTTPS://FCM.GOOGLEAPIS.COM/fcm/send/abc123'],
        ];
    }

    #[DataProvider('validPushEndpointsProvider')]
    public function test_valid_push_endpoints_are_accepted(string $endpoint): void
    {
        $resolver = static fn(string $host): array => ['142.250.190.46'];

        $validated = \erLhcoreClassNotifications::validateEndpointUrl($endpoint, true, [], $resolver);

        $this->assertSame($endpoint, $validated['endpoint']);
        $this->assertSame(443, $validated['port']);
        $this->assertSame(['142.250.190.46'], $validated['ips']);
    }

    public static function blockedPushEndpointsProvider(): array
    {
        return [
            'empty' => [''],
            'http scheme on allowed host' => ['http://fcm.googleapis.com/fcm/send/abc'],
            'http loopback' => ['http://127.0.0.1:8080/internal'],
            'https loopback ipv4' => ['https://127.0.0.1/internal'],
            'https loopback ipv6' => ['https://[::1]/internal'],
            'https localhost' => ['https://localhost/internal'],
            'cloud metadata ipv4' => ['http://169.254.169.254/latest/meta-data/'],
            'cloud metadata https' => ['https://169.254.169.254/latest/meta-data/'],
            'private 10.x' => ['https://10.0.0.1/admin'],
            'private 172.16.x' => ['https://172.16.0.1/admin'],
            'private 192.168.x' => ['https://192.168.1.1/admin'],
            'cgnat ip' => ['https://100.64.0.1/internal'],
            'decimal loopback ip' => ['https://2130706433/'],
            'hex loopback ip' => ['https://0x7f000001/'],
            'file scheme' => ['file:///etc/passwd'],
            'gopher scheme' => ['gopher://127.0.0.1:6379/_INFO'],
            'ftp scheme' => ['ftp://fcm.googleapis.com/push'],
            'arbitrary external callback' => ['https://attacker.example.com/callback'],
            'arbitrary webhook service' => ['https://webhook.site/00000000-0000-0000-0000-000000000000'],
            'suffix spoofing' => ['https://fcm.googleapis.com.attacker.com/fcm/send/abc'],
            'prefix spoofing exact host' => ['https://evilfcm.googleapis.com/fcm/send/abc'],
            'subdomain on exact host' => ['https://sub.fcm.googleapis.com/fcm/send/abc'],
            'wildcard missing dot boundary' => ['https://evilnotify.windows.com/w/?token=1'],
            'wildcard bare parent domain' => ['https://notify.windows.com/w/?token=1'],
            'trailing dot host' => ['https://fcm.googleapis.com./fcm/send/abc'],
            'userinfo host confusion' => ['https://fcm.googleapis.com@127.0.0.1/push'],
            'userinfo credentials' => ['https://user:pass@fcm.googleapis.com/fcm/send/abc'],
            'backslash parser trick' => ['https://127.0.0.1\\@fcm.googleapis.com/push'],
            'non standard port 8443' => ['https://fcm.googleapis.com:8443/fcm/send/abc'],
            'non standard port 80' => ['https://fcm.googleapis.com:80/fcm/send/abc'],
            'crlf injection' => ["https://fcm.googleapis.com/fcm/send/abc\r\nX-Injected: 1"],
            'whitespace in url' => ['https://fcm.googleapis.com/fcm/send/abc def'],
        ];
    }

    #[DataProvider('blockedPushEndpointsProvider')]
    public function test_blocked_push_endpoints_are_rejected(string $endpoint): void
    {
        $this->expectException(\Exception::class);

        \erLhcoreClassNotifications::validateEndpointUrl($endpoint, false);
    }

    public static function blockedIpsProvider(): array
    {
        return [
            'ipv4 unspecified' => ['0.0.0.0'],
            'ipv4 private 10/8' => ['10.1.2.3'],
            'ipv4 cgnat lower' => ['100.64.0.1'],
            'ipv4 cgnat upper' => ['100.127.255.254'],
            'ipv4 loopback' => ['127.0.0.1'],
            'ipv4 link local metadata' => ['169.254.169.254'],
            'ipv4 private 172.16/12' => ['172.16.0.1'],
            'ipv4 private 172.31/12' => ['172.31.255.254'],
            'ipv4 ietf protocol' => ['192.0.0.1'],
            'ipv4 test-net-1' => ['192.0.2.1'],
            'ipv4 private 192.168/16' => ['192.168.0.1'],
            'ipv4 benchmark' => ['198.18.0.1'],
            'ipv4 test-net-2' => ['198.51.100.1'],
            'ipv4 test-net-3' => ['203.0.113.1'],
            'ipv4 multicast' => ['224.0.0.1'],
            'ipv4 reserved' => ['240.0.0.1'],
            'ipv4 broadcast' => ['255.255.255.255'],
            'ipv6 unspecified' => ['::'],
            'ipv6 loopback' => ['::1'],
            'ipv6 ula fc00' => ['fc00::1'],
            'ipv6 ula fd00' => ['fd12:3456:789a::1'],
            'ipv6 link local' => ['fe80::1'],
            'ipv6 multicast' => ['ff02::1'],
            'ipv6 mapped loopback' => ['::ffff:127.0.0.1'],
            'ipv6 mapped private' => ['::ffff:10.0.0.1'],
            'ipv6 mapped metadata' => ['::ffff:169.254.169.254'],
            'ipv6 mapped cgnat' => ['::ffff:100.64.0.1'],
            'ipv6 nat64 loopback' => ['64:ff9b::127.0.0.1'],
            'ipv6 nat64 metadata' => ['64:ff9b::169.254.169.254'],
        ];
    }

    #[DataProvider('blockedIpsProvider')]
    public function test_private_and_reserved_ips_are_blocked(string $ip): void
    {
        $this->assertFalse(\erLhcoreClassNotifications::isPublicIp($ip), "Expected IP {$ip} to be blocked");
    }

    public function test_public_ips_are_allowed(): void
    {
        $this->assertTrue(\erLhcoreClassNotifications::isPublicIp('142.250.190.46'));
        $this->assertTrue(\erLhcoreClassNotifications::isPublicIp('8.8.8.8'));
        $this->assertTrue(\erLhcoreClassNotifications::isPublicIp('1.1.1.1'));
        $this->assertTrue(\erLhcoreClassNotifications::isPublicIp('2607:f8b0:4005:80b::200a'));
    }

    public function test_dns_resolution_rejects_unresolvable_or_any_private_ip_record(): void
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123';

        // Unresolvable host
        try {
            \erLhcoreClassNotifications::validateEndpointUrl($endpoint, true, [], static fn(): array => []);
            $this->fail('Expected unresolvable host to throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('could not be resolved', $e->getMessage());
        }

        // Resolves to loopback IPv4
        try {
            \erLhcoreClassNotifications::validateEndpointUrl($endpoint, true, [], static fn(): array => ['127.0.0.1']);
            $this->fail('Expected loopback IP resolution to throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('blocked IP', $e->getMessage());
        }

        // Resolves to metadata IP
        try {
            \erLhcoreClassNotifications::validateEndpointUrl($endpoint, true, [], static fn(): array => ['169.254.169.254']);
            $this->fail('Expected metadata IP resolution to throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('blocked IP', $e->getMessage());
        }

        // Multi-record DNS (public IPv4 + loopback IPv6) must be blocked completely
        try {
            \erLhcoreClassNotifications::validateEndpointUrl($endpoint, true, [], static fn(): array => ['142.250.190.46', '::1']);
            $this->fail('Expected mixed public+private DNS records to throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('blocked IP', $e->getMessage());
        }

        // Mixed public IPv4 + CGNAT IPv4 must be blocked
        try {
            \erLhcoreClassNotifications::validateEndpointUrl($endpoint, true, [], static fn(): array => ['142.250.190.46', '100.64.0.1']);
            $this->fail('Expected mixed public+CGNAT DNS records to throw');
        } catch (\Exception $e) {
            $this->assertStringContainsString('blocked IP', $e->getMessage());
        }
    }

    public function test_webpush_client_options_disable_redirects_restrict_https_and_pin_dns(): void
    {
        $validated = \erLhcoreClassNotifications::validateEndpointUrl(
            'https://fcm.googleapis.com/fcm/send/abc123',
            true,
            [],
            static fn(): array => ['142.250.190.46', '2607:f8b0:4005:80b::200a']
        );

        $options = \erLhcoreClassNotifications::buildWebPushClientOptions($validated);

        $this->assertFalse($options['allow_redirects']);
        $this->assertTrue($options['verify']);
        $this->assertFalse($options['curl'][CURLOPT_FOLLOWLOCATION]);
        $this->assertSame(0, $options['curl'][CURLOPT_MAXREDIRS]);
        $this->assertSame(CURLPROTO_HTTPS, $options['curl'][CURLOPT_PROTOCOLS]);
        $this->assertSame(0, $options['curl'][CURLOPT_REDIR_PROTOCOLS]);
        $this->assertSame(
            ['fcm.googleapis.com:443:142.250.190.46,[2607:f8b0:4005:80b::200a]'],
            $options['curl'][CURLOPT_RESOLVE]
        );
    }

    public function test_subscription_payload_validation_rejects_malformed_inputs(): void
    {
        $badPayloads = [
            '',
            'not-json',
            '{}',
            json_encode(['endpoint' => 12345]),
            json_encode(['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => 'invalid']),
            json_encode(['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'contentEncoding' => 'invalid-enc']),
            str_repeat('a', 5000),
        ];

        foreach ($badPayloads as $payload) {
            try {
                \erLhcoreClassNotifications::validateSubscriptionPayload($payload, false);
                $this->fail('Expected malformed payload to be rejected');
            } catch (\Exception $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }

        $validPayload = json_encode([
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123',
            'keys' => [
                'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
                'auth' => 'tBHItJI5svbpez7KI4CCXg',
            ],
        ]);

        $validated = \erLhcoreClassNotifications::validateSubscriptionPayload($validPayload, false);
        $this->assertSame('https://fcm.googleapis.com/fcm/send/abc123', $validated['endpoint']['endpoint']);
    }

    public function test_visitor_subscribe_controller_rejects_ssrf_endpoints_and_stores_valid_fcm_endpoint(): void
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->nick = 'SSRF Visitor';
        $chat->hash = bin2hex(random_bytes(16));
        $chat->dep_id = 1;
        $chat->status = \erLhcoreClassModelChat::STATUS_PENDING_CHAT;
        $chat->saveThis();
        $this->createdChats[] = $chat;

        $chatHashParam = $chat->id . '_' . $chat->hash;

        // 1. Malicious internal callback URL must be rejected with 400 and never persisted
        $evilPayload = json_encode([
            'endpoint' => 'http://127.0.0.1:8080/internal-admin',
            'keys' => ['p256dh' => 'testkey', 'auth' => 'testauth'],
        ]);

        $evilRes = $this->runLegacyModule('lhnotifications/subscribe.php', [
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => [
                    'hash' => $chatHashParam,
                    'vid' => '',
                    'hash_resume' => '',
                    'theme' => '',
                    'action' => '',
                ],
            ],
            'post' => ['data' => $evilPayload],
        ]);

        $this->assertSame(400, $evilRes['status'], 'Malicious internal endpoint should return HTTP 400: ' . $evilRes['body']);
        $evilJson = json_decode($evilRes['body'], true);
        $this->assertTrue($evilJson['error'] ?? false);

        $savedEvil = \erLhcoreClassModelNotificationSubscriber::findOne([
            'filter' => ['subscriber_hash' => md5($evilPayload)],
        ]);
        $this->assertFalse($savedEvil, 'Malicious internal endpoint must NOT be saved in lh_notification_subscriber');

        // 2. Arbitrary external attacker callback URL must also be rejected with 400
        $attackerPayload = json_encode([
            'endpoint' => 'https://attacker.example.com/ssrf-callback',
            'keys' => ['p256dh' => 'testkey', 'auth' => 'testauth'],
        ]);

        $attackerRes = $this->runLegacyModule('lhnotifications/subscribe.php', [
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => [
                    'hash' => $chatHashParam,
                    'vid' => '',
                    'hash_resume' => '',
                    'theme' => '',
                    'action' => '',
                ],
            ],
            'post' => ['data' => $attackerPayload],
        ]);

        $this->assertSame(400, $attackerRes['status'], 'Unauthorized external endpoint should return HTTP 400: ' . $attackerRes['body']);
        $savedAttacker = \erLhcoreClassModelNotificationSubscriber::findOne([
            'filter' => ['subscriber_hash' => md5($attackerPayload)],
        ]);
        $this->assertFalse($savedAttacker, 'Unauthorized external endpoint must NOT be saved in lh_notification_subscriber');

        // 3. Valid FCM subscription should be stored normally
        $validPayload = json_encode([
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/phpunit_' . bin2hex(random_bytes(8)),
            'keys' => [
                'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
                'auth' => 'tBHItJI5svbpez7KI4CCXg',
            ],
        ]);

        $validRes = $this->runLegacyModule('lhnotifications/subscribe.php', [
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => [
                    'hash' => $chatHashParam,
                    'vid' => '',
                    'hash_resume' => '',
                    'theme' => '',
                    'action' => '',
                ],
            ],
            'post' => ['data' => $validPayload],
        ]);

        $this->assertSame(200, $validRes['status'], 'Valid FCM endpoint should succeed: ' . $validRes['body']);
        $savedValid = \erLhcoreClassModelNotificationSubscriber::findOne([
            'filter' => ['subscriber_hash' => md5($validPayload)],
        ]);
        $this->assertInstanceOf(\erLhcoreClassModelNotificationSubscriber::class, $savedValid);
        $this->createdSubscribers[] = $savedValid;
        $this->assertSame($validPayload, $savedValid->params);
    }

    public function test_operator_subscribe_controller_rejects_ssrf_endpoints(): void
    {
        $evilPayload = json_encode([
            'endpoint' => 'http://169.254.169.254/latest/meta-data/iam/security-credentials/',
            'keys' => ['p256dh' => 'testkey', 'auth' => 'testauth'],
        ]);

        $res = $this->runLegacyModule('lhnotifications/subscribeop.php', [
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => ['action' => ''],
            ],
            'server' => ['HTTP_X_CSRFTOKEN' => self::VALID_CSRF],
            'raw_body' => $evilPayload,
        ]);

        $this->assertSame(400, $res['status'], 'Operator subscribe must reject metadata SSRF endpoint: ' . $res['body']);
        $decoded = json_decode($res['body'], true);
        $this->assertTrue($decoded['error'] ?? false);

        $saved = \LiveHelperChat\Models\Notifications\OperatorSubscriber::findOne([
            'filter' => ['subscriber_hash' => md5($evilPayload)],
        ]);
        $this->assertFalse($saved, 'Malicious operator endpoint must NOT be saved');

        // Valid Mozilla Autopush subscription should be stored normally
        $validPayload = json_encode([
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/phpunit_' . bin2hex(random_bytes(8)),
            'keys' => [
                'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
                'auth' => 'tBHItJI5svbpez7KI4CCXg',
            ],
        ]);

        $validRes = $this->runLegacyModule('lhnotifications/subscribeop.php', [
            'params' => [
                'user_parameters' => [],
                'user_parameters_unordered' => ['action' => ''],
            ],
            'server' => ['HTTP_X_CSRFTOKEN' => self::VALID_CSRF],
            'raw_body' => $validPayload,
        ]);

        $this->assertSame(200, $validRes['status'], 'Valid operator endpoint should succeed: ' . $validRes['body']);
        $savedValid = \LiveHelperChat\Models\Notifications\OperatorSubscriber::findOne([
            'filter' => ['subscriber_hash' => md5($validPayload)],
        ]);
        $this->assertInstanceOf(\LiveHelperChat\Models\Notifications\OperatorSubscriber::class, $savedValid);
        $this->createdOpSubscribers[] = $savedValid;
        $this->assertSame($validPayload, $savedValid->params);
    }

    public function test_send_time_validation_blocks_persisted_ssrf_record_without_outbound_connection(): void
    {
        // Bind a local listener to verify ZERO outbound TCP connections occur
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($server, "Failed to bind local test socket: {$errstr}");

        try {
            $address = stream_socket_get_name($server, false);
            $this->assertIsString($address);
            $maliciousEndpoint = 'http://' . $address . '/ssrf-callback';

            $chat = new \erLhcoreClassModelChat();
            $chat->nick = 'Legacy Poisoned Visitor';
            $chat->hash = bin2hex(random_bytes(16));
            $chat->dep_id = 1;
            $chat->status = \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT;
            $chat->last_op_msg_time = time() - 180;
            $chat->has_unread_op_messages = 1;
            $chat->unread_op_messages_informed = 0;
            $chat->saveThis();
            $this->createdChats[] = $chat;

            // Simulate a pre-existing poisoned record already stored in DB
            $subscriber = new \erLhcoreClassModelNotificationSubscriber();
            $subscriber->chat_id = $chat->id;
            $subscriber->dep_id = $chat->dep_id;
            $subscriber->ctime = time();
            $subscriber->utime = time();
            $subscriber->params = json_encode([
                'endpoint' => $maliciousEndpoint,
                'keys' => [
                    'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
                    'auth' => 'tBHItJI5svbpez7KI4CCXg',
                ],
            ]);
            $subscriber->subscriber_hash = md5($subscriber->params);
            $subscriber->saveThis();
            $this->createdSubscribers[] = $subscriber;

            // Direct sendNotification must throw before making any HTTP request
            try {
                \erLhcoreClassNotifications::sendNotification($chat, $subscriber);
                $this->fail('Expected sendNotification to block persisted SSRF endpoint');
            } catch (\Exception $e) {
                $this->assertStringContainsString('HTTPS', $e->getMessage());
            }

            // Direct operator send methods must also block persisted SSRF records
            $opSubscriber = new \LiveHelperChat\Models\Notifications\OperatorSubscriber();
            $opSubscriber->user_id = 1;
            $opSubscriber->params = $subscriber->params;

            try {
                \erLhcoreClassNotifications::sendNotificationOpChat($chat, $opSubscriber);
                $this->fail('Expected sendNotificationOpChat to block persisted SSRF endpoint');
            } catch (\Exception $e) {
                $this->assertStringContainsString('HTTPS', $e->getMessage());
            }

            try {
                \erLhcoreClassNotifications::sendNotificationOpMessage('Test', $opSubscriber);
                $this->fail('Expected sendNotificationOpMessage to block persisted SSRF endpoint');
            } catch (\Exception $e) {
                $this->assertStringContainsString('HTTPS', $e->getMessage());
            }

            // Cron worker informAboutUnreadMessages must gracefully catch, record last_error, and not connect
            $stats = \erLhcoreClassNotifications::informAboutUnreadMessages();
            $this->assertNotContains($chat->id, $stats);

            $reloadedSubscriber = \erLhcoreClassModelNotificationSubscriber::fetch($subscriber->id);
            $this->assertNotEmpty($reloadedSubscriber->last_error);

            // Confirm zero connections hit our local callback socket
            $conn = @stream_socket_accept($server, 0);
            $this->assertFalse($conn, 'Application server MUST NOT initiate outbound connection to blocked endpoint');
        } finally {
            fclose($server);
        }
    }

    /**
     * Run a legacy module file in an isolated PHP subprocess to avoid exit() killing PHPUnit.
     */
    private function runLegacyModule(string $moduleRelativePath, array $options = []): array
    {
        $basePath = self::$legacyBasePath ?: realpath(__DIR__ . '/../..');
        $rawBody = $options['raw_body'] ?? '';

        $config = [
            'base_path' => $basePath,
            'module' => $moduleRelativePath,
            'params' => $options['params'] ?? ['user_parameters' => [], 'user_parameters_unordered' => []],
            'post' => $options['post'] ?? [],
            'server' => $options['server'] ?? [],
            'valid_csrf' => self::VALID_CSRF,
            'raw_body' => $rawBody,
        ];

        $script = <<<'PHP'
$cfg = json_decode(getenv('LHC_TEST_CFG'), true);
chdir($cfg['base_path']);

// Register php://input stream override when raw_body is supplied
if ($cfg['raw_body'] !== '') {
    stream_wrapper_unregister('php');
    class MockPhpInputStream {
        public $context;
        private $pos = 0;
        public static $body = '';
        public function stream_open($path, $mode, $options, &$opened_path) {
            $this->pos = 0;
            return true;
        }
        public function stream_read($count) {
            $chunk = substr(self::$body, $this->pos, $count);
            $this->pos += strlen($chunk);
            return $chunk;
        }
        public function stream_eof() {
            return $this->pos >= strlen(self::$body);
        }
        public function stream_stat() {
            return [];
        }
    }
    MockPhpInputStream::$body = $cfg['raw_body'];
    stream_wrapper_register('php', MockPhpInputStream::class);
}

define('LHC_AUTOLOADED', true);
require_once $cfg['base_path'] . '/lib/vendor/autoload.php';
require_once $cfg['base_path'] . '/ezcomponents/Base/src/base.php';
\ezcBase::addClassRepository($cfg['base_path'], './lib/autoloads');
spl_autoload_register(['ezcBase', 'autoload'], true, false);
spl_autoload_register(['erLhcoreClassSystem', 'autoload'], true, false);
\erLhcoreClassSystem::init();

$appCfg = \erConfigClassLhConfig::getInstance();
if (($envHost = getenv('LHC_DB_HOST')) !== false && $envHost !== '') { $appCfg->setSetting('db', 'host', $envHost); }
if (($envUser = getenv('LHC_DB_USERNAME')) !== false) { $appCfg->setSetting('db', 'user', $envUser); }
if (($envPass = getenv('LHC_DB_PASSWORD')) !== false) { $appCfg->setSetting('db', 'password', $envPass); }
if (($envDb = getenv('LHC_DB_DATABASE')) !== false && $envDb !== '') { $appCfg->setSetting('db', 'database', $envDb); }
if (($envPort = getenv('LHC_DB_PORT')) !== false && $envPort !== '') { $appCfg->setSetting('db', 'port', (int)$envPort); }
\ezcBaseInit::setCallback('ezcInitDatabaseInstance', 'erLhcoreClassLazyDatabaseConfiguration');

$sys = \erLhcoreClassSystem::instance();
$sys->SiteDir = $cfg['base_path'] . '/';
$sys->Language = 'en_EN';

$_POST = $cfg['post'];
$_SERVER = array_merge($_SERVER, $cfg['server']);
$Params = $cfg['params'];

$currentUser = new class($cfg['valid_csrf']) {
    private string $token;
    public function __construct(string $token) { $this->token = $token; }
    public function validateCSFRToken($t): bool { return hash_equals($this->token, (string)$t); }
    public function getUserID(): int { return 1; }
};

http_response_code(200);
ob_start();
register_shutdown_function(function () {
    $body = ob_get_clean();
    $code = http_response_code();
    fwrite(STDERR, 'RESULT_JSON:' . json_encode(['status' => $code, 'body' => $body]));
});

include $cfg['base_path'] . '/modules/' . $cfg['module'];
PHP;

        $env = $_ENV;
        foreach (['LHC_DB_HOST', 'LHC_DB_USERNAME', 'LHC_DB_PASSWORD', 'LHC_DB_DATABASE', 'LHC_DB_PORT', 'PATH'] as $k) {
            if (($v = getenv($k)) !== false) {
                $env[$k] = $v;
            }
        }
        $env['LHC_TEST_CFG'] = json_encode($config);

        $proc = proc_open(
            [PHP_BINARY, '-r', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $basePath,
            $env
        );
        $this->assertIsResource($proc);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        $marker = 'RESULT_JSON:';
        $pos = strrpos($stderr, $marker);
        $this->assertNotFalse($pos, "Subprocess did not emit result marker. STDOUT: {$stdout} STDERR: {$stderr}");

        $result = json_decode(substr($stderr, $pos + strlen($marker)), true);
        $this->assertIsArray($result);

        return $result;
    }
}
