<?php

namespace LiveHelperChat\Mcp;

/**
 * Multi-provider LLM client running the MCP tool-calling loop locally inside Live Helper Chat.
 *
 * Supported providers:
 *  - `openai`     : OpenAI Chat Completions API (https://api.openai.com/v1/chat/completions)
 *  - `openrouter` : OpenRouter Chat Completions API (https://openrouter.ai/api/v1/chat/completions)
 *  - `anthropic`  : Claude AI Messages API (https://api.anthropic.com/v1/messages)
 */
class AiClient
{
    const PROVIDER_OPENAI = 'openai';
    const PROVIDER_OPENROUTER = 'openrouter';
    const PROVIDER_ANTHROPIC = 'anthropic';
    const PROVIDER_LOCAL = 'local';

    const DEFAULT_LOCAL_ENDPOINT = 'http://127.0.0.1:8081';

    const API_MODE_RESPONSES = 'responses';
    const API_MODE_COMPLETIONS = 'completions';

    const ANTHROPIC_VERSION = '2023-06-01';

    /** Prefix marking an `ai_api_key` encrypted at rest with `lhSecurity` (AES-256-GCM). */
    const API_KEY_ENC_PREFIX = 'enc:';

    /** Domain separation & AAD binding for `ai_mcp_options.ai_api_key`. */
    const API_KEY_AAD = 'ai_mcp_options.ai_api_key';

    /** @var callable|null Optional HTTP transport override for testing */
    private $httpTransport;

    /**
     * @param callable|null $httpTransport Signature: fn(string $url, array $headers, array $payload, int $timeout): array{status:int,body:string,error:?string}
     */
    public function __construct($httpTransport = null)
    {
        $this->httpTransport = $httpTransport;
    }

    /**
     * Provider metadata used by settings UI and defaults.
     *
     * @return array<string, array{label:string,endpoint:string,responses_endpoint:?string,default_api_mode:string,default_model:string,placeholder_model:string}>
     */
    public static function providers()
    {
        return array(
            self::PROVIDER_OPENAI => array(
                'label' => 'OpenAI',
                'endpoint' => 'https://api.openai.com/v1/chat/completions',
                'responses_endpoint' => 'https://api.openai.com/v1/responses',
                'default_api_mode' => self::API_MODE_RESPONSES,
                'default_model' => 'gpt-4o-mini',
                'placeholder_model' => 'gpt-4o-mini',
                'requires_api_key' => true,
            ),
            self::PROVIDER_OPENROUTER => array(
                'label' => 'OpenRouter',
                'endpoint' => 'https://openrouter.ai/api/v1/chat/completions',
                'responses_endpoint' => 'https://openrouter.ai/api/v1/responses',
                'default_api_mode' => self::API_MODE_COMPLETIONS,
                'default_model' => 'openai/gpt-4o-mini',
                'placeholder_model' => 'anthropic/claude-sonnet-4 or openai/gpt-4o-mini',
                'requires_api_key' => true,
            ),
            self::PROVIDER_ANTHROPIC => array(
                'label' => 'Claude AI (Anthropic)',
                'endpoint' => 'https://api.anthropic.com/v1/messages',
                'responses_endpoint' => null,
                'default_api_mode' => self::API_MODE_COMPLETIONS,
                'default_model' => 'claude-sonnet-4-20250514',
                'placeholder_model' => 'claude-sonnet-4-20250514',
                'requires_api_key' => true,
            ),
            self::PROVIDER_LOCAL => array(
                'label' => 'Local (OpenAI-compatible)',
                'endpoint' => self::DEFAULT_LOCAL_ENDPOINT . '/v1/chat/completions',
                'responses_endpoint' => null,
                'default_api_mode' => self::API_MODE_COMPLETIONS,
                'default_model' => 'default',
                'placeholder_model' => 'e.g. basalt or llama-3.1-8b',
                'default_endpoint' => self::DEFAULT_LOCAL_ENDPOINT,
                'requires_api_key' => false,
            ),
        );
    }

    /**
     * API modes available for OpenAI / OpenRouter.
     *
     * @return array<string, string>
     */
    public static function apiModes()
    {
        return array(
            self::API_MODE_RESPONSES => 'Responses API (/v1/responses)',
            self::API_MODE_COMPLETIONS => 'Chat Completions API (/v1/chat/completions)',
        );
    }

    /**
     * Encrypts an LLM provider API key for storage at rest using the installation's `secrethash`
     * and `lhSecurity` (AES-256-GCM with AAD binding).
     *
     * @param string      $plainKey
     * @param string|null $secretHash Optional override for testing; defaults to site `secrethash`.
     *
     * @return string
     */
    public static function encryptApiKey($plainKey, $secretHash = null)
    {
        $plainKey = self::sanitizeHeaderValue($plainKey);
        if ($plainKey === '') {
            return '';
        }

        if (self::isEncryptedApiKey($plainKey)) {
            return $plainKey;
        }

        $encKey = self::resolveEncryptionKey($secretHash);
        if ($encKey === '' || !class_exists('\\lhSecurity')) {
            throw new \RuntimeException('Cannot encrypt AI API key: site secrethash or lhSecurity is unavailable.');
        }

        return self::API_KEY_ENC_PREFIX . \lhSecurity::encrypt($plainKey, $encKey, self::API_KEY_AAD);
    }

    /**
     * Decrypts a stored `ai_api_key` value, transparently supporting both encrypted (`enc:v2:...`)
     * values and legacy/fresh plaintext API keys.
     *
     * Returns an empty string if decryption fails (e.g. `secrethash` rotated) so configuration
     * screens remain accessible and the operator can re-enter the key.
     *
     * @param string      $storedValue
     * @param string|null $secretHash Optional override for testing; defaults to site `secrethash`.
     *
     * @return string
     */
    public static function decryptApiKey($storedValue, $secretHash = null)
    {
        $storedValue = trim((string)$storedValue);
        if ($storedValue === '') {
            return '';
        }

        if (self::isEncryptedApiKey($storedValue)) {
            $encKey = self::resolveEncryptionKey($secretHash);
            if ($encKey === '' || !class_exists('\\lhSecurity')) {
                return '';
            }

            $payload = substr($storedValue, strlen(self::API_KEY_ENC_PREFIX));

            try {
                return self::sanitizeHeaderValue(\lhSecurity::decrypt($payload, $encKey, self::API_KEY_AAD, false));
            } catch (\Throwable $e) {
                return '';
            }
        }

        return self::sanitizeHeaderValue($storedValue);
    }

    /**
     * Returns true when a stored `ai_api_key` value is already in encrypted form.
     *
     * @param mixed $storedValue
     *
     * @return bool
     */
    public static function isEncryptedApiKey($storedValue)
    {
        return is_string($storedValue) && strpos(trim($storedValue), self::API_KEY_ENC_PREFIX) === 0;
    }

    /**
     * Derives a domain-separated key from the installation's `secrethash`.
     *
     * @param string|null $secretHash
     *
     * @return string
     */
    private static function resolveEncryptionKey($secretHash = null)
    {
        if ($secretHash === null && class_exists('\\erConfigClassLhConfig')) {
            $secretHash = (string)\erConfigClassLhConfig::getInstance()->getSetting('site', 'secrethash');
        }

        $secretHash = (string)$secretHash;
        if ($secretHash === '') {
            return '';
        }

        return hash_hmac('sha256', self::API_KEY_AAD, $secretHash);
    }

    /**
     * Strips control characters (including CR/LF) from secret/header values.
     *
     * @param mixed $value
     *
     * @return string
     */
    private static function sanitizeHeaderValue($value)
    {
        return (string)preg_replace('/[\x00-\x1F\x7F]/', '', trim((string)$value));
    }

    /**
     * Resolves a user-entered local base URL or full endpoint into a valid `/v1/chat/completions` URL.
     *
     * Restricts hosts to loopback (`127.0.0.1`, `localhost`, `::1`) by default to prevent SSRF.
     * Additional hosts may be allowlisted via `settings.ini.php` (`site.aimcp_allowed_local_hosts`).
     *
     * @param string        $rawEndpoint
     * @param string[]|null $allowedHosts Optional host allowlist override (for testing).
     *
     * @return string
     */
    public static function resolveLocalEndpoint($rawEndpoint, $allowedHosts = null)
    {
        $endpoint = self::sanitizeHeaderValue($rawEndpoint);
        if ($endpoint === '') {
            $endpoint = self::DEFAULT_LOCAL_ENDPOINT;
        }
        $endpoint = rtrim($endpoint, '/');

        if (filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
            return '';
        }

        $parts = parse_url($endpoint);
        if (!is_array($parts)) {
            return '';
        }

        $scheme = isset($parts['scheme']) ? strtolower((string)$parts['scheme']) : '';
        if ($scheme !== 'http' && $scheme !== 'https') {
            return '';
        }

        // Reject embedded credentials (http://user:pass@host).
        if (isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }

        $host = isset($parts['host']) ? strtolower(trim((string)$parts['host'], '[]')) : '';
        if ($host === '' || !self::isAllowedLocalHost($host, $allowedHosts)) {
            return '';
        }

        $path = isset($parts['path']) ? rtrim((string)$parts['path'], '/') : '';
        if (substr($path, -17) === '/chat/completions') {
            return $endpoint;
        }
        if (substr($path, -3) === '/v1') {
            return $endpoint . '/chat/completions';
        }

        return $endpoint . '/v1/chat/completions';
    }

    /**
     * Checks whether a host is permitted for `PROVIDER_LOCAL` (loopback or explicitly allowlisted),
     * always rejecting link-local / cloud metadata addresses.
     *
     * @param string        $host
     * @param string[]|null $allowedHosts
     *
     * @return bool
     */
    private static function isAllowedLocalHost($host, $allowedHosts = null)
    {
        $host = strtolower(trim((string)$host, '[]'));
        if ($host === '' || $host === '0.0.0.0' || $host === '::') {
            return false;
        }

        // Never allow link-local / cloud metadata IPs even if configured.
        if (strpos($host, '169.254.') === 0 || strpos($host, 'fe80:') === 0) {
            return false;
        }

        if ($host === '127.0.0.1' || $host === 'localhost' || $host === '::1') {
            return true;
        }

        if ($allowedHosts === null && class_exists('\\erConfigClassLhConfig')) {
            try {
                $cfgHosts = \erConfigClassLhConfig::getInstance()->getSetting('site', 'aimcp_allowed_local_hosts', false);
                $allowedHosts = is_array($cfgHosts) ? $cfgHosts : array();
            } catch (\Throwable $e) {
                $allowedHosts = array();
            }
        }

        if (is_array($allowedHosts)) {
            foreach ($allowedHosts as $allowed) {
                if (strtolower(trim((string)$allowed, '[]')) === $host) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Returns true when a normalized provider configuration has the required credentials/endpoint.
     *
     * @param array<string, mixed> $normalized
     *
     * @return bool
     */
    public static function isConfigured(array $normalized)
    {
        if (!empty($normalized['requires_api_key'])) {
            return isset($normalized['api_key']) && $normalized['api_key'] !== '';
        }

        return isset($normalized['endpoint']) && $normalized['endpoint'] !== '';
    }

    /**
     * Normalizes stored config into safe runtime parameters.
     *
     * @param array<string, mixed> $config
     *
     * @return array{provider:string,api_mode:string,api_key:string,endpoint:string,requires_api_key:bool,model:string,timeout:int,max_steps:int,referer:string}
     */
    public static function normalizeConfig(array $config)
    {
        $providers = self::providers();
        $provider = isset($config['ai_provider']) ? strtolower(trim((string)$config['ai_provider'])) : self::PROVIDER_OPENAI;
        if (!isset($providers[$provider])) {
            $provider = self::PROVIDER_OPENAI;
        }

        $apiModes = self::apiModes();
        $apiMode = isset($config['ai_api_mode']) ? strtolower(trim((string)$config['ai_api_mode'])) : '';
        if (!isset($apiModes[$apiMode])) {
            $apiMode = $providers[$provider]['default_api_mode'];
        }
        if ($providers[$provider]['responses_endpoint'] === null) {
            $apiMode = self::API_MODE_COMPLETIONS;
        }

        $model = isset($config['ai_model']) ? trim((string)$config['ai_model']) : '';
        if ($model === '') {
            $model = $providers[$provider]['default_model'];
        }

        $timeout = isset($config['ai_timeout']) ? (int)$config['ai_timeout'] : 60;
        if ($timeout < 10) {
            $timeout = 10;
        } elseif ($timeout > 180) {
            $timeout = 180;
        }

        $maxSteps = isset($config['ai_max_steps']) ? (int)$config['ai_max_steps'] : 6;
        if ($maxSteps < 1) {
            $maxSteps = 1;
        } elseif ($maxSteps > 10) {
            $maxSteps = 10;
        }

        $endpoint = $providers[$provider]['endpoint'];
        if ($provider === self::PROVIDER_LOCAL) {
            $endpoint = self::resolveLocalEndpoint(isset($config['ai_endpoint']) ? (string)$config['ai_endpoint'] : '');
        }

        return array(
            'provider' => $provider,
            'api_mode' => $apiMode,
            'api_key' => isset($config['ai_api_key']) ? self::decryptApiKey((string)$config['ai_api_key']) : '',
            'endpoint' => $endpoint,
            'requires_api_key' => !empty($providers[$provider]['requires_api_key']),
            'model' => $model,
            'timeout' => $timeout,
            'max_steps' => $maxSteps,
            'referer' => isset($config['referer']) ? self::sanitizeHeaderValue($config['referer']) : '',
        );
    }

    /**
     * System prompt guiding the model to always verify facts via MCP tools.
     *
     * @return string
     */
    public static function systemPrompt()
    {
        return ServerFactory::defaultInstructions()
            . "\n\n" . ServerFactory::dbToolsInstructions()
            . " If these tools are not in your tool list, they are disabled - answer with the other tools instead."
            . "\n\nRules for answering:\n"
            . "- Always call the available MCP tools to inspect real user permissions, departments, chats, and emails before answering. Never guess.\n"
            . "- Prefer specialized diagnostic/statistics tools (`explain_chat_access`, `explain_mail_access`, `check_user_object_access`, `explain_chat_auto_assign`, `count_chats`, `get_chat_statistics`, `get_chat_activity`, `get_chat_performance`, `get_last_chats`) whenever they directly answer the question.\n"
            . "- For custom database questions not covered by a specialized tool, do NOT guess table names, column names, or numeric status codes. First call `list_tables` (if unsure of the table name) and `get_table_schema` (reads `doc/update_db/db.json`) to inspect exact columns, status constants, and join keys, then call `run_select` with LHC PHP array filter format (`table`, `columns`, `filters`, `operation`, `field`, `group`, `sort`, `limit`, `offset`).\n"
            . "- Core LHC tables you will most often inspect: `lh_chat`, `lh_msg`, `lh_users`, `lh_departament`, `lh_userdep`, `lh_transfer`, `lh_abstract_subject`, `lh_abstract_subject_chat`, `lhc_mailconv_conversation`, `lhc_mailconv_msg`, `lhc_mailconv_mailbox`.\n"
            . "- If an operator is referenced by email or username, look up their numeric user ID first (`get_user_id_by_email` or `get_user_id_by_username`), then run the relevant diagnostic or query tool.\n"
            . "- If a department is referenced by name, look up its numeric department ID first with `get_department_id_by_name`, then pass `dep_id` (e.g. `{\"filter\": {\"dep_id\": 12}}` or `department_id`) to the relevant tool.\n"
            . "- For relative time windows like 'last 48 hours', 'last 14 days', or 'last 2 weeks', pass the shorthand directly in `period` (e.g. `48h`, `14d`, `2w`).\n"
            . "- Distinguish clearly between seeing an item in lists (`can_see`), opening it (`can_open`), and replying to it (`can_reply`), and cite the exact missing permissions or department IDs returned by the tools.\n"
            . "- Never request or expose sensitive credential columns (passwords, tokens, API keys, session IDs).\n"
            . "- Keep answers concise, clear, and actionable for a Live Helper Chat administrator.";
    }

    /**
     * Runs a multi-step tool-calling conversation against the configured LLM provider.
     *
     * @param array<int, array{role:string,content:string}> $history
     * @param ToolRunner                                    $runner
     * @param array<string, mixed>                          $rawConfig
     *
     * @return array{answer:string,tool_trace:array<int,array<string,mixed>>,provider:string,model:string,steps:int}
     */
    public function runConversation(array $history, ToolRunner $runner, array $rawConfig)
    {
        $config = self::normalizeConfig($rawConfig);

        if ($config['requires_api_key'] && $config['api_key'] === '') {
            throw new \RuntimeException('AI Help API key is not configured.');
        }

        if ($config['endpoint'] === '') {
            throw new \RuntimeException('Local AI endpoint URL is invalid. Use a valid http:// or https:// URL.');
        }

        $cleanHistory = $this->sanitizeHistory($history);
        if (empty($cleanHistory)) {
            throw new \InvalidArgumentException('Please enter a question.');
        }

        if ($config['provider'] === self::PROVIDER_ANTHROPIC) {
            return $this->runAnthropicLoop($cleanHistory, $runner, $config);
        }

        if ($config['api_mode'] === self::API_MODE_RESPONSES) {
            return $this->runOpenAiResponsesLoop($cleanHistory, $runner, $config);
        }

        return $this->runOpenAiLoop($cleanHistory, $runner, $config);
    }

    /**
     * Verifies API key and model connectivity with a minimal request.
     *
     * @param array<string, mixed> $rawConfig
     *
     * @return array{ok:bool,provider:string,model:string,message:string}
     */
    public function testConnection(array $rawConfig)
    {
        $config = self::normalizeConfig($rawConfig);

        if ($config['requires_api_key'] && $config['api_key'] === '') {
            return array(
                'ok' => false,
                'provider' => $config['provider'],
                'model' => $config['model'],
                'message' => 'API key is empty.',
            );
        }

        if ($config['endpoint'] === '') {
            return array(
                'ok' => false,
                'provider' => $config['provider'],
                'model' => $config['model'],
                'message' => 'Endpoint URL is invalid. Use a valid http:// or https:// URL.',
            );
        }

        try {
            $providers = self::providers();
            if ($config['provider'] === self::PROVIDER_ANTHROPIC) {
                $payload = array(
                    'model' => $config['model'],
                    'max_tokens' => 16,
                    'messages' => array(
                        array('role' => 'user', 'content' => 'Reply with OK.'),
                    ),
                );
                $response = $this->sendRequest(
                    $providers[self::PROVIDER_ANTHROPIC]['endpoint'],
                    $this->buildHeaders($config),
                    $payload,
                    min($config['timeout'], 30)
                );
                $this->decodeProviderResponse($response, self::PROVIDER_ANTHROPIC);
            } elseif ($config['api_mode'] === self::API_MODE_RESPONSES) {
                $payload = array(
                    'model' => $config['model'],
                    'input' => 'Reply with OK.',
                    'max_output_tokens' => 16,
                );
                $response = $this->sendRequest(
                    $providers[$config['provider']]['responses_endpoint'],
                    $this->buildHeaders($config),
                    $payload,
                    min($config['timeout'], 30)
                );
                $this->decodeProviderResponse($response, $config['provider']);
            } else {
                $payload = array(
                    'model' => $config['model'],
                    'max_tokens' => 16,
                    'messages' => array(
                        array('role' => 'user', 'content' => 'Reply with OK.'),
                    ),
                );
                $response = $this->sendRequest(
                    $config['endpoint'],
                    $this->buildHeaders($config),
                    $payload,
                    min($config['timeout'], 30)
                );
                $this->decodeProviderResponse($response, $config['provider']);
            }

            $modeLabel = $config['provider'] === self::PROVIDER_ANTHROPIC ? '' : (' / ' . $config['api_mode']);

            return array(
                'ok' => true,
                'provider' => $config['provider'],
                'model' => $config['model'],
                'message' => 'Connection successful (' . $providers[$config['provider']]['label'] . ' / ' . $config['model'] . $modeLabel . ').',
            );
        } catch (\Throwable $e) {
            return array(
                'ok' => false,
                'provider' => $config['provider'],
                'model' => $config['model'],
                'message' => $e->getMessage(),
            );
        }
    }

    /**
     * OpenAI / OpenRouter Responses API (`/v1/responses`) tool-calling loop.
     *
     * @param array<int, array{role:string,content:string}> $history
     * @param ToolRunner                                    $runner
     * @param array<string, mixed>                          $config
     *
     * @return array{answer:string,tool_trace:array<int,array<string,mixed>>,provider:string,model:string,steps:int}
     */
    private function runOpenAiResponsesLoop(array $history, ToolRunner $runner, array $config)
    {
        $endpoint = self::providers()[$config['provider']]['responses_endpoint'];
        $headers = $this->buildHeaders($config);
        $tools = $runner->openAiResponsesTools();
        $instructions = self::systemPrompt();

        $input = $history;
        $toolTrace = array();
        $steps = 0;

        $cacheKey = 'lhc-aimcp-' . substr(md5($instructions), 0, 12);

        for ($step = 1; $step <= $config['max_steps']; $step++) {
            $steps = $step;
            $payload = array(
                'model' => $config['model'],
                'instructions' => $instructions,
                'input' => $input,
                'tools' => $tools,
                'tool_choice' => 'auto',
            );
            if ($config['provider'] === self::PROVIDER_OPENAI) {
                $payload['prompt_cache_key'] = $cacheKey;
            }

            $raw = $this->sendRequest($endpoint, $headers, $payload, $config['timeout']);
            $data = $this->decodeProviderResponse($raw, $config['provider']);

            $outputItems = isset($data['output']) && is_array($data['output']) ? $data['output'] : array();
            $functionCalls = array();

            foreach ($outputItems as $item) {
                if (is_array($item) && isset($item['type']) && $item['type'] === 'function_call') {
                    $functionCalls[] = $item;
                }
            }

            if (empty($functionCalls)) {
                return array(
                    'answer' => $this->extractResponsesText($data),
                    'tool_trace' => $toolTrace,
                    'provider' => $config['provider'],
                    'model' => $config['model'],
                    'steps' => $steps,
                );
            }

            // Preserve all output items (reasoning + function_call items) in input history.
            foreach ($outputItems as $item) {
                if (is_array($item)) {
                    $input[] = $item;
                }
            }

            foreach ($functionCalls as $fnCall) {
                $callId = isset($fnCall['call_id']) ? (string)$fnCall['call_id'] : (isset($fnCall['id']) ? (string)$fnCall['id'] : uniqid('call_', true));
                $fnName = isset($fnCall['name']) ? (string)$fnCall['name'] : '';
                $rawArgs = isset($fnCall['arguments']) ? $fnCall['arguments'] : '{}';

                if (is_string($rawArgs)) {
                    $decodedArgs = json_decode($rawArgs, true);
                    $args = is_array($decodedArgs) ? $decodedArgs : array();
                } elseif (is_array($rawArgs)) {
                    $args = $rawArgs;
                } else {
                    $args = array();
                }

                $start = microtime(true);
                $exec = $runner->call($fnName, $args);
                $durationMs = (int)round((microtime(true) - $start) * 1000);

                $toolTrace[] = array(
                    'name' => $fnName,
                    'arguments' => $args,
                    'is_error' => $exec['is_error'],
                    'result' => $exec['result'],
                    'duration_ms' => $durationMs,
                );

                $input[] = array(
                    'type' => 'function_call_output',
                    'call_id' => $callId,
                    'output' => json_encode($exec['result'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                );
            }
        }

        // Final summarization without tools if max_steps was reached.
        $payload = array(
            'model' => $config['model'],
            'instructions' => $instructions,
            'input' => $input,
        );
        $raw = $this->sendRequest($endpoint, $headers, $payload, $config['timeout']);
        $data = $this->decodeProviderResponse($raw, $config['provider']);

        return array(
            'answer' => $this->extractResponsesText($data),
            'tool_trace' => $toolTrace,
            'provider' => $config['provider'],
            'model' => $config['model'],
            'steps' => $steps,
        );
    }

    /**
     * Extracts assistant text from a Responses API payload.
     *
     * @param array<string, mixed> $data
     *
     * @return string
     */
    private function extractResponsesText(array $data)
    {
        if (isset($data['output_text']) && is_string($data['output_text']) && trim($data['output_text']) !== '') {
            return trim($data['output_text']);
        }

        $parts = array();
        if (isset($data['output']) && is_array($data['output'])) {
            foreach ($data['output'] as $item) {
                if (!is_array($item) || !isset($item['type']) || $item['type'] !== 'message') {
                    continue;
                }
                if (isset($item['content']) && is_array($item['content'])) {
                    foreach ($item['content'] as $contentBlock) {
                        if (is_array($contentBlock) && isset($contentBlock['text']) && is_string($contentBlock['text'])) {
                            $parts[] = $contentBlock['text'];
                        }
                    }
                }
            }
        }

        return trim(implode("\n\n", $parts));
    }

    /**
     * OpenAI & OpenRouter Chat Completions tool-calling loop.
     *
     * @param array<int, array{role:string,content:string}> $history
     * @param ToolRunner                                    $runner
     * @param array<string, mixed>                          $config
     *
     * @return array{answer:string,tool_trace:array<int,array<string,mixed>>,provider:string,model:string,steps:int}
     */
    private function runOpenAiLoop(array $history, ToolRunner $runner, array $config)
    {
        $endpoint = $config['endpoint'];
        $headers = $this->buildHeaders($config);
        $tools = $runner->openAiTools();

        $systemPrompt = self::systemPrompt();
        $cacheKey = 'lhc-aimcp-' . substr(md5($systemPrompt), 0, 12);
        $messages = array(
            array('role' => 'system', 'content' => $systemPrompt),
        );
        foreach ($history as $item) {
            $messages[] = $item;
        }

        $toolTrace = array();
        $steps = 0;

        for ($step = 1; $step <= $config['max_steps']; $step++) {
            $steps = $step;
            $payload = array(
                'model' => $config['model'],
                'messages' => $messages,
                'tools' => $tools,
                'tool_choice' => 'auto',
                'temperature' => 0.1,
            );
            if ($config['provider'] === self::PROVIDER_OPENAI) {
                $payload['prompt_cache_key'] = $cacheKey;
            }

            $raw = $this->sendRequest($endpoint, $headers, $payload, $config['timeout']);
            $data = $this->decodeProviderResponse($raw, $config['provider']);

            if (empty($data['choices'][0]['message']) || !is_array($data['choices'][0]['message'])) {
                throw new \RuntimeException('Provider returned an unexpected response without choices[0].message.');
            }

            $assistantMsg = $data['choices'][0]['message'];
            $toolCalls = isset($assistantMsg['tool_calls']) && is_array($assistantMsg['tool_calls'])
                ? $assistantMsg['tool_calls']
                : array();

            if (empty($toolCalls)) {
                return array(
                    'answer' => $this->extractOpenAiText($assistantMsg),
                    'tool_trace' => $toolTrace,
                    'provider' => $config['provider'],
                    'model' => $config['model'],
                    'steps' => $steps,
                );
            }

            $messages[] = array(
                'role' => 'assistant',
                'content' => isset($assistantMsg['content']) ? $assistantMsg['content'] : null,
                'tool_calls' => $toolCalls,
            );

            foreach ($toolCalls as $toolCall) {
                $callId = isset($toolCall['id']) ? (string)$toolCall['id'] : uniqid('call_', true);
                $fnName = isset($toolCall['function']['name']) ? (string)$toolCall['function']['name'] : '';
                $rawArgs = isset($toolCall['function']['arguments']) ? $toolCall['function']['arguments'] : '{}';

                if (is_string($rawArgs)) {
                    $decodedArgs = json_decode($rawArgs, true);
                    $args = is_array($decodedArgs) ? $decodedArgs : array();
                } elseif (is_array($rawArgs)) {
                    $args = $rawArgs;
                } else {
                    $args = array();
                }

                $start = microtime(true);
                $exec = $runner->call($fnName, $args);
                $durationMs = (int)round((microtime(true) - $start) * 1000);

                $toolTrace[] = array(
                    'name' => $fnName,
                    'arguments' => $args,
                    'is_error' => $exec['is_error'],
                    'result' => $exec['result'],
                    'duration_ms' => $durationMs,
                );

                $messages[] = array(
                    'role' => 'tool',
                    'tool_call_id' => $callId,
                    'content' => json_encode($exec['result'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                );
            }
        }

        // One final summarization call without tools if max_steps was reached while still calling tools.
        $payload = array(
            'model' => $config['model'],
            'messages' => $messages,
            'temperature' => 0.1,
        );
        $raw = $this->sendRequest($endpoint, $headers, $payload, $config['timeout']);
        $data = $this->decodeProviderResponse($raw, $config['provider']);
        $assistantMsg = isset($data['choices'][0]['message']) && is_array($data['choices'][0]['message'])
            ? $data['choices'][0]['message']
            : array();

        return array(
            'answer' => $this->extractOpenAiText($assistantMsg),
            'tool_trace' => $toolTrace,
            'provider' => $config['provider'],
            'model' => $config['model'],
            'steps' => $steps,
        );
    }

    /**
     * Anthropic Claude Messages API tool-calling loop.
     *
     * @param array<int, array{role:string,content:string}> $history
     * @param ToolRunner                                    $runner
     * @param array<string, mixed>                          $config
     *
     * @return array{answer:string,tool_trace:array<int,array<string,mixed>>,provider:string,model:string,steps:int}
     */
    private function runAnthropicLoop(array $history, ToolRunner $runner, array $config)
    {
        $endpoint = self::providers()[self::PROVIDER_ANTHROPIC]['endpoint'];
        $headers = $this->buildHeaders($config);
        $tools = $runner->anthropicTools();
        if (!empty($tools)) {
            $tools[count($tools) - 1]['cache_control'] = array('type' => 'ephemeral');
        }
        $systemBlocks = array(
            array(
                'type' => 'text',
                'text' => self::systemPrompt(),
                'cache_control' => array('type' => 'ephemeral'),
            ),
        );

        $messages = $history;
        $toolTrace = array();
        $steps = 0;

        for ($step = 1; $step <= $config['max_steps']; $step++) {
            $steps = $step;
            $payload = array(
                'model' => $config['model'],
                'max_tokens' => 2048,
                'temperature' => 0.1,
                'system' => $systemBlocks,
                'tools' => $tools,
                'messages' => $messages,
            );

            $raw = $this->sendRequest($endpoint, $headers, $payload, $config['timeout']);
            $data = $this->decodeProviderResponse($raw, self::PROVIDER_ANTHROPIC);

            $contentBlocks = isset($data['content']) && is_array($data['content']) ? $data['content'] : array();
            $toolUses = array();
            $textParts = array();

            foreach ($contentBlocks as $block) {
                if (!is_array($block) || !isset($block['type'])) {
                    continue;
                }
                if ($block['type'] === 'tool_use') {
                    $toolUses[] = $block;
                } elseif ($block['type'] === 'text' && isset($block['text'])) {
                    $textParts[] = (string)$block['text'];
                }
            }

            if (empty($toolUses)) {
                return array(
                    'answer' => trim(implode("\n\n", $textParts)),
                    'tool_trace' => $toolTrace,
                    'provider' => $config['provider'],
                    'model' => $config['model'],
                    'steps' => $steps,
                );
            }

            $messages[] = array(
                'role' => 'assistant',
                'content' => $contentBlocks,
            );

            $toolResultBlocks = array();

            foreach ($toolUses as $toolUse) {
                $callId = isset($toolUse['id']) ? (string)$toolUse['id'] : uniqid('toolu_', true);
                $fnName = isset($toolUse['name']) ? (string)$toolUse['name'] : '';
                $args = isset($toolUse['input']) && is_array($toolUse['input']) ? $toolUse['input'] : array();

                $start = microtime(true);
                $exec = $runner->call($fnName, $args);
                $durationMs = (int)round((microtime(true) - $start) * 1000);

                $toolTrace[] = array(
                    'name' => $fnName,
                    'arguments' => $args,
                    'is_error' => $exec['is_error'],
                    'result' => $exec['result'],
                    'duration_ms' => $durationMs,
                );

                $resultBlock = array(
                    'type' => 'tool_result',
                    'tool_use_id' => $callId,
                    'content' => json_encode($exec['result'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                );
                if ($exec['is_error']) {
                    $resultBlock['is_error'] = true;
                }
                $toolResultBlocks[] = $resultBlock;
            }

            $messages[] = array(
                'role' => 'user',
                'content' => $toolResultBlocks,
            );
        }

        // Final summarization without tools if max_steps was reached.
        $payload = array(
            'model' => $config['model'],
            'max_tokens' => 2048,
            'temperature' => 0.1,
            'system' => $systemBlocks,
            'messages' => $messages,
        );
        $raw = $this->sendRequest($endpoint, $headers, $payload, $config['timeout']);
        $data = $this->decodeProviderResponse($raw, self::PROVIDER_ANTHROPIC);

        $textParts = array();
        if (isset($data['content']) && is_array($data['content'])) {
            foreach ($data['content'] as $block) {
                if (is_array($block) && isset($block['type']) && $block['type'] === 'text' && isset($block['text'])) {
                    $textParts[] = (string)$block['text'];
                }
            }
        }

        return array(
            'answer' => trim(implode("\n\n", $textParts)),
            'tool_trace' => $toolTrace,
            'provider' => $config['provider'],
            'model' => $config['model'],
            'steps' => $steps,
        );
    }

    /**
     * @param array<int, array<string, mixed>> $history
     *
     * @return array<int, array{role:string,content:string}>
     */
    private function sanitizeHistory(array $history)
    {
        $clean = array();
        $sliced = array_slice($history, -20);

        foreach ($sliced as $item) {
            if (!is_array($item)) {
                continue;
            }
            $role = isset($item['role']) ? strtolower(trim((string)$item['role'])) : '';
            $content = isset($item['content']) ? trim((string)$item['content']) : '';

            if (($role !== 'user' && $role !== 'assistant') || $content === '') {
                continue;
            }

            $clean[] = array(
                'role' => $role,
                'content' => mb_substr($content, 0, 8000),
            );
        }

        // Ensure conversation starts with a user turn (required by Anthropic Messages API).
        while (!empty($clean) && $clean[0]['role'] !== 'user') {
            array_shift($clean);
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $assistantMsg
     *
     * @return string
     */
    private function extractOpenAiText(array $assistantMsg)
    {
        if (!isset($assistantMsg['content'])) {
            return '';
        }

        if (is_string($assistantMsg['content'])) {
            return trim($assistantMsg['content']);
        }

        if (is_array($assistantMsg['content'])) {
            $parts = array();
            foreach ($assistantMsg['content'] as $part) {
                if (is_array($part) && isset($part['text'])) {
                    $parts[] = (string)$part['text'];
                }
            }
            return trim(implode("\n", $parts));
        }

        return '';
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<int, string>
     */
    private function buildHeaders(array $config)
    {
        $headers = array(
            'Content-Type: application/json',
            'Accept: application/json',
        );

        if ($config['provider'] === self::PROVIDER_ANTHROPIC) {
            $headers[] = 'x-api-key: ' . $config['api_key'];
            $headers[] = 'anthropic-version: ' . self::ANTHROPIC_VERSION;
        } else {
            if ($config['api_key'] !== '') {
                $headers[] = 'Authorization: Bearer ' . $config['api_key'];
            }
            if ($config['provider'] === self::PROVIDER_OPENROUTER) {
                $headers[] = 'X-Title: Live Helper Chat';
                if (!empty($config['referer'])) {
                    $headers[] = 'HTTP-Referer: ' . $config['referer'];
                }
            }
        }

        return $headers;
    }

    /**
     * @param string               $url
     * @param array<int, string>   $headers
     * @param array<string, mixed> $payload
     * @param int                  $timeout
     *
     * @return array{status:int,body:string,error:?string}
     */
    private function sendRequest($url, array $headers, array $payload, $timeout)
    {
        if ($this->httpTransport !== null) {
            return call_user_func($this->httpTransport, $url, $headers, $payload, $timeout);
        }

        $bodyJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $bodyJson,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
            CURLOPT_TIMEOUT => $timeout,
        ));

        $body = curl_exec($ch);
        $error = curl_errno($ch) ? curl_error($ch) : null;
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return array(
            'status' => $status,
            'body' => $body === false ? '' : (string)$body,
            'error' => $error,
        );
    }

    /**
     * @param array{status:int,body:string,error:?string} $response
     * @param string                                     $provider
     *
     * @return array<string, mixed>
     */
    private function decodeProviderResponse(array $response, $provider)
    {
        if (!empty($response['error'])) {
            throw new \RuntimeException('HTTP error calling ' . $provider . ': ' . $response['error']);
        }

        $decoded = json_decode((string)$response['body'], true);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            $errMsg = 'HTTP ' . $response['status'];
            if (is_array($decoded)) {
                if (isset($decoded['error']['message'])) {
                    $errMsg .= ': ' . (string)$decoded['error']['message'];
                } elseif (isset($decoded['message'])) {
                    $errMsg .= ': ' . (string)$decoded['message'];
                }
            }
            throw new \RuntimeException('Provider ' . $provider . ' returned an error (' . $errMsg . ').');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('Provider ' . $provider . ' returned invalid JSON.');
        }

        return $decoded;
    }
}
