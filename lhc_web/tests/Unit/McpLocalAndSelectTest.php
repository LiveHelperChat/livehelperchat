<?php

declare(strict_types=1);

namespace Tests\Unit;

use LiveHelperChat\Mcp\AiClient;
use LiveHelperChat\Mcp\ServerFactory;
use LiveHelperChat\Mcp\ToolRunner;
use LiveHelperChat\Mcp\Tools\DatabaseTools;
use Mcp\Server\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class McpLocalAndSelectTest extends TestCase
{
    protected function tearDown(): void
    {
        DatabaseTools::setDbSelectEnabledOverride(null);
        ServerFactory::setAiSettingsOverride(null);
        ServerFactory::setMcpEndpointContext(false);
        parent::tearDown();
    }

    public function test_resolve_local_endpoint_variants_and_ssrf_protection(): void
    {
        $this->assertSame(
            'http://127.0.0.1:8081/v1/chat/completions',
            AiClient::resolveLocalEndpoint('')
        );
        $this->assertSame(
            'http://127.0.0.1:8081/v1/chat/completions',
            AiClient::resolveLocalEndpoint('http://127.0.0.1:8081')
        );
        $this->assertSame(
            'http://localhost:8081/v1/chat/completions',
            AiClient::resolveLocalEndpoint('http://localhost:8081/')
        );
        $this->assertSame(
            'http://[::1]:8081/v1/chat/completions',
            AiClient::resolveLocalEndpoint('http://[::1]:8081/v1')
        );
        $this->assertSame(
            'http://127.0.0.1:8081/v1/chat/completions',
            AiClient::resolveLocalEndpoint('http://127.0.0.1:8081/v1/chat/completions')
        );

        // SSRF / disallowed URLs must be rejected
        $this->assertSame('', AiClient::resolveLocalEndpoint('ftp://127.0.0.1:8081'));
        $this->assertSame('', AiClient::resolveLocalEndpoint('not-a-url'));
        $this->assertSame('', AiClient::resolveLocalEndpoint('http://169.254.169.254/latest/meta-data'));
        $this->assertSame('', AiClient::resolveLocalEndpoint('http://10.0.0.5:8081'));
        $this->assertSame('', AiClient::resolveLocalEndpoint('https://attacker.example.com'));
        $this->assertSame('', AiClient::resolveLocalEndpoint('http://0.0.0.0:8081'));
        $this->assertSame('', AiClient::resolveLocalEndpoint('http://user:pass@127.0.0.1:8081'));

        // Explicit host allowlist works for custom LAN hosts, never for metadata IPs
        $this->assertSame(
            'http://192.168.1.50:8081/v1/chat/completions',
            AiClient::resolveLocalEndpoint('http://192.168.1.50:8081', array('192.168.1.50'))
        );
        $this->assertSame(
            '',
            AiClient::resolveLocalEndpoint('http://169.254.169.254', array('169.254.169.254'))
        );
    }

    public function test_local_provider_config_does_not_require_api_key(): void
    {
        $local = AiClient::normalizeConfig(array(
            'ai_provider' => 'local',
            'ai_endpoint' => 'http://127.0.0.1:8081',
            'ai_model' => 'basalt',
        ));

        $this->assertSame(AiClient::PROVIDER_LOCAL, $local['provider']);
        $this->assertSame(AiClient::API_MODE_COMPLETIONS, $local['api_mode']);
        $this->assertSame('http://127.0.0.1:8081/v1/chat/completions', $local['endpoint']);
        $this->assertSame('basalt', $local['model']);
        $this->assertFalse($local['requires_api_key']);
        $this->assertTrue(AiClient::isConfigured($local));

        $openai = AiClient::normalizeConfig(array('ai_provider' => 'openai'));
        $this->assertTrue($openai['requires_api_key']);
        $this->assertFalse(AiClient::isConfigured($openai));
    }

    public function test_local_provider_connection_and_conversation_via_mock_transport(): void
    {
        $captured = array();

        $client = new AiClient(function (string $url, array $headers, array $payload, int $timeout) use (&$captured) {
            $captured[] = array(
                'url' => $url,
                'headers' => $headers,
                'payload' => $payload,
            );

            return array(
                'status' => 200,
                'body' => json_encode(array(
                    'choices' => array(
                        array(
                            'message' => array(
                                'role' => 'assistant',
                                'content' => 'OK from basalt',
                            ),
                        ),
                    ),
                )),
                'error' => null,
            );
        });

        $testRes = $client->testConnection(array(
            'ai_provider' => 'local',
            'ai_endpoint' => 'http://127.0.0.1:8081',
            'ai_model' => 'basalt',
        ));

        $this->assertTrue($testRes['ok']);
        $this->assertSame('http://127.0.0.1:8081/v1/chat/completions', $captured[0]['url']);
        $this->assertNotContains('Authorization: Bearer ', $captured[0]['headers']);

        $convRes = $client->runConversation(
            array(array('role' => 'user', 'content' => 'Hello')),
            new ToolRunner(),
            array(
                'ai_provider' => 'local',
                'ai_endpoint' => 'http://127.0.0.1:8081',
                'ai_model' => 'basalt',
            )
        );

        $this->assertSame('OK from basalt', $convRes['answer']);
        $this->assertSame('local', $convRes['provider']);
        $this->assertSame('basalt', $convRes['model']);
    }

    public function test_run_select_tool_discovery_and_exclusion(): void
    {
        $runner = new ToolRunner();
        $tools = $runner->discover();
        $this->assertArrayHasKey('run_select', $tools);
        $this->assertArrayHasKey('table', $tools['run_select']['schema']['properties']);
        $this->assertArrayHasKey('filters', $tools['run_select']['schema']['properties']);
        $this->assertSame('array', $tools['run_select']['schema']['properties']['columns']['type']);
        $this->assertSame(array('type' => 'string'), $tools['run_select']['schema']['properties']['columns']['items']);
        $this->assertSame('array', $tools['run_select']['schema']['properties']['group']['type']);
        $this->assertArrayNotHasKey('sql', $tools['run_select']['schema']['properties']);

        // Excluding DB tools removes them from discovery and blocks execution
        $restrictedRunner = new ToolRunner(array('run_select', 'list_tables', 'get_table_schema'));
        $restrictedTools = $restrictedRunner->discover();
        $this->assertArrayNotHasKey('run_select', $restrictedTools);
        $this->assertArrayNotHasKey('list_tables', $restrictedTools);
        $this->assertArrayNotHasKey('get_table_schema', $restrictedTools);
        $callRes = $restrictedRunner->call('run_select', array('table' => 'lh_chat'));
        $this->assertTrue($callRes['is_error']);

        // The external MCP endpoint catalog never contains the AI Help only DB tools...
        $endpointNames = array_column(ServerFactory::tools(), 'name');
        $this->assertNotEmpty($endpointNames);
        $this->assertNotContains('run_select', $endpointNames);
        $this->assertNotContains('list_tables', $endpointNames);
        $this->assertNotContains('get_table_schema', $endpointNames);

        // ...while the AI Help catalog lists them, flagged as local only.
        $localTools = array_column(ServerFactory::tools(true), null, 'name');
        foreach (array('run_select', 'list_tables', 'get_table_schema') as $localName) {
            $this->assertArrayHasKey($localName, $localTools);
            $this->assertTrue($localTools[$localName]['local_only']);
        }
        $this->assertSame(count($endpointNames) + 3, count($localTools));
    }

    public function test_run_select_mcp_setting_gates_db_tools_on_mcp_endpoint_only(): void
    {
        // Strict boolean `true` only, and `ai.mcp` must allow the request too (`ai.ai_help` is irrelevant).
        foreach (array(array('mcp' => true), array('mcp' => true, 'run_select_mcp' => false), array('mcp' => true, 'run_select_mcp' => 1),
                     array('mcp' => true, 'run_select_mcp' => '1'), array('mcp' => true, 'run_select_mcp' => '127.0.0.1'),
                     array('mcp' => false, 'run_select_mcp' => true), array('mcp' => false, 'ai_help' => true, 'run_select_mcp' => true)) as $settings) {
            ServerFactory::setAiSettingsOverride($settings);
            $this->assertFalse(ServerFactory::isRunSelectMcpEnabled('127.0.0.1', null), json_encode($settings));
            $this->assertFalse(ServerFactory::isDbToolsExposedOnMcp(), json_encode($settings));
        }

        ServerFactory::setAiSettingsOverride(array('mcp' => true, 'run_select_mcp' => true));
        $this->assertTrue(ServerFactory::isRunSelectMcpEnabled('127.0.0.1', null));

        // AI Help context: governed by `ai.run_select`, `run_select_mcp` alone does not enable it.
        ServerFactory::setMcpEndpointContext(false);
        ServerFactory::setAiSettingsOverride(array('mcp' => true, 'ai_help' => true, 'run_select' => false, 'run_select_mcp' => true));
        $this->assertFalse(DatabaseTools::isAllowedBySettings());
        ServerFactory::setAiSettingsOverride(array('mcp' => false, 'ai_help' => true, 'run_select' => true, 'run_select_mcp' => false));
        $this->assertTrue(DatabaseTools::isAllowedBySettings());

        // MCP endpoint context: governed by `ai.run_select_mcp`, `run_select` alone does not enable it.
        ServerFactory::setMcpEndpointContext(true);
        $this->assertFalse(DatabaseTools::isAllowedBySettings());
        ServerFactory::setAiSettingsOverride(array('mcp' => true, 'run_select' => false, 'run_select_mcp' => true));
        $this->assertTrue(DatabaseTools::isAllowedBySettings());
    }

    public function test_db_tools_refuse_mcp_endpoint_calls_without_run_select_mcp(): void
    {
        ServerFactory::setMcpEndpointContext(true);
        ServerFactory::setAiSettingsOverride(array('mcp' => true, 'run_select' => true, 'run_select_mcp' => false));
        $dbTools = new DatabaseTools();

        foreach (array(
            function () use ($dbTools) { $dbTools->runSelect('lh_chat'); },
            function () use ($dbTools) { $dbTools->listTables(''); },
            function () use ($dbTools) { $dbTools->getTableSchema('lh_chat'); },
        ) as $i => $call) {
            try {
                $call();
                $this->fail('DB tool #' . $i . ' must be refused on the MCP endpoint without run_select_mcp.');
            } catch (ToolCallException $e) {
                $this->assertStringContainsString('run_select_mcp', $e->getMessage());
            }
        }

        // Schema tools stay usable in AI Help context (gated there by tool exclusion in ask.php).
        ServerFactory::setMcpEndpointContext(false);
        $this->assertGreaterThan(0, $dbTools->listTables('chat')['count']);
    }

    public function test_db_tools_are_not_registered_with_the_mcp_sdk(): void
    {
        // The SDK discovers `#[McpTool]` only, so DB tools must carry `#[LocalTool]` and never `#[McpTool]`.
        $reflection = new \ReflectionClass(DatabaseTools::class);
        foreach (array('runSelect', 'listTables', 'getTableSchema') as $methodName) {
            $attributeNames = array_map(function (\ReflectionAttribute $a) {
                return $a->getName();
            }, $reflection->getMethod($methodName)->getAttributes());

            $this->assertContains(ServerFactory::LOCAL_TOOL_ATTRIBUTE, $attributeNames, $methodName);
            $this->assertNotContains(ServerFactory::TOOL_ATTRIBUTE, $attributeNames, $methodName);
            $this->assertNotContains('Mcp\\Server\\Capability\\Attribute\\McpTool', $attributeNames, $methodName);
        }

        // MCP endpoint instructions do not advertise the DB tools; the AI Help system prompt does.
        $this->assertStringNotContainsString('run_select', ServerFactory::defaultInstructions());
        $this->assertStringContainsString('run_select', AiClient::systemPrompt());
    }

    public function test_installed_sdk_discovers_every_mcp_tool(): void
    {
        // Guards against the tool attributes/imports drifting away from the installed `mcp/sdk`
        // namespaces: discovery then silently finds nothing and `aimcp/mcp` lists no tools.
        ServerFactory::setAiSettingsOverride(array('run_select_mcp' => false));

        $this->assertTrue(class_exists(ServerFactory::TOOL_ATTRIBUTE), ServerFactory::TOOL_ATTRIBUTE);

        $registry = new \Mcp\Server\Capability\Registry();
        \Mcp\Server\Server::builder()
            ->setServerInfo('test', ServerFactory::SERVER_VERSION)
            ->setRegistry($registry)
            ->setDiscovery(
                dirname((new \ReflectionClass(ServerFactory::class))->getFileName()),
                array(ServerFactory::TOOLS_DIR),
                array()
            )
            ->build();

        $discovered = array_map(function ($tool) {
            return $tool->name;
        }, array_values($registry->getTools()->references));
        $expected = array_column(ServerFactory::tools(false), 'name');
        sort($discovered);
        sort($expected);

        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $discovered);
    }

    public function test_run_select_requires_explicit_opt_in(): void
    {
        DatabaseTools::setDbSelectEnabledOverride(false);
        $dbTools = new DatabaseTools();
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('disabled');
        $dbTools->runSelect('lh_chat');
    }

    public function test_ai_settings_gate_mcp_and_run_select_boolean_and_ip_modes(): void
    {
        // Default / missing config -> everything disabled
        ServerFactory::setAiSettingsOverride(array());
        $this->assertFalse(ServerFactory::isMcpEnabledInSettings('127.0.0.1', 1));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', 1));
        $this->assertSame('disabled', ServerFactory::getRunSelectSettingsStatus('127.0.0.1', 1)['mode']);

        // ai_help => false blocks run_select even when run_select => true (mcp does not matter)
        ServerFactory::setAiSettingsOverride(array('mcp' => true, 'ai_help' => false, 'run_select' => true));
        $this->assertTrue(ServerFactory::isMcpEnabledInSettings('127.0.0.1', 1));
        $this->assertFalse(ServerFactory::isAiHelpEnabledInSettings('127.0.0.1', 1));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', 1));

        // AI Help is enabled independently of the external MCP endpoint
        ServerFactory::setAiSettingsOverride(array('mcp' => false, 'ai_help' => true, 'run_select' => true));
        $this->assertFalse(ServerFactory::isMcpEnabledInSettings('127.0.0.1', 1));
        $this->assertTrue(ServerFactory::isAiHelpEnabledInSettings('127.0.0.1', 1));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', 1));

        // ai_help restricted by user ID or IP
        ServerFactory::setAiSettingsOverride(array('mcp' => false, 'ai_help' => array(1, '127.0.0.1'), 'run_select' => true));
        $this->assertTrue(ServerFactory::isAiHelpEnabledInSettings('8.8.8.8', 1));
        $this->assertTrue(ServerFactory::isAiHelpEnabledInSettings('127.0.0.1', null));
        $this->assertFalse(ServerFactory::isAiHelpEnabledInSettings('8.8.8.8', 2));
        $this->assertFalse(ServerFactory::isAiHelpEnabledInSettings('8.8.8.8', null));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 1));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 2));
        $this->assertSame('ip_or_user', ServerFactory::getAiHelpSettingsStatus('8.8.8.8', 1)['mode']);

        // mcp restricted by user ID or IP, independently of ai_help
        ServerFactory::setAiSettingsOverride(array('mcp' => array(1, '127.0.0.1')));
        $this->assertTrue(ServerFactory::isMcpEnabledInSettings('8.8.8.8', 1));
        $this->assertTrue(ServerFactory::isMcpEnabledInSettings('127.0.0.1', null));
        $this->assertFalse(ServerFactory::isMcpEnabledInSettings('8.8.8.8', 2));
        $this->assertFalse(ServerFactory::isMcpEnabledInSettings('8.8.8.8', null));
        $this->assertSame('ip_or_user', ServerFactory::getMcpSettingsStatus('8.8.8.8', 1)['mode']);
        $this->assertFalse(ServerFactory::isAiHelpEnabledInSettings('127.0.0.1', 1));

        // ai_help => true, run_select => false
        ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => false));
        $this->assertTrue(ServerFactory::isAiHelpEnabledInSettings('127.0.0.1', 1));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', 1));
        $this->assertSame('disabled', ServerFactory::getRunSelectSettingsStatus('127.0.0.1', 1)['mode']);

        // ai_help => true, run_select => true (all IPs & users allowed)
        ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => true));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('203.0.113.5', null));
        $allStatus = ServerFactory::getRunSelectSettingsStatus('203.0.113.5', null);
        $this->assertSame('all', $allStatus['mode']);
        $this->assertTrue($allStatus['allowed']);

        // Single IP string
        ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => '127.0.0.1'));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', null));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('10.0.0.5', 1));

        // Single user ID (int) and comma-separated user IDs
        ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => 5));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 5));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', 1));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', null));
        $userStatus = ServerFactory::getRunSelectSettingsStatus('8.8.8.8', 5);
        $this->assertSame('user', $userStatus['mode']);
        $this->assertSame(array(5), $userStatus['user_ids']);
        $this->assertTrue($userStatus['allowed']);

        // Mixed comma-separated string (user IDs + IPs + user: prefix)
        ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => '1, user:7, 192.168.1.0/24'));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 1));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 7));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('192.168.1.42', null));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 2));
        $mixedStatus = ServerFactory::getRunSelectSettingsStatus('8.8.8.8', 7);
        $this->assertSame('ip_or_user', $mixedStatus['mode']);
        $this->assertSame(array('192.168.1.0/24'), $mixedStatus['ips']);
        $this->assertSame(array(1, 7), $mixedStatus['user_ids']);
        $this->assertTrue($mixedStatus['allowed']);

        // Grouped associative array: ['ips' => ..., 'user_ids' => ...]
        ServerFactory::setAiSettingsOverride(array(
            'ai_help' => true,
            'run_select' => array(
                'ips' => array('10.0.0.10-10.0.0.20', '172.16.5.*'),
                'user_ids' => array(3, '9'),
            ),
        ));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('10.0.0.15', null));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('172.16.5.99', null));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 3));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('8.8.8.8', 9));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('10.0.0.21', 4));

        // Array of IPv6 addresses / CIDRs
        ServerFactory::setAiSettingsOverride(array(
            'ai_help' => true,
            'run_select' => array('::1', '2001:db8::/32'),
        ));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('::1', null));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('0:0:0:0:0:0:0:1', null));
        $this->assertTrue(ServerFactory::isRunSelectAllowedInSettings('2001:db8::1', null));
        $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('2001:db9::1', 1));

        // Non-IP / non-positive-int junk values are rejected (never treated as truthy)
        foreach (array('yes', 'true', 'false', '', '0', 0, -1, '-5') as $junk) {
            ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => $junk));
            $this->assertFalse(ServerFactory::isRunSelectAllowedInSettings('127.0.0.1', 1));
            $this->assertSame('disabled', ServerFactory::getRunSelectSettingsStatus('127.0.0.1', 1)['mode']);
        }

        // DatabaseTools::runSelect blocks when settings.ini.php does not allow current IP/user
        ServerFactory::setAiSettingsOverride(array('ai_help' => true, 'run_select' => '203.0.113.10'));
        $dbTools = new DatabaseTools();
        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('settings/settings.ini.php');
        $dbTools->runSelect('lh_chat');
    }

    public function test_schema_discovery_tools_read_db_json_and_hide_blocked_tables(): void
    {
        $dbTools = new DatabaseTools();

        $all = $dbTools->listTables('');
        $this->assertSame(148 - count(DatabaseTools::BLOCKED_TABLES), $all['count']);
        $allNames = array_column($all['tables'], 'table');
        $this->assertNotContains('lh_chat_config', $allNames);
        $this->assertNotContains('lh_forgotpasswordhash', $allNames);
        $this->assertNotContains('lh_users_session', $allNames);
        $this->assertNotContains('lh_audits', $allNames);

        $mail = $dbTools->listTables('mailconv');
        $this->assertGreaterThan(10, $mail['count']);
        $mailNames = array_column($mail['tables'], 'table');
        $this->assertContains('lhc_mailconv_conversation', $mailNames);
        $this->assertNotContains('lhc_mailconv_oauth_ms', $mailNames);

        $schema = $dbTools->getTableSchema('lh_chat,lh_departament');
        $this->assertArrayHasKey('lh_chat', $schema['tables']);
        $this->assertArrayHasKey('lh_departament', $schema['tables']);
        $this->assertEmpty($schema['not_found']);

        $chatSchema = $schema['tables']['lh_chat'];
        $this->assertNotEmpty($chatSchema['note']);
        $this->assertArrayHasKey('status', $chatSchema['columns']);
        $this->assertSame('int(11)', $chatSchema['columns']['status']['type']);
        $this->assertStringContainsString('0 = pending, 1 = active, 2 = closed', $chatSchema['columns']['status']['note']);
        // Sensitive columns are omitted from get_table_schema output
        $this->assertArrayNotHasKey('hash', $chatSchema['columns']);
        $this->assertNotEmpty($chatSchema['relations']);
        $this->assertArrayHasKey('from', $chatSchema['relations'][0]);
        $this->assertArrayHasKey('to', $chatSchema['relations'][0]);

        $this->expectException(ToolCallException::class);
        $dbTools->getTableSchema('lh_chat_config');
    }

    public function test_anthropic_and_openai_prompt_caching_payloads(): void
    {
        $captured = array();
        $client = new AiClient(function (string $url, array $headers, array $payload, int $timeout) use (&$captured) {
            $captured[] = $payload;
            if (strpos($url, 'anthropic') !== false) {
                return array(
                    'status' => 200,
                    'body' => json_encode(array('content' => array(array('type' => 'text', 'text' => 'ok')))),
                    'error' => null,
                );
            }
            return array(
                'status' => 200,
                'body' => json_encode(array('output_text' => 'ok', 'output' => array())),
                'error' => null,
            );
        });

        $runner = new ToolRunner();
        $client->runConversation(
            array(array('role' => 'user', 'content' => 'hi')),
            $runner,
            array('ai_provider' => 'anthropic', 'ai_api_key' => 'sk-ant-test')
        );
        $this->assertIsArray($captured[0]['system']);
        $this->assertSame('ephemeral', $captured[0]['system'][0]['cache_control']['type']);
        $lastTool = end($captured[0]['tools']);
        $this->assertSame('ephemeral', $lastTool['cache_control']['type']);

        $client->runConversation(
            array(array('role' => 'user', 'content' => 'hi')),
            $runner,
            array('ai_provider' => 'openai', 'ai_api_key' => 'sk-test')
        );
        $this->assertArrayHasKey('prompt_cache_key', $captured[1]);
        $this->assertStringStartsWith('lhc-aimcp-', $captured[1]['prompt_cache_key']);
    }

    public function test_normalize_query_spec_accepts_valid_lhc_array_queries(): void
    {
        $spec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_chat',
            'columns' => array('lh_chat.id', 'lh_chat.status', 'COUNT(*) AS total'),
            'filters' => array(
                'filter' => array('lh_chat.status' => 0),
                'filtergte' => array('lh_chat.time' => 1700000000),
                'filterin' => array('lh_chat.dep_id' => array(1, 2)),
                'leftjoin' => array('lh_departament' => array('lh_chat.dep_id', 'lh_departament.id')),
            ),
            'group' => array('lh_chat.dep_id'),
            'sort' => 'lh_chat.id DESC',
            'limit' => 500,
            'offset' => 999999,
        ));

        $this->assertSame('lh_chat', $spec['table']);
        $this->assertSame(array('lh_chat.id', 'lh_chat.status', 'COUNT(*) AS total'), $spec['columns']);
        $this->assertSame(200, $spec['limit']);
        $this->assertSame(DatabaseTools::MAX_OFFSET, $spec['offset']);
        $this->assertSame('lh_chat.id DESC', $spec['sort']);
        $this->assertCount(1, $spec['joins']);
        $this->assertSame('lh_departament', $spec['joins'][0]['table']);

        $countSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lhc_mailconv_conversation',
            'operation' => 'COUNT',
            'filters' => array('filter' => array('status' => 1)),
        ));
        $this->assertSame('COUNT', $countSpec['operation']);

        $fieldsSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_chat',
            'filters' => array(
                'filterfields' => array(
                    array('dep_id' => 1),
                    array('status' => 0),
                ),
                'filtergtefields' => array(
                    array('time' => 1700000000),
                ),
                'filterlikefields' => array(
                    array('nick' => 'alice'),
                    array('nick' => 'support'),
                ),
                'filternotlikefields' => array(
                    array('email' => 'spam'),
                ),
            ),
        ));
        $this->assertCount(6, $fieldsSpec['filters']);
        $this->assertSame('filter', $fieldsSpec['filters'][0]['op']);
        $this->assertSame('filtergte', $fieldsSpec['filters'][2]['op']);
        $this->assertSame('filterlike', $fieldsSpec['filters'][3]['op']);
        $this->assertSame('filternotlike', $fieldsSpec['filters'][5]['op']);

        $projSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_users',
            'columns' => array('id' => 1, 'email' => 1, 'disabled' => 0),
        ));
        $this->assertSame(array('id', 'email'), $projSpec['columns']);

        $aggSortSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_groupuser',
            'columns' => array('group_id', 'COUNT(*) AS operator_count'),
            'group' => array('group_id'),
            'sort' => 'operator_count DESC',
            'limit' => 200,
        ));
        $this->assertSame(array('group_id', 'COUNT(*) AS operator_count'), $aggSortSpec['columns']);
        $this->assertSame(array('group_id'), $aggSortSpec['group']);
        $this->assertSame('operator_count DESC', $aggSortSpec['sort']);
    }

    public function test_build_select_query_quotes_identifiers_and_omits_sensitive_columns(): void
    {
        if (!class_exists(\ezcQuerySelect::class)) {
            require_once dirname(__DIR__, 2) . '/ezcomponents/Base/src/base.php';
            spl_autoload_register(array(\ezcBase::class, 'autoload'));
        }

        $db = new class() extends \PDO {
            public function __construct()
            {
            }

            public function createExpression(): \ezcQueryExpression
            {
                return new \ezcQueryExpression($this);
            }

            public function createSelectQuery(): \ezcQuerySelect
            {
                return new \ezcQuerySelect($this);
            }

            public function quote(string $string, int $type = \PDO::PARAM_STR): string|false
            {
                return "'" . str_replace("'", "''", $string) . "'";
            }
        };

        // Aggregate query with alias & reserved-word alias safety: all identifiers and aliases are backtick-quoted
        $aggSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_groupuser',
            'columns' => array('group_id', 'COUNT(*) AS operator_count', 'COUNT(DISTINCT user_id) AS select'),
            'filters' => array('filterin' => array('group_id' => array(1, 2))),
            'group' => array('group_id'),
            'sort' => 'operator_count DESC, group_id ASC',
            'limit' => 200,
        ));
        $aggSql = DatabaseTools::buildSelectQuery($db, $aggSpec)->getQuery();
        $this->assertStringContainsString('SELECT `group_id`, COUNT(*) AS `operator_count`, COUNT(DISTINCT `user_id`) AS `select`', $aggSql);
        $this->assertStringContainsString('FROM `lh_groupuser`', $aggSql);
        $this->assertStringContainsString('WHERE `group_id` IN ( 1, 2 )', $aggSql);
        $this->assertStringContainsString('GROUP BY `group_id`', $aggSql);
        $this->assertStringContainsString('ORDER BY `operator_count` DESC, `group_id` ASC', $aggSql);

        // Empty columns expands to explicit non-sensitive columns from db.json — never SELECT * or sensitive columns
        $usersSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_users',
            'limit' => 5,
        ));
        $usersSql = DatabaseTools::buildSelectQuery($db, $usersSpec)->getQuery();
        $this->assertStringNotContainsString('.*', $usersSql);
        $this->assertStringContainsString('`lh_users`.`id`', $usersSql);
        $this->assertStringContainsString('`lh_users`.`username`', $usersSql);
        $this->assertStringNotContainsString('`password`', $usersSql);
        $this->assertStringNotContainsString('`session_id`', $usersSql);

        // Joined query quotes table and ON identifiers
        $joinSpec = DatabaseTools::normalizeQuerySpec(array(
            'table' => 'lh_chat',
            'columns' => array('lh_chat.id', 'lh_departament.name AS dep_name'),
            'filters' => array(
                'leftjoin' => array('lh_departament' => array('lh_chat.dep_id', 'lh_departament.id')),
                'filter' => array('lh_chat.status' => 1),
            ),
            'sort' => 'lh_chat.id DESC',
        ));
        $joinSql = DatabaseTools::buildSelectQuery($db, $joinSpec)->getQuery();
        $this->assertStringContainsString('SELECT `lh_chat`.`id`, `lh_departament`.`name` AS `dep_name`', $joinSql);
        $this->assertStringContainsString('LEFT JOIN `lh_departament` ON `lh_chat`.`dep_id` = `lh_departament`.`id`', $joinSql);
    }

    #[DataProvider('invalidQuerySpecProvider')]
    public function test_normalize_query_spec_rejects_unsafe_inputs(array $input): void
    {
        $this->expectException(ToolCallException::class);
        DatabaseTools::normalizeQuerySpec($input);
    }

    public static function invalidQuerySpecProvider(): array
    {
        return array(
            'non_lhc_table' => array(array('table' => 'users')),
            'system_schema_table' => array(array('table' => 'information_schema.tables')),
            'sql_injection_table' => array(array('table' => 'lh_chat; DROP TABLE lh_chat')),
            'unknown_lh_table' => array(array('table' => 'lh_not_a_real_table')),
            'blocked_table_chat_config' => array(array('table' => 'lh_chat_config')),
            'blocked_table_forgot_password' => array(array('table' => 'lh_forgotpasswordhash')),
            'blocked_table_users_session' => array(array('table' => 'lh_users_session')),
            'blocked_table_rest_api_key' => array(array('table' => 'lh_abstract_rest_api_key')),
            'blocked_table_oauth_ms' => array(array('table' => 'lhc_mailconv_oauth_ms')),
            'blocked_table_audits' => array(array('table' => 'lh_audits')),
            'blocked_table_bot_rest_api_cache' => array(array('table' => 'lh_generic_bot_rest_api_cache')),
            'blocked_join_bot_rest_api_cache' => array(array(
                'table' => 'lh_chat',
                'filters' => array('leftjoin' => array('lh_generic_bot_rest_api_cache' => array('lh_chat.id', 'lh_generic_bot_rest_api_cache.id'))),
            )),
            'sensitive_column_online_user_vid' => array(array(
                'table' => 'lh_chat_online_user',
                'columns' => array('vid'),
            )),
            'sensitive_column_online_user_vid_qualified' => array(array(
                'table' => 'lh_chat_online_user',
                'columns' => array('lh_chat_online_user.vid AS v'),
            )),
            'sensitive_filter_online_user_vid' => array(array(
                'table' => 'lh_chat_online_user',
                'filters' => array('filter' => array('vid' => 'abc')),
            )),
            'sensitive_sort_online_user_vid' => array(array(
                'table' => 'lh_chat_online_user',
                'sort' => 'vid DESC',
            )),
            'sensitive_column_mailbox_last_sync_log' => array(array(
                'table' => 'lhc_mailconv_mailbox',
                'columns' => array('last_sync_log'),
            )),
            'sensitive_filter_mailbox_last_sync_log' => array(array(
                'table' => 'lhc_mailconv_mailbox',
                'filters' => array('filterlike' => array('last_sync_log' => 'error')),
            )),
            'sensitive_join_column_mailbox_last_sync_log' => array(array(
                'table' => 'lhc_mailconv_conversation',
                'columns' => array('lhc_mailconv_mailbox.last_sync_log'),
                'filters' => array('leftjoin' => array('lhc_mailconv_mailbox' => array('lhc_mailconv_conversation.mailbox_id', 'lhc_mailconv_mailbox.id'))),
            )),
            'non_lhc_join_table' => array(array(
                'table' => 'lh_chat',
                'filters' => array('leftjoin' => array('mysql.user' => array('lh_chat.id', 'mysql.user.id'))),
            )),
            'blocked_join_table' => array(array(
                'table' => 'lh_users',
                'filters' => array('leftjoin' => array('lh_users_session' => array('lh_users.id', 'lh_users_session.user_id'))),
            )),
            'raw_sql_customfilter' => array(array(
                'table' => 'lh_chat',
                'filters' => array('customfilter' => array('1=1; DROP TABLE lh_chat')),
            )),
            'unsafe_column_expr' => array(array(
                'table' => 'lh_chat',
                'columns' => array('SLEEP(5)'),
            )),
            'unsafe_column_subquery' => array(array(
                'table' => 'lh_chat',
                'columns' => array('(SELECT password FROM lh_users LIMIT 1)'),
            )),
            'sensitive_column_alias_bypass' => array(array(
                'table' => 'lh_users',
                'columns' => array('password AS x'),
            )),
            'sensitive_column_aggregate_bypass' => array(array(
                'table' => 'lh_users',
                'columns' => array('MIN(password) AS p'),
            )),
            'sensitive_column_chat_hash' => array(array(
                'table' => 'lh_chat',
                'columns' => array('lh_chat.hash AS h'),
            )),
            'sensitive_field_aggregate_bypass' => array(array(
                'table' => 'lh_users',
                'operation' => 'MAX',
                'field' => 'password',
            )),
            'sensitive_sort_oracle' => array(array(
                'table' => 'lh_users',
                'sort' => 'password ASC',
            )),
            'sensitive_group_oracle' => array(array(
                'table' => 'lh_users',
                'group' => array('session_id'),
            )),
            'sensitive_filter_column' => array(array(
                'table' => 'lh_users',
                'filters' => array('filter' => array('password' => 'abc')),
            )),
            'sensitive_filterfields_column' => array(array(
                'table' => 'lh_users',
                'filters' => array('filterfields' => array(array('password' => 'abc'))),
            )),
            'malformed_filterfields' => array(array(
                'table' => 'lh_chat',
                'filters' => array('filterfields' => array('not_a_map')),
            )),
            'nested_array_in_filterin' => array(array(
                'table' => 'lh_chat',
                'filters' => array('filterin' => array('id' => array(array(1, 2)))),
            )),
            'oversized_filterin' => array(array(
                'table' => 'lh_chat',
                'filters' => array('filterin' => array('id' => range(1, 205))),
            )),
            'too_many_joins' => array(array(
                'table' => 'lh_chat',
                'filters' => array(
                    'leftjoin' => array(
                        'lh_users' => array('lh_chat.user_id', 'lh_users.id'),
                        'lh_departament' => array('lh_chat.dep_id', 'lh_departament.id'),
                        'lh_msg' => array('lh_chat.id', 'lh_msg.chat_id'),
                        'lh_transfer' => array('lh_chat.id', 'lh_transfer.chat_id'),
                        'lh_chat_file' => array('lh_chat.id', 'lh_chat_file.chat_id'),
                        'lh_chat_paid' => array('lh_chat.id', 'lh_chat_paid.chat_id'),
                    ),
                ),
            )),
            'invalid_operation' => array(array(
                'table' => 'lh_chat',
                'operation' => 'DELETE',
            )),
            'invalid_sort' => array(array(
                'table' => 'lh_chat',
                'sort' => 'id DESC; DROP TABLE lh_chat',
            )),
            'wildcard_with_sum' => array(array(
                'table' => 'lh_chat',
                'columns' => array('SUM(*) AS total'),
            )),
            'wildcard_with_avg' => array(array(
                'table' => 'lh_chat',
                'columns' => array('AVG(*)'),
            )),
            'unknown_column_in_select' => array(array(
                'table' => 'lh_groupuser',
                'columns' => array('nonexistent_col'),
            )),
            'unknown_column_in_filter' => array(array(
                'table' => 'lh_groupuser',
                'filters' => array('filter' => array('nonexistent_col' => 1)),
            )),
            'unknown_column_in_group' => array(array(
                'table' => 'lh_groupuser',
                'group' => array('nonexistent_col'),
            )),
            'undeclared_alias_in_sort' => array(array(
                'table' => 'lh_groupuser',
                'columns' => array('group_id', 'COUNT(*) AS operator_count'),
                'group' => array('group_id'),
                'sort' => 'other_alias DESC',
            )),
            'unjoined_table_prefix_in_select' => array(array(
                'table' => 'lh_chat',
                'columns' => array('lh_users.email'),
            )),
            'unjoined_table_prefix_in_filter' => array(array(
                'table' => 'lh_chat',
                'filters' => array('filter' => array('lh_users.id' => 1)),
            )),
            'unknown_column_in_join_condition' => array(array(
                'table' => 'lh_chat',
                'filters' => array('leftjoin' => array('lh_departament' => array('lh_chat.dep_id', 'lh_departament.no_such_col'))),
            )),
            'too_many_columns' => array(array(
                'table' => 'lh_chat',
                'columns' => array_fill(0, DatabaseTools::MAX_COLUMNS + 1, 'id'),
            )),
            'too_many_group_columns' => array(array(
                'table' => 'lh_chat',
                'group' => array_fill(0, DatabaseTools::MAX_GROUP_COLUMNS + 1, 'id'),
            )),
            'too_many_sort_columns' => array(array(
                'table' => 'lh_chat',
                'sort' => implode(', ', array_fill(0, DatabaseTools::MAX_SORT_COLUMNS + 1, 'id ASC')),
            )),
            'non_finite_float_filter' => array(array(
                'table' => 'lh_chat',
                'filters' => array('filter' => array('id' => INF)),
            )),
        );
    }
}
