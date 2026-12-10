<?php

namespace LiveHelperChat\Mcp;

use LiveHelperChat\Mcp\Session\DatabaseSessionStore;
use Mcp\Server;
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
    const TOOL_ATTRIBUTE = 'Mcp\\Capability\\Attribute\\McpTool';

    /** Maximum SQL statement execution time (in seconds) for any MCP tool query. */
    const MAX_QUERY_TIMEOUT_SECONDS = 10;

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
            . '`check_user_object_access` to diagnose object editing (department, user, chat, mail, ...). '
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
        $builder = Server::builder()
            ->setServerInfo($name, self::SERVER_VERSION)
            ->setDiscovery(__DIR__, array(self::TOOLS_DIR), array());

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
     * @return array<int,array{name:string,description:string,handler:string}>
     */
    public static function tools()
    {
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

                foreach ($method->getAttributes() as $attribute) {
                    if ($attribute->getName() !== self::TOOL_ATTRIBUTE) {
                        continue;
                    }

                    $arguments = array();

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
