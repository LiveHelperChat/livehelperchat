<?php

namespace LiveHelperChat\Mcp;

use LiveHelperChat\Mcp\Session\DatabaseSessionStore;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;

/**
 * Builds the MCP server used by `modules/lhaimcp/mcp.php`.
 *
 * Everything here is SDK configuration - the module keeps only the authentication gate and the
 * request/response plumbing, so protocol concerns (handshake, protocol eras, sessions, JSON-RPC
 * framing, tools/list and tools/call) stay in the SDK.
 *
 * Tools are discovered from the `#[McpTool]` attributes inside the `Tools` directory. Only that
 * directory is scanned on purpose: discovery aborts and reports zero elements if a single
 * discovered file cannot be loaded, so the scan stays as narrow as possible.
 *
 * NOTE: `composer.json` enables `classmap-authoritative`, so a new or renamed tool class needs a
 * `composer dump-autoload -o` run before it becomes discoverable.
 */
class ServerFactory
{
    const SERVER_VERSION = '1.0.0';

    /** Scanned for `#[McpTool]`, `#[McpResource]`, ... attributes - relative to this file. */
    const TOOLS_DIR = 'Tools';

    /** The attribute the SDK discovers tool methods by. */
    const TOOL_ATTRIBUTE = 'Mcp\\Server\\Capability\\Attribute\\McpTool';

    /**
     * Marks tools available to the built-in AI Help assistant only (`ToolRunner`). The SDK ignores
     * it, so these tools are never listed or callable on the external `aimcp/mcp` endpoint.
     */
    const LOCAL_TOOL_ATTRIBUTE = 'LiveHelperChat\\Mcp\\Attribute\\LocalTool';

    /** Maximum SQL statement execution time (in seconds) for any MCP tool query. */
    const MAX_QUERY_TIMEOUT_SECONDS = 10;

    /** @var array<string, mixed>|null Optional settings override for unit tests. */
    private static $aiSettingsOverride = null;

    /** @var bool True while serving the external `aimcp/mcp` endpoint (set by `build()`). */
    private static $mcpEndpointContext = false;

    /**
     * Marks (or unmarks) the current request as serving the external `aimcp/mcp` endpoint.
     * `build()` sets it; tests may toggle it.
     *
     * @param bool $enabled
     *
     * @return void
     */
    public static function setMcpEndpointContext($enabled)
    {
        self::$mcpEndpointContext = (bool)$enabled;
    }

    /**
     * Returns true while serving the external `aimcp/mcp` endpoint, false for the built-in AI Help.
     *
     * @return bool
     */
    public static function isMcpEndpointContext()
    {
        return self::$mcpEndpointContext;
    }

    /**
     * Returns true when `settings/settings.ini.php` sets `ai.run_select_mcp` to exactly `true` (and
     * `ai.mcp` allows the request), which exposes the read-only DB tools on the external endpoint.
     *
     * @param string|null $clientIp
     * @param int|null    $userId
     *
     * @return bool
     */
    public static function isRunSelectMcpEnabled($clientIp = null, $userId = null)
    {
        return self::getAiSetting('run_select_mcp') === true
            && self::isMcpEnabledInSettings($clientIp, $userId);
    }

    /**
     * Returns true when the read-only DB tools are registered on the external `aimcp/mcp` endpoint:
     * `ai.run_select_mcp` is `true` in settings and `ai_allow_db_select` is enabled in MCP Setup.
     *
     * @return bool
     */
    public static function isDbToolsExposedOnMcp()
    {
        return self::isRunSelectMcpEnabled() && \LiveHelperChat\Mcp\Tools\DatabaseTools::isDbSelectFlagEnabled();
    }

    /**
     * Model instructions describing the read-only DB tools (`list_tables`, `get_table_schema`, `run_select`).
     *
     * @return string
     */
    public static function dbToolsInstructions()
    {
        return 'For ad-hoc database questions not covered by the specialized tools, use the read-only database tools backed by `doc/update_db/db.json`: '
            . '`list_tables` (search table names and summaries), `get_table_schema` (exact columns, enum status constants, foreign keys and relations for up to 5 tables) '
            . 'and `run_select` (read-only SELECT/COUNT/SUM/AVG/MIN/MAX queries on `lh_*`/`lhc_*` tables using LHC PHP array filter syntax - raw SQL is never accepted). '
            . 'Do not guess table names, column names or numeric status codes: call `list_tables` and `get_table_schema` before `run_select`.';
    }

    /**
     * Sets a test override for the `ai` section of `settings/settings.ini.php`. Pass `null` to clear.
     *
     * @param array<string, mixed>|null $settings
     *
     * @return void
     */
    public static function setAiSettingsOverride($settings)
    {
        self::$aiSettingsOverride = is_array($settings) ? $settings : null;
    }

    /**
     * Reads a key from the `ai` section in `settings/settings.ini.php` (defaulting to `false`).
     *
     * @param string $key
     *
     * @return mixed
     */
    public static function getAiSetting($key)
    {
        if (self::$aiSettingsOverride !== null) {
            return array_key_exists($key, self::$aiSettingsOverride) ? self::$aiSettingsOverride[$key] : false;
        }

        if (!class_exists('\\erConfigClassLhConfig')) {
            return false;
        }

        try {
            return \erConfigClassLhConfig::getInstance()->getSetting('ai', $key, false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Returns true when `settings/settings.ini.php` allows the external `aimcp/mcp` endpoint for the
     * current (or given) IP/user. The built-in AI Help is gated separately by `ai.ai_help`.
     *
     * Rules:
     *  - `'mcp' => false` (default) -> denied.
     *  - `'mcp' => true` -> allowed for all.
     *  - Non-boolean IP/CIDR list and/or user IDs -> allowed when client IP or logged-in user ID matches.
     *
     * @param string|null $clientIp Optional client IP override.
     * @param int|null    $userId   Optional logged-in operator user ID override.
     *
     * @return bool
     */
    public static function isMcpEnabledInSettings($clientIp = null, $userId = null)
    {
        return self::getMcpSettingsStatus($clientIp, $userId)['allowed'];
    }

    /**
     * Returns structured status of `settings/settings.ini.php` `ai.mcp` for UI rendering.
     *
     * @param string|null $clientIp
     * @param int|null    $userId
     *
     * @return array{mode:string,ips:string[],user_ids:int[],allowed:bool,allowed_for_current_ip:bool,current_ip:string,current_user_id:int|null}
     */
    public static function getMcpSettingsStatus($clientIp = null, $userId = null)
    {
        return self::evaluateAccessSetting('mcp', $clientIp, $userId);
    }

    /**
     * Returns true when `settings/settings.ini.php` allows the built-in AI Help (`aimcp/help`,
     * `aimcp/ask`, `aimcp/testai`) for the current (or given) IP/user, independently of `ai.mcp`.
     *
     * Rules:
     *  - `'ai_help' => false` (default) -> denied.
     *  - `'ai_help' => true` -> allowed for all.
     *  - Non-boolean IP/CIDR list and/or user IDs -> allowed when client IP or logged-in user ID matches.
     *
     * @param string|null $clientIp Optional client IP override.
     * @param int|null    $userId   Optional logged-in operator user ID override.
     *
     * @return bool
     */
    public static function isAiHelpEnabledInSettings($clientIp = null, $userId = null)
    {
        return self::getAiHelpSettingsStatus($clientIp, $userId)['allowed'];
    }

    /**
     * Returns structured status of `settings/settings.ini.php` `ai.ai_help` for UI rendering.
     *
     * @param string|null $clientIp
     * @param int|null    $userId
     *
     * @return array{mode:string,ips:string[],user_ids:int[],allowed:bool,allowed_for_current_ip:bool,current_ip:string,current_user_id:int|null}
     */
    public static function getAiHelpSettingsStatus($clientIp = null, $userId = null)
    {
        return self::evaluateAccessSetting('ai_help', $clientIp, $userId);
    }

    /**
     * Returns true when `settings/settings.ini.php` allows the DB tools in the built-in AI Help for the
     * current (or given) IP/user. The external endpoint is gated by `ai.run_select_mcp` instead.
     *
     * Rules:
     *  - Requires `ai.ai_help` to be allowed for this request first.
     *  - `'run_select' => false` (default) -> denied.
     *  - `'run_select' => true` -> allowed for all.
     *  - Non-boolean IP/CIDR/wildcard/range and/or positive user ID(s) (int, comma-separated string,
     *    flat array, or `['ips' => ..., 'user_ids' => ...]`) -> allowed when client IP or logged-in user ID matches.
     *
     * @param string|null $clientIp Optional client IP override (defaults to `erLhcoreClassIPDetect::getIP()`).
     * @param int|null    $userId   Optional logged-in operator user ID override.
     *
     * @return bool
     */
    public static function isRunSelectAllowedInSettings($clientIp = null, $userId = null)
    {
        return self::getRunSelectSettingsStatus($clientIp, $userId)['allowed'];
    }

    /**
     * Returns structured status of `settings/settings.ini.php` `ai.run_select` for UI rendering.
     *
     * @param string|null $clientIp
     * @param int|null    $userId
     *
     * @return array{mode:string,ips:string[],user_ids:int[],allowed:bool,allowed_for_current_ip:bool,current_ip:string,current_user_id:int|null}
     */
    public static function getRunSelectSettingsStatus($clientIp = null, $userId = null)
    {
        $resolvedIp = self::resolveClientIp($clientIp);
        $resolvedUserId = self::resolveCurrentUserId($userId);

        if (!self::isAiHelpEnabledInSettings($resolvedIp, $resolvedUserId)) {
            return array(
                'mode' => 'disabled',
                'ips' => array(),
                'user_ids' => array(),
                'allowed' => false,
                'allowed_for_current_ip' => false,
                'current_ip' => $resolvedIp,
                'current_user_id' => $resolvedUserId,
            );
        }

        return self::evaluateAccessSetting('run_select', $resolvedIp, $resolvedUserId);
    }

    /**
     * Evaluates a boolean or IP/user-ID allowlist setting under `settings.ini.php` `ai.<key>`.
     *
     * @param string      $key
     * @param string|null $clientIp
     * @param int|null    $userId
     *
     * @return array{mode:string,ips:string[],user_ids:int[],allowed:bool,allowed_for_current_ip:bool,current_ip:string,current_user_id:int|null}
     */
    private static function evaluateAccessSetting($key, $clientIp = null, $userId = null)
    {
        $resolvedIp = self::resolveClientIp($clientIp);
        $resolvedUserId = self::resolveCurrentUserId($userId);
        $setting = self::getAiSetting($key);

        if (is_bool($setting)) {
            return array(
                'mode' => $setting ? 'all' : 'disabled',
                'ips' => array(),
                'user_ids' => array(),
                'allowed' => $setting,
                'allowed_for_current_ip' => $setting,
                'current_ip' => $resolvedIp,
                'current_user_id' => $resolvedUserId,
            );
        }

        $rule = self::parseAccessRule($setting);
        if (empty($rule['ips']) && empty($rule['user_ids'])) {
            return array(
                'mode' => 'disabled',
                'ips' => array(),
                'user_ids' => array(),
                'allowed' => false,
                'allowed_for_current_ip' => false,
                'current_ip' => $resolvedIp,
                'current_user_id' => $resolvedUserId,
            );
        }

        $ipMatched = false;
        if (!empty($rule['ips']) && $resolvedIp !== '' && filter_var($resolvedIp, FILTER_VALIDATE_IP) !== false) {
            $ipMatched = class_exists('\\erLhcoreClassIPDetect')
                ? \erLhcoreClassIPDetect::isIgnored($resolvedIp, $rule['ips'])
                : in_array($resolvedIp, $rule['ips'], true);
        }

        $userMatched = !empty($rule['user_ids'])
            && $resolvedUserId !== null
            && in_array($resolvedUserId, $rule['user_ids'], true);

        $allowed = $ipMatched || $userMatched;

        if (!empty($rule['ips']) && !empty($rule['user_ids'])) {
            $mode = 'ip_or_user';
        } elseif (!empty($rule['ips'])) {
            $mode = 'ip';
        } else {
            $mode = 'user';
        }

        return array(
            'mode' => $mode,
            'ips' => $rule['ips'],
            'user_ids' => $rule['user_ids'],
            'allowed' => $allowed,
            'allowed_for_current_ip' => $allowed,
            'current_ip' => $resolvedIp,
            'current_user_id' => $resolvedUserId,
        );
    }

    /**
     * Parses a non-boolean access rule into validated IPs and positive integer user IDs.
     *
     * Supported formats:
     *  - Positive int: `1`
     *  - Comma-separated string: `'127.0.0.1,192.168.1.0/24'`, `'1,5'`, `'1,127.0.0.1'`, `'user:1'`
     *  - Flat array: `[1, 5, '127.0.0.1']`
     *  - Associative array: `['ips' => ['127.0.0.1'], 'user_ids' => [1, 5]]` (or `'ip'` / `'user_id'`)
     *
     * @param mixed $setting
     *
     * @return array{ips:string[],user_ids:int[]}
     */
    public static function parseAccessRule($setting)
    {
        $ips = array();
        $userIds = array();

        if (is_int($setting)) {
            if ($setting > 0) {
                $userIds[] = $setting;
            }
            return array('ips' => $ips, 'user_ids' => $userIds);
        }

        if (is_string($setting)) {
            $items = trim($setting) === '' ? array() : explode(',', $setting);
            self::collectAccessRuleItems($items, $ips, $userIds);
        } elseif (is_array($setting)) {
            $hasGroupedKeys = false;
            foreach (array('ips', 'ip') as $ipKey) {
                if (array_key_exists($ipKey, $setting)) {
                    $hasGroupedKeys = true;
                    $val = $setting[$ipKey];
                    $items = is_string($val) ? (trim($val) === '' ? array() : explode(',', $val)) : (is_array($val) ? $val : array());
                    foreach ($items as $entry) {
                        if (is_string($entry)) {
                            $entry = trim($entry);
                            if ($entry !== '' && self::isValidIpEntry($entry)) {
                                $ips[] = $entry;
                            }
                        }
                    }
                }
            }
            foreach (array('user_ids', 'user_id') as $uidKey) {
                if (array_key_exists($uidKey, $setting)) {
                    $hasGroupedKeys = true;
                    $val = $setting[$uidKey];
                    $items = is_int($val)
                        ? array($val)
                        : (is_string($val) ? (trim($val) === '' ? array() : explode(',', $val)) : (is_array($val) ? $val : array()));
                    foreach ($items as $entry) {
                        $uid = self::parseUserIdEntry($entry);
                        if ($uid !== null) {
                            $userIds[] = $uid;
                        }
                    }
                }
            }

            if (!$hasGroupedKeys) {
                self::collectAccessRuleItems($setting, $ips, $userIds);
            }
        }

        return array(
            'ips' => array_values(array_unique($ips)),
            'user_ids' => array_values(array_unique($userIds)),
        );
    }

    /**
     * Parses a non-boolean config value into valid IP / CIDR / wildcard / range entries.
     *
     * @param mixed $setting
     *
     * @return string[]
     */
    public static function parseIpAllowlist($setting)
    {
        $parsed = self::parseAccessRule($setting);
        return $parsed['ips'];
    }

    /**
     * Classifies flat rule items into IP entries and positive integer user IDs.
     *
     * @param array<int|string, mixed> $items
     * @param string[]                 $ips
     * @param int[]                    $userIds
     *
     * @return void
     */
    private static function collectAccessRuleItems(array $items, array &$ips, array &$userIds)
    {
        foreach ($items as $entry) {
            if (is_int($entry)) {
                if ($entry > 0) {
                    $userIds[] = $entry;
                }
                continue;
            }
            if (!is_string($entry)) {
                continue;
            }
            $trimmed = trim($entry);
            if ($trimmed === '') {
                continue;
            }
            if (self::isValidIpEntry($trimmed)) {
                $ips[] = $trimmed;
                continue;
            }
            $uid = self::parseUserIdEntry($trimmed);
            if ($uid !== null) {
                $userIds[] = $uid;
            }
        }
    }

    /**
     * Parses a positive integer user ID (`1`, `'1'`, `'user:1'`, `'user_id:1'`). Returns null otherwise.
     *
     * @param mixed $entry
     *
     * @return int|null
     */
    private static function parseUserIdEntry($entry)
    {
        if (is_int($entry)) {
            return $entry > 0 ? $entry : null;
        }
        if (!is_string($entry)) {
            return null;
        }
        $trimmed = trim($entry);
        if (preg_match('/^(?:(?:user_id|user|uid)\s*:\s*)?([1-9][0-9]*)\z/i', $trimmed, $m)) {
            $id = (int)$m[1];
            return $id > 0 ? $id : null;
        }
        return null;
    }

    /**
     * Checks whether `$entry` is a valid IP address, CIDR, IPv4 netmask, IPv4 wildcard, or IPv4 range.
     *
     * @param string $entry
     *
     * @return bool
     */
    private static function isValidIpEntry($entry)
    {
        if (filter_var($entry, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (strpos($entry, '/') !== false) {
            $parts = explode('/', $entry, 2);
            $subnet = trim($parts[0]);
            $mask = trim($parts[1]);
            if ($subnet === '' || $mask === '') {
                return false;
            }
            if (strpos($mask, '.') !== false) {
                return filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                    && filter_var($mask, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            }
            if (!ctype_digit($mask)) {
                return false;
            }
            $prefix = (int)$mask;
            if (strpos($subnet, ':') !== false) {
                return filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                    && $prefix >= 0 && $prefix <= 128;
            }
            if (substr_count($subnet, '.') < 3) {
                $octets = explode('.', $subnet);
                foreach ($octets as $o) {
                    if ($o === '' || !ctype_digit($o) || (int)$o > 255) {
                        return false;
                    }
                }
                while (count($octets) < 4) {
                    $octets[] = '0';
                }
                $subnet = implode('.', $octets);
            }
            return filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                && $prefix >= 0 && $prefix <= 32;
        }

        if (strpos($entry, '*') !== false) {
            if (!preg_match('/^\d{1,3}(?:\.(?:\d{1,3}|\*)){3}\z/', $entry)) {
                return false;
            }
            $probe = str_replace('*', '0', $entry);
            return filter_var($probe, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        }

        if (strpos($entry, '-') !== false) {
            $parts = explode('-', $entry, 2);
            return filter_var(trim($parts[0]), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                && filter_var(trim($parts[1]), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        }

        return false;
    }

    /**
     * Resolves the client IP using `erLhcoreClassIPDetect::getIP()` when not explicitly provided.
     *
     * @param string|null $clientIp
     *
     * @return string
     */
    private static function resolveClientIp($clientIp = null)
    {
        if ($clientIp !== null) {
            return trim((string)$clientIp);
        }

        if (class_exists('\\erLhcoreClassIPDetect')) {
            return trim((string)\erLhcoreClassIPDetect::getIP());
        }

        return isset($_SERVER['REMOTE_ADDR']) ? trim((string)$_SERVER['REMOTE_ADDR']) : '';
    }

    /**
     * Resolves the currently logged-in operator user ID without starting a PHP session on token endpoints.
     *
     * @param int|null $userId
     *
     * @return int|null
     */
    private static function resolveCurrentUserId($userId = null)
    {
        if ($userId !== null) {
            $id = (int)$userId;
            return $id > 0 ? $id : null;
        }

        if (!empty($GLOBALS['LhUserInstance']) && $GLOBALS['LhUserInstance'] instanceof \erLhcoreClassUser) {
            if ($GLOBALS['LhUserInstance']->isLogged()) {
                $id = (int)$GLOBALS['LhUserInstance']->getUserID();
                return $id > 0 ? $id : null;
            }
        }

        return null;
    }

    /**
     * Enforces a session-level SQL execution timeout for both MySQL (`max_execution_time`, ms)
     * and MariaDB (`max_statement_time`, s) so no MCP tool query can run longer than `$seconds`.
     *
     * @param int $seconds
     *
     * @return void
     */
    public static function applyQueryTimeout($seconds = self::MAX_QUERY_TIMEOUT_SECONDS)
    {
        $seconds = max(1, (int)$seconds);
        $milliseconds = $seconds * 1000;

        try {
            $db = \ezcDbInstance::get();
        } catch (\Throwable $e) {
            return;
        }

        foreach (array(
            'SET SESSION max_execution_time=' . $milliseconds,
            'SET SESSION max_statement_time=' . $seconds,
            'SET SESSION innodb_lock_wait_timeout=' . $seconds,
        ) as $query) {
            try {
                $db->query($query);
            } catch (\Throwable $e) {
                // MySQL and MariaDB each understand only one of the timeout variables.
            }
        }
    }

    /**
     * Default instructions shared by the external MCP endpoint (`modules/lhaimcp/mcp.php`)
     * and the built-in AI Help assistant (`modules/lhaimcp/ask.php`).
     *
     * @return string
     */
    public static function defaultInstructions()
    {
        return 'Live Helper Chat administration tools. Use `get_user_id_by_email` to find an operator user ID '
            . 'by email, `get_user_id_by_username` to find it by username, '
            . '`get_department_id_by_name` to find a department ID by department name, '
            . '`get_url_permissions` to find what module/function a given back office URL requires, '
            . '`get_user_permissions` to see what a specific operator '
            . 'is allowed to do (including which departments he can access in read/write mode), '
            . '`explain_chat_access` to answer questions like "why user with id X cannot see/open/reply to chat Y", '
            . '`explain_mail_access` to answer questions like "why user with id X cannot see/open/reply to email Y", and '
            . '`check_user_object_access` to diagnose viewing, editing or downloading an object (department, user, chat, mail, chat file, mail file, ...). '
            . 'For chats nobody picked up use `explain_chat_auto_assign` ("would chat X be auto assigned?", '
            . '"why was example@example.com not auto assigned to chat X") and `get_department_auto_assign_settings` to inspect '
            . 'the auto assignment configuration of a department and its operators. '
            . 'For numbers use the read only, installation wide statistics tools: `count_chats` ("how many chats were there in the '
            . 'past 48 hours", counts per department/operator/status or per day; `period` accepts any relative duration such as `48h`, `72h`, `14d`, `2w`, `90min` as well as `today`, `yesterday`, `this_week`, `last_month`, `all`), `get_chat_statistics` (chat volume and message '
            . 'counters of a window), `get_chat_activity` (time series per hour/day/week/month/weekday) and `get_chat_performance` '
            . '(wait and response times). `get_last_chats` is the follow up - it answers "give me the last chat ids of this '
            . 'visitor" with at most five chats, each as a chat id and a date, ordered by chat id: newest first by default, '
            . 'oldest first with `sort` = `oldest`; it also returns a `list_url` which opens the back office chat list '
            . 'with the same filters and ordering, so the reported chats can be verified manually. They take the same raw `filters` map, the data '
            . 'tools also accept a `nick`, and `get_chat_filter_fields` lists the accepted operators, the filterable fields and '
            . 'the time window shorthands.';
    }

    /**
     * @param string      $name         Server name shown in the MCP client.
     * @param string|null $instructions Hints handed to the model during `initialize`.
     *
     * @return Server
     */
    public static function build($name, $instructions = null)
    {
        // Everything executed from here on serves the external endpoint, not the built-in AI Help.
        self::setMcpEndpointContext(true);

        $builder = Server::builder()
            ->setServerInfo($name, self::SERVER_VERSION)
            ->setDiscovery(__DIR__, array(self::TOOLS_DIR), array());

        // The read-only DB tools are `#[LocalTool]` (ignored by discovery) and are registered here
        // only when `ai.run_select_mcp` is `true` and `ai_allow_db_select` is enabled in MCP Setup.
        if (self::isDbToolsExposedOnMcp()) {
            foreach (\LiveHelperChat\Mcp\Tools\DatabaseTools::MCP_TOOLS as $toolName => $methodName) {
                // Named arguments: the positional order of `addTool()` differs between SDK revisions.
                // The input schema and description are generated from the method like discovered tools.
                $builder->addTool(
                    handler: array(\LiveHelperChat\Mcp\Tools\DatabaseTools::class, $methodName),
                    name: $toolName,
                    annotations: new ToolAnnotations(readOnlyHint: true)
                );
            }
        }

        if ($instructions !== null && $instructions !== '') {
            $builder->setInstructions($instructions);
        }

        // Sessions live in the `lh_mcp_session` table, created by the regular Live Helper Chat
        // database update - run it before using the endpoint, otherwise the handshake succeeds but
        // every following request is answered with "Session not found or has expired.".
        $builder->setSession(new DatabaseSessionStore());

        return $builder->build();
    }

    /**
     * Transport middleware.
     *
     * The SDK defaults are replaced on purpose:
     *  - `CorsMiddleware` sets no `Access-Control-Allow-Origin` by default, which would block the
     *    browser based MCP clients;
     *  - `DnsRebindingProtectionMiddleware` allows localhost only by default, which would reject
     *    every remote MCP host (ChatGPT, Claude, ...).
     *
     * Host validation is only added back when hosts are configured - Live Helper Chat normally sits
     * behind a web server which already validates the `Host` header.
     *
     * @param string[] $allowedOrigins
     * @param string[] $allowedHosts
     *
     * @return array
     */
    public static function middleware(array $allowedOrigins, array $allowedHosts)
    {
        $middleware = array(new CorsMiddleware(allowedOrigins: $allowedOrigins));

        if (!empty($allowedHosts)) {
            $middleware[] = new DnsRebindingProtectionMiddleware(allowedHosts: $allowedHosts);
        }

        return $middleware;
    }

    /**
     * Lists the tools the endpoint exposes, read from the `#[McpTool]` attributes of the classes in
     * `TOOLS_DIR` - the very same attributes `tools/list` is built from, so the list cannot drift
     * away from what a client really gets.
     *
     * The class and method are resolved by reflection and no tool is instantiated, so the catalog
     * also works when the SDK is not installed yet - the exact tool names are pinned in the
     * attribute arguments though, so without the SDK the method name is reported instead.
     *
     * Tools marked `#[LocalTool]` are only exposed on the endpoint when `isDbToolsExposedOnMcp()`;
     * pass `$includeLocal = true` to always list them (the built-in AI Help catalog).
     *
     * @param bool $includeLocal Include AI Help only `#[LocalTool]` tools.
     *
     * @return array<int,array{name:string,description:string,handler:string,local_only:bool}>
     */
    public static function tools($includeLocal = false)
    {
        $acceptedAttributes = ($includeLocal || self::isDbToolsExposedOnMcp())
            ? array(self::TOOL_ATTRIBUTE, self::LOCAL_TOOL_ATTRIBUTE)
            : array(self::TOOL_ATTRIBUTE);

        $tools = array();

        foreach ((array)glob(__DIR__ . '/' . self::TOOLS_DIR . '/*.php') as $file) {
            $class = self::classFromFile($file);

            if ($class === null) {
                continue;
            }

            if (!class_exists($class)) {
                // `classmap-authoritative` is enabled, so a class added since the last
                // `composer dump-autoload -o` is not autoloadable yet.
                require_once $file;
            }

            if (!class_exists($class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);

            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isStatic() || $method->getDeclaringClass()->getName() !== $reflection->getName()) {
                    continue;
                }

                $arguments = null;
                $localOnly = false;

                foreach ($method->getAttributes() as $attribute) {
                    if (!in_array($attribute->getName(), $acceptedAttributes, true)) {
                        continue;
                    }

                    $arguments = array();
                    $localOnly = $attribute->getName() === self::LOCAL_TOOL_ATTRIBUTE;

                    try {
                        $arguments = $attribute->getArguments();
                    } catch (\Throwable $e) {
                        // Reading the arguments instantiates them (`new ToolAnnotations(...)`), so
                        // this needs the SDK. Without it the name falls back to the method name.
                        $arguments = array();
                    }

                    break;
                }

                if ($arguments === null) {
                    continue;
                }

                $tools[] = array(
                    'name' => isset($arguments['name']) ? (string)$arguments['name'] : $method->getName(),
                    'description' => self::description($method),
                    'handler' => $reflection->getName() . '::' . $method->getName(),
                    'local_only' => $localOnly,
                );
            }
        }

        return $tools;
    }

    /**
     * Resolves the class declared in a tool file from its source, without loading the file.
     *
     * @param string $file
     *
     * @return string|null
     */
    private static function classFromFile($file)
    {
        $source = (string)file_get_contents($file);

        if (!preg_match('/^\s*namespace\s+([^;{]+)[;{]/m', $source, $namespace) ||
            !preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $class)) {
            return null;
        }

        return trim($namespace[1]) . '\\' . $class[1];
    }

    /**
     * Summary of a method docblock - what the SDK uses as the tool description.
     *
     * @param \ReflectionMethod $method
     *
     * @return string
     */
    private static function description(\ReflectionMethod $method)
    {
        $docblock = (string)$method->getDocComment();

        if ($docblock === '') {
            return '';
        }

        $summary = array();

        foreach (preg_split('/\R/', $docblock) as $line) {
            $line = trim((string)preg_replace('/^\s*\/?\*+\s?/', '', $line));

            if ($line === '') {
                if (empty($summary)) {
                    continue; // the `/**` opening and the empty line before `*/`
                }
                break;
            }

            if ($line[0] === '@') {
                break;
            }

            $summary[] = $line;
        }

        return trim((string)preg_replace('/\s+/', ' ', implode(' ', $summary)));
    }
}
