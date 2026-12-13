<?php

namespace LiveHelperChat\Mcp\Tools;

use LiveHelperChat\Mcp\Attribute\LocalTool;
use LiveHelperChat\Mcp\ServerFactory;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;

/**
 * Read-only structured query and schema discovery tools using Live Helper Chat's array filter
 * format and `ezcQuerySelect`.
 *
 * These tools are marked `#[LocalTool]` (not `#[McpTool]`), so SDK discovery ignores them. They are
 * available to the built-in AI Help assistant, and on the external `aimcp/mcp` endpoint only when
 * `ai.run_select_mcp` is `true` in settings.ini.php (registered explicitly by `ServerFactory::build()`).
 *
 * Raw SQL strings are never accepted. All table names are restricted to documented, non-sensitive
 * `lh_*` / `lhc_*` tables from `doc/update_db/db.json`, sensitive columns are blocked across all
 * query clauses and redacted on output, and `run_select` requires explicit opt-in (`ai_allow_db_select`).
 */
class DatabaseTools
{
    const DEFAULT_LIMIT = 50;
    const MAX_LIMIT = 200;
    const MAX_OFFSET = 10000;
    const MAX_COLUMNS = 50;
    const MAX_GROUP_COLUMNS = 10;
    const MAX_SORT_COLUMNS = 10;
    const MAX_JOINS = 5;
    const MAX_FILTERS = 30;
    const MAX_IN_VALUES = 200;
    const MAX_CELL_LENGTH = 2000;
    const MAX_RESPONSE_BYTES = 131072;

    /** Supported filter operators matching `erLhcoreClassdbTrait::getList()` / `getCount()`. */
    const FILTER_OPERATORS = array(
        'filter',
        'filterin',
        'filternot',
        'filternotin',
        'filterlt',
        'filterlte',
        'filtergt',
        'filtergte',
        'filterlike',
        'filternotlike',
        'filterlikeright',
    );

    /** `*fields` list-of-maps operators matching `erLhcoreClassdbTrait::getConditions()`. */
    const FIELDS_OPERATOR_MAP = array(
        'filterfields' => 'filter',
        'filterinfields' => 'filterin',
        'filterltfields' => 'filterlt',
        'filterltefields' => 'filterlte',
        'filtergtfields' => 'filtergt',
        'filtergtefields' => 'filtergte',
        'filternotfields' => 'filternot',
        'filterlikefields' => 'filterlike',
        'filternotlikefields' => 'filternotlike',
    );

    /** Supported join keys matching `erLhcoreClassdbTrait`. */
    const JOIN_OPERATORS = array(
        'leftjoin',
        'innerjoin',
    );

    /**
     * Tool name => method, registered on the external MCP endpoint by `ServerFactory::build()` only
     * when `ai.run_select_mcp` is `true` and `ai_allow_db_select` is enabled.
     */
    const MCP_TOOLS = array(
        'list_tables' => 'listTables',
        'get_table_schema' => 'getTableSchema',
        'run_select' => 'runSelect',
    );

    /** Supported query operations. */
    const OPERATIONS = array(
        'SELECT',
        'COUNT',
        'SUM',
        'AVG',
        'MIN',
        'MAX',
    );

    /** Tables holding credentials, tokens, sessions, or system secrets — never queryable via MCP. */
    const BLOCKED_TABLES = array(
        'lh_chat_config',
        'lh_forgotpasswordhash',
        'lh_users_session',
        'lh_users_remember',
        'lh_users_passkey',
        'lh_mcp_session',
        'lh_abstract_rest_api_key',
        'lh_abstract_rest_api_key_remote',
        'lhc_mailconv_oauth_ms',
        'lh_generic_bot_rest_api',
        'lh_notification_subscriber',
        'lh_notification_op_subscriber',
        'lh_chat_accept',
        'lh_incoming_webhook',
        'lh_audits',
        'lh_generic_bot_rest_api_cache',
    );

    /**
     * Exact sensitive column names blocked from all query clauses and redacted on output.
     *
     * Matched by name regardless of table, so unqualified references in joins are covered too.
     * `vid` (visitor cookie ID, `lh_chat_online_user`) and `last_sync_log` (`lhc_mailconv_mailbox`)
     * only exist in those tables in `doc/update_db/db.json`.
     */
    const SENSITIVE_COLUMNS = array(
        'password', 'password_smtp', 'session_id', 'api_key', 'token', 'device_token',
        'txttoken', 'txtrefreshtoken', 'txtidtoken', 'txtsessionkey', 'txtcodeverifier',
        'credential', 'credential_id', 'hash', 'params', 'configuration', 'secret',
        'auth_token', 'access_token', 'refresh_token', 'private_key', 'encryption_key',
        'vid', 'last_sync_log',
    );

    /** Substrings indicating a sensitive column name. */
    const SENSITIVE_COLUMN_PATTERNS = array(
        'password', 'secret', 'token', 'api_key', 'credential',
    );

    /** @var array{tables:array<string,array{note:string,columns:array<string,array<string,mixed>>}>,refs:array<string,array<int,array{from:string,to:string}>>}|null */
    private static $parsedSchema = null;

    /** @var bool|null Optional override for unit tests. */
    private static $dbSelectEnabledOverride = null;

    /**
     * Sets a test override for `isDbSelectEnabled()`. Pass `null` to clear.
     *
     * @param bool|null $enabled
     *
     * @return void
     */
    public static function setDbSelectEnabledOverride($enabled)
    {
        self::$dbSelectEnabledOverride = $enabled === null ? null : (bool)$enabled;
    }

    /**
     * Returns true when `settings/settings.ini.php` allows the DB tools in the current context:
     * `ai.run_select_mcp === true` on the external `aimcp/mcp` endpoint, `ai.run_select` (IP/user
     * allowlist) in the built-in AI Help.
     *
     * @return bool
     */
    public static function isAllowedBySettings()
    {
        return ServerFactory::isMcpEndpointContext()
            ? ServerFactory::isRunSelectMcpEnabled()
            : ServerFactory::isRunSelectAllowedInSettings();
    }

    /**
     * Returns true only when the settings allow the DB tools in the current context and an
     * administrator has explicitly enabled `ai_allow_db_select` in MCP Setup.
     *
     * @return bool
     */
    public static function isDbSelectEnabled()
    {
        if (self::$dbSelectEnabledOverride !== null) {
            return self::$dbSelectEnabledOverride;
        }

        if (!self::isAllowedBySettings()) {
            return false;
        }

        return self::isDbSelectFlagEnabled();
    }

    /**
     * Returns true when `ai_allow_db_select` is enabled in MCP Setup (ignores settings.ini.php).
     *
     * @return bool
     */
    public static function isDbSelectFlagEnabled()
    {
        if (!class_exists('\\erLhcoreClassModelChatConfig')) {
            return false;
        }

        try {
            $mcpOptions = \erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
            $data = (array)$mcpOptions->data;
            return !empty($data['ai_allow_db_select']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Throws unless the DB tools are allowed in the current context (see `isDbSelectEnabled()`).
     *
     * @return void
     */
    private static function assertDbToolsAllowed()
    {
        if (self::$dbSelectEnabledOverride === null && !self::isAllowedBySettings()) {
            throw new ToolCallException(ServerFactory::isMcpEndpointContext()
                ? 'Database tools are not enabled for the MCP endpoint. Set `ai.run_select_mcp` to true in settings/settings.ini.php.'
                : 'Database SELECT queries (`run_select`) are disabled or not allowed for this IP/user in settings/settings.ini.php.');
        }

        if (!self::isDbSelectEnabled()) {
            throw new ToolCallException('Database SELECT queries (`run_select`) are disabled. Enable them in MCP Setup (`aimcp/key`) first.');
        }
    }

    /**
     * Lists Live Helper Chat database tables and their summaries from `doc/update_db/db.json`. Pass an optional `search` keyword (e.g. "chat", "mailconv", "survey", "user", "department") to filter by table name or description. Use this before `get_table_schema` and `run_select`.
     */
    #[LocalTool(name: 'list_tables')]
    public function listTables(
        #[Schema(description: 'Optional case-insensitive keyword to filter table names and descriptions')]
        string $search = ''
    ): array {
        if (ServerFactory::isMcpEndpointContext()) {
            self::assertDbToolsAllowed();
        }

        $schema = self::loadSchema();
        $needle = strtolower(trim($search));
        $matches = array();

        foreach ($schema['tables'] as $tableName => $info) {
            if (in_array(strtolower($tableName), self::BLOCKED_TABLES, true)) {
                continue;
            }
            if ($needle !== '' &&
                strpos(strtolower($tableName), $needle) === false &&
                strpos(strtolower($info['note']), $needle) === false
            ) {
                continue;
            }
            $matches[] = array(
                'table' => $tableName,
                'summary' => $info['note'],
            );
        }

        return array(
            'search' => $search,
            'count' => count($matches),
            'tables' => $matches,
        );
    }

    /**
     * Returns structured JSON schema metadata (table note, non-sensitive columns with types/defaults/notes/enum constants, and foreign-key relations) from `doc/update_db/db.json` for one or more Live Helper Chat tables (comma-separated, up to 5 tables). Always call this before writing a `run_select` query so column names, status codes, and join keys are exact.
     */
    #[LocalTool(name: 'get_table_schema')]
    public function getTableSchema(
        #[Schema(description: 'Table name or comma-separated list of up to 5 lh_*/lhc_* table names (e.g. "lh_chat,lh_departament")')]
        string $tables
    ): array {
        if (ServerFactory::isMcpEndpointContext()) {
            self::assertDbToolsAllowed();
        }

        $schema = self::loadSchema();
        $requested = array();

        foreach (explode(',', $tables) as $part) {
            $name = trim($part);
            if ($name !== '') {
                $requested[] = self::validateTableName($name);
            }
        }

        $requested = array_values(array_unique($requested));
        if (empty($requested)) {
            throw new ToolCallException('Provide at least one lh_* or lhc_* table name.');
        }
        if (count($requested) > 5) {
            throw new ToolCallException('At most 5 tables can be requested per call.');
        }

        $found = array();
        $missing = array();

        foreach ($requested as $tableName) {
            if (!isset($schema['tables'][$tableName])) {
                $missing[] = $tableName;
                continue;
            }

            $columns = array();
            foreach ($schema['tables'][$tableName]['columns'] as $colName => $colMeta) {
                if (self::isSensitiveColumnName($colName)) {
                    continue;
                }
                $columns[$colName] = $colMeta;
            }

            $relations = array();
            if (isset($schema['refs'][$tableName])) {
                foreach ($schema['refs'][$tableName] as $rel) {
                    $fromTbl = strtolower(explode('.', $rel['from'])[0]);
                    $toTbl = strtolower(explode('.', $rel['to'])[0]);
                    if (in_array($fromTbl, self::BLOCKED_TABLES, true) || in_array($toTbl, self::BLOCKED_TABLES, true)) {
                        continue;
                    }
                    $relations[] = $rel;
                }
            }

            $found[$tableName] = array(
                'note' => $schema['tables'][$tableName]['note'],
                'columns' => $columns,
                'relations' => $relations,
            );
        }

        return array(
            'tables' => $found,
            'not_found' => $missing,
        );
    }

    /**
     * Loads and caches the structured database schema from `doc/update_db/db.json`.
     *
     * @return array{tables:array<string,array{note:string,columns:array<string,array<string,mixed>>}>,refs:array<string,array<int,array{from:string,to:string}>>}
     */
    public static function loadSchema()
    {
        if (self::$parsedSchema !== null) {
            return self::$parsedSchema;
        }

        $jsonPath = dirname(__DIR__, 5) . '/doc/update_db/db.json';
        if (!is_readable($jsonPath)) {
            throw new ToolCallException('Schema file doc/update_db/db.json was not found or is not readable.');
        }

        $cacheKey = 'aimcp_db_schema_v2_' . (int)@filemtime($jsonPath);
        if (class_exists('\\CSCacheAPC')) {
            try {
                $cached = \CSCacheAPC::getMem()->restore($cacheKey);
                if (is_array($cached) && isset($cached['tables'], $cached['refs'])) {
                    self::$parsedSchema = $cached;
                    return self::$parsedSchema;
                }
            } catch (\Throwable $e) {
                // Ignore cache errors and load from disk.
            }
        }

        $decoded = json_decode((string)file_get_contents($jsonPath), true);
        if (!is_array($decoded) || !isset($decoded['tables'], $decoded['refs'])) {
            throw new ToolCallException('Schema file doc/update_db/db.json is invalid.');
        }

        self::$parsedSchema = $decoded;

        if (class_exists('\\CSCacheAPC')) {
            try {
                \CSCacheAPC::getMem()->store($cacheKey, self::$parsedSchema, 3600);
            } catch (\Throwable $e) {
                // Ignore cache write errors.
            }
        }

        return self::$parsedSchema;
    }

    /**
     * Executes a read-only structured SELECT or aggregate (COUNT/SUM/AVG/MIN/MAX) query against Live Helper Chat (`lh_*` and `lhc_*`) tables using LHC PHP array filter syntax (no raw SQL). Requires `ai_allow_db_select` to be enabled in MCP Setup.
     */
    #[LocalTool(name: 'run_select')]
    public function runSelect(
        #[Schema(description: 'Target LHC table name (must be a non-sensitive lh_* or lhc_* table from db.json)')]
        string $table,
        #[Schema(type: 'array', description: 'List of columns or aggregates to select, e.g. ["id", "status", "COUNT(*) AS total"]. Empty selects all columns (default) or aggregate when operation != SELECT.')]
        array $columns = array(),
        #[Schema(description: 'LHC filter array: filter, filterin, filternot, filternotin, filterlt, filterlte, filtergt, filtergte, filterlike, filternotlike, filterlikeright, their *fields variants (filterfields, filterinfields, filterltfields, filterltefields, filtergtfields, filtergtefields, filternotfields, filterlikefields, filternotlikefields), plus optional leftjoin/innerjoin.')]
        array $filters = array(),
        #[Schema(description: 'Query operation: SELECT (default), COUNT, SUM, AVG, MIN, or MAX')]
        string $operation = 'SELECT',
        #[Schema(description: 'Target column for COUNT/SUM/AVG/MIN/MAX when operation is not SELECT')]
        string $field = '',
        #[Schema(type: 'array', description: 'GROUP BY column list, e.g. ["dep_id", "status"]')]
        array $group = array(),
        #[Schema(description: 'ORDER BY expression, e.g. "id DESC" or "lh_chat.time DESC"')]
        string $sort = '',
        #[Schema(description: 'Maximum rows to return (1-200, default 50)')]
        int $limit = self::DEFAULT_LIMIT,
        #[Schema(description: 'Row offset for pagination (0-10000, default 0)')]
        int $offset = 0
    ): array {
        self::assertDbToolsAllowed();

        $spec = self::normalizeQuerySpec(array(
            'table' => $table,
            'columns' => $columns,
            'filters' => $filters,
            'operation' => $operation,
            'field' => $field,
            'group' => $group,
            'sort' => $sort,
            'limit' => $limit,
            'offset' => $offset,
        ));

        ServerFactory::applyQueryTimeout(ServerFactory::MAX_QUERY_TIMEOUT_SECONDS);
        $db = \ezcDbInstance::get();

        $q = self::buildSelectQuery($db, $spec);

        $inReadOnlyTx = false;
        try {
            try {
                $db->query('START TRANSACTION READ ONLY');
                $inReadOnlyTx = true;
            } catch (\Throwable $e) {
                // Fallback if the driver/engine does not support READ ONLY transactions.
            }

            $stmt = $q->prepare();
            $stmt->execute();

            if ($spec['operation'] !== 'SELECT' && empty($spec['group']) && empty($spec['columns'])) {
                $value = $stmt->fetchColumn();
                $stmt->closeCursor();

                return array(
                    'table' => $spec['table'],
                    'operation' => $spec['operation'],
                    'value' => is_numeric($value) ? ($value + 0) : $value,
                );
            }

            $rows = array();
            $truncated = false;
            $totalBytes = 0;

            while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                if (count($rows) >= $spec['limit']) {
                    $truncated = true;
                    break;
                }
                $sanitizedRow = self::sanitizeRow($row);
                $rowBytes = strlen((string)json_encode($sanitizedRow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
                if (!empty($rows) && ($totalBytes + $rowBytes) > self::MAX_RESPONSE_BYTES) {
                    $truncated = true;
                    break;
                }
                $totalBytes += $rowBytes;
                $rows[] = $sanitizedRow;
            }
            $stmt->closeCursor();

            return array(
                'table' => $spec['table'],
                'operation' => $spec['operation'],
                'row_count' => count($rows),
                'truncated' => $truncated,
                'limit' => $spec['limit'],
                'offset' => $spec['offset'],
                'rows' => $rows,
            );
        } catch (ToolCallException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ToolCallException(self::sanitizeDbError($e->getMessage()));
        } finally {
            if ($inReadOnlyTx) {
                try {
                    $db->query('ROLLBACK');
                } catch (\Throwable $e) {
                    // Ignore cleanup error.
                }
            }
        }
    }

    /**
     * Validates and normalizes the structured query specification.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public static function normalizeQuerySpec(array $input)
    {
        $table = self::validateTableName(isset($input['table']) ? (string)$input['table'] : '');

        $operation = strtoupper(trim(isset($input['operation']) ? (string)$input['operation'] : 'SELECT'));
        if ($operation === '') {
            $operation = 'SELECT';
        }
        if (!in_array($operation, self::OPERATIONS, true)) {
            throw new ToolCallException('Unsupported operation `' . $operation . '`. Allowed: ' . implode(', ', self::OPERATIONS) . '.');
        }

        $rawFilters = isset($input['filters']) && is_array($input['filters']) ? $input['filters'] : array();

        // Parse joins first so all column references can be validated against FROM + JOIN tables.
        $pendingJoins = array();
        $allowedTables = array($table);
        foreach ($rawFilters as $op => $opVal) {
            $opKey = (string)$op;
            if (!in_array($opKey, self::JOIN_OPERATORS, true)) {
                continue;
            }
            if (!is_array($opVal)) {
                throw new ToolCallException('`' . $opKey . '` must be an associative map of {table: [left_col, right_col]}.');
            }
            foreach ($opVal as $joinTable => $joinOn) {
                if (count($pendingJoins) >= self::MAX_JOINS) {
                    throw new ToolCallException('At most ' . self::MAX_JOINS . ' joins are allowed per query.');
                }
                $validJoinTable = self::validateTableName((string)$joinTable);
                if (!is_array($joinOn) || count($joinOn) !== 2) {
                    throw new ToolCallException('Join condition for `' . $validJoinTable . '` must be [left_column, right_column].');
                }
                $pendingJoins[] = array(
                    'type' => $opKey,
                    'table' => $validJoinTable,
                    'left_raw' => (string)$joinOn[0],
                    'right_raw' => (string)$joinOn[1],
                );
                if (!in_array($validJoinTable, $allowedTables, true)) {
                    $allowedTables[] = $validJoinTable;
                }
            }
        }

        $joins = array();
        foreach ($pendingJoins as $pendingJoin) {
            $leftCol = self::validateColumnRef($pendingJoin['left_raw']);
            $rightCol = self::validateColumnRef($pendingJoin['right_raw']);
            self::assertNotSensitiveColumn($leftCol);
            self::assertNotSensitiveColumn($rightCol);
            self::assertColumnExistsInTables($leftCol, $allowedTables);
            self::assertColumnExistsInTables($rightCol, $allowedTables);

            $joins[] = array(
                'type' => $pendingJoin['type'],
                'table' => $pendingJoin['table'],
                'left' => $leftCol,
                'right' => $rightCol,
            );
        }

        $field = trim(isset($input['field']) ? (string)$input['field'] : '');
        if ($field !== '') {
            $field = self::validateColumnRef($field);
            self::assertNotSensitiveColumn($field);
            self::assertColumnExistsInTables($field, $allowedTables);
        } elseif ($operation !== 'SELECT' && $operation !== 'COUNT') {
            if (!self::tableHasColumn($table, 'id') || self::isSensitiveColumnName('id')) {
                throw new ToolCallException('Operation `' . $operation . '` requires a `field` column for table `' . $table . '`.');
            }
        }

        $columns = array();
        $selectAliases = array();
        $rawColumns = isset($input['columns']) ? $input['columns'] : array();
        if (is_string($rawColumns)) {
            $rawColumns = trim($rawColumns) === '' ? array() : explode(',', $rawColumns);
        }
        if (is_array($rawColumns)) {
            foreach ($rawColumns as $colKey => $colVal) {
                // Support both list ["id", "email"] and projection map {"id": 1, "email": 1}.
                if (is_string($colKey) && ($colVal === 1 || $colVal === true || $colVal === '1')) {
                    $rawExpr = $colKey;
                } elseif (is_string($colKey) && ($colVal === 0 || $colVal === false || $colVal === '0')) {
                    continue;
                } else {
                    $rawExpr = (string)$colVal;
                }

                if (count($columns) >= self::MAX_COLUMNS) {
                    throw new ToolCallException('At most ' . self::MAX_COLUMNS . ' columns are allowed per query.');
                }

                $validExpr = self::validateSelectExpression($rawExpr, $allowedTables);
                $columns[] = $validExpr;

                $alias = self::extractSelectAlias($validExpr);
                if ($alias !== null) {
                    $selectAliases[] = strtolower($alias);
                }
            }
        }

        // Allow group/sort/limit/offset inside $filters too for convenience with LHC getList() style.
        $rawGroup = isset($input['group']) && !empty($input['group'])
            ? $input['group']
            : (isset($rawFilters['group']) ? $rawFilters['group'] : array());
        $group = self::normalizeGroup($rawGroup, $allowedTables, $selectAliases);

        $rawSort = isset($input['sort']) && trim((string)$input['sort']) !== ''
            ? (string)$input['sort']
            : (isset($rawFilters['sort']) ? (string)$rawFilters['sort'] : '');
        $sort = self::normalizeSort($rawSort, $allowedTables, $selectAliases);

        $limit = isset($rawFilters['limit']) && is_numeric($rawFilters['limit'])
            ? (int)$rawFilters['limit']
            : (isset($input['limit']) ? (int)$input['limit'] : self::DEFAULT_LIMIT);
        $limit = max(1, min(self::MAX_LIMIT, $limit));

        $offset = isset($rawFilters['offset']) && is_numeric($rawFilters['offset'])
            ? (int)$rawFilters['offset']
            : (isset($input['offset']) ? (int)$input['offset'] : 0);
        $offset = max(0, min(self::MAX_OFFSET, $offset));

        $filters = array();

        foreach ($rawFilters as $op => $opVal) {
            $opKey = (string)$op;
            if (in_array($opKey, array('group', 'sort', 'limit', 'offset'), true) || in_array($opKey, self::JOIN_OPERATORS, true)) {
                continue;
            }
            if (isset(self::FIELDS_OPERATOR_MAP[$opKey])) {
                if (!is_array($opVal)) {
                    throw new ToolCallException('Filter `' . $opKey . '` must be a list of {column: value} maps.');
                }
                $baseOp = self::FIELDS_OPERATOR_MAP[$opKey];
                foreach ($opVal as $combination) {
                    if (!is_array($combination)) {
                        throw new ToolCallException('Each item in `' . $opKey . '` must be an object mapping column names to values.');
                    }
                    foreach ($combination as $col => $val) {
                        if (count($filters) >= self::MAX_FILTERS) {
                            throw new ToolCallException('At most ' . self::MAX_FILTERS . ' filter conditions are allowed per query.');
                        }
                        $filters[] = self::buildFilterEntry($baseOp, (string)$col, $val, $allowedTables);
                    }
                }
                continue;
            }
            if (!in_array($opKey, self::FILTER_OPERATORS, true)) {
                throw new ToolCallException('Unsupported filter key `' . $opKey . '`. Allowed: ' . implode(', ', array_merge(self::FILTER_OPERATORS, array_keys(self::FIELDS_OPERATOR_MAP), self::JOIN_OPERATORS)) . '.');
            }
            if (!is_array($opVal)) {
                throw new ToolCallException('Filter `' . $opKey . '` must be an object mapping column names to values.');
            }

            foreach ($opVal as $col => $val) {
                if (count($filters) >= self::MAX_FILTERS) {
                    throw new ToolCallException('At most ' . self::MAX_FILTERS . ' filter conditions are allowed per query.');
                }
                $filters[] = self::buildFilterEntry($opKey, (string)$col, $val, $allowedTables);
            }
        }

        return array(
            'table' => $table,
            'columns' => $columns,
            'filters' => $filters,
            'joins' => $joins,
            'operation' => $operation,
            'field' => $field,
            'group' => $group,
            'sort' => $sort,
            'limit' => $limit,
            'offset' => $offset,
        );
    }

    /**
     * Builds an `ezcQuerySelect` object from a normalized query specification.
     *
     * @param \ezcDbHandler        $db
     * @param array<string, mixed> $spec
     *
     * @return \ezcQuerySelect
     */
    public static function buildSelectQuery($db, array $spec)
    {
        $q = $db->createSelectQuery();

        if (!empty($spec['columns'])) {
            $q->select(array_map(array(__CLASS__, 'quoteSelectExpression'), $spec['columns']));
        } elseif ($spec['operation'] !== 'SELECT') {
            $target = $spec['field'] !== ''
                ? self::quoteColumnRef($spec['field'])
                : ($spec['operation'] === 'COUNT' ? '*' : self::quoteColumnRef($spec['table'] . '.id'));
            $q->select($spec['operation'] . '(' . $target . ')');
        } else {
            $quotedTable = self::quoteIdentifier($spec['table']);
            $safeColumns = self::getSafeTableColumns($spec['table']);
            $q->select(array_map(function ($colName) use ($quotedTable) {
                return $quotedTable . '.' . self::quoteIdentifier($colName);
            }, $safeColumns));
        }

        $q->from(self::quoteIdentifier($spec['table']));

        foreach ($spec['joins'] as $join) {
            $joinTable = self::quoteIdentifier($join['table']);
            $joinCond = $q->expr->eq(self::quoteColumnRef($join['left']), self::quoteColumnRef($join['right']));
            if ($join['type'] === 'leftjoin') {
                $q->leftJoin($joinTable, $joinCond);
            } else {
                $q->innerJoin($joinTable, $joinCond);
            }
        }

        $conditions = array();
        foreach ($spec['filters'] as $entry) {
            $op = $entry['op'];
            $col = self::quoteColumnRef($entry['col']);
            $val = $entry['val'];

            switch ($op) {
                case 'filter':
                    if (is_array($val)) {
                        if (!empty($val)) {
                            $conditions[] = $q->expr->in($col, $val);
                        }
                    } elseif ($val === null) {
                        $conditions[] = $q->expr->isNull($col);
                    } else {
                        $conditions[] = $q->expr->eq($col, $q->bindValue($val));
                    }
                    break;

                case 'filterin':
                    if (!empty($val)) {
                        $conditions[] = $q->expr->in($col, $val);
                    }
                    break;

                case 'filternot':
                    if (is_array($val)) {
                        if (!empty($val)) {
                            $conditions[] = $q->expr->not($q->expr->in($col, $val));
                        }
                    } elseif ($val === null) {
                        $conditions[] = $q->expr->not($q->expr->isNull($col));
                    } else {
                        $conditions[] = $q->expr->neq($col, $q->bindValue($val));
                    }
                    break;

                case 'filternotin':
                    if (!empty($val)) {
                        $conditions[] = $q->expr->not($q->expr->in($col, $val));
                    }
                    break;

                case 'filterlt':
                    $conditions[] = $q->expr->lt($col, $q->bindValue($val));
                    break;

                case 'filterlte':
                    $conditions[] = $q->expr->lte($col, $q->bindValue($val));
                    break;

                case 'filtergt':
                    $conditions[] = $q->expr->gt($col, $q->bindValue($val));
                    break;

                case 'filtergte':
                    $conditions[] = $q->expr->gte($col, $q->bindValue($val));
                    break;

                case 'filterlike':
                    $conditions[] = $q->expr->like($col, $q->bindValue('%' . (string)$val . '%'));
                    break;

                case 'filternotlike':
                    $conditions[] = $q->expr->not($q->expr->like($col, $q->bindValue('%' . (string)$val . '%')));
                    break;

                case 'filterlikeright':
                    $conditions[] = $q->expr->like($col, $q->bindValue((string)$val . '%'));
                    break;
            }
        }

        if (!empty($conditions)) {
            $q->where($conditions);
        }

        if (!empty($spec['group'])) {
            $q->groupBy(implode(', ', array_map(array(__CLASS__, 'quoteColumnRef'), $spec['group'])));
        }

        if ($spec['sort'] !== '') {
            $q->orderBy(self::quoteSortExpression($spec['sort']));
        }

        if ($spec['operation'] === 'SELECT' || !empty($spec['group']) || !empty($spec['columns'])) {
            $q->limit($spec['limit'], $spec['offset']);
        }

        return $q;
    }

    /**
     * Validates that `$table` is a known, non-blocked `lh_*` or `lhc_*` table from `doc/update_db/db.json`.
     *
     * @param string $table
     *
     * @return string
     */
    public static function validateTableName($table)
    {
        $table = trim((string)$table);
        if (!preg_match('/^lhc?_[a-z0-9_]+\z/i', $table)) {
            throw new ToolCallException('Invalid table `' . $table . '`. Only lh_* and lhc_* tables are allowed.');
        }

        $lower = strtolower($table);
        if (in_array($lower, self::BLOCKED_TABLES, true)) {
            throw new ToolCallException('Table `' . $table . '` is restricted for security reasons and cannot be queried.');
        }

        $schema = self::loadSchema();
        if (!isset($schema['tables'][$table])) {
            throw new ToolCallException('Unknown table `' . $table . '`. Use `list_tables` to see queryable Live Helper Chat tables.');
        }

        return $table;
    }

    /**
     * Validates a column reference (`col` or `lh_table.col`).
     *
     * @param string $col
     *
     * @return string
     */
    public static function validateColumnRef($col)
    {
        $col = trim((string)$col);
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*\z/', $col)) {
            return $col;
        }
        if (preg_match('/^(lhc?_[a-z0-9_]+)\.([a-zA-Z_][a-zA-Z0-9_]*)\z/i', $col, $m)) {
            self::validateTableName($m[1]);
            return $col;
        }
        throw new ToolCallException('Invalid column reference `' . $col . '`.');
    }

    /**
     * Validates a SELECT column or safe aggregate expression (`COUNT(*) AS total`, `lh_chat.id`, etc.),
     * blocks any sensitive column regardless of aliasing or aggregation, and enforces schema membership
     * when `$allowedTables` is provided.
     *
     * @param string        $expr
     * @param string[]|null $allowedTables
     *
     * @return string
     */
    public static function validateSelectExpression($expr, $allowedTables = null)
    {
        $expr = trim((string)$expr);
        if ($expr === '') {
            throw new ToolCallException('Empty column expression is not allowed.');
        }

        // Plain column or table.column with optional AS alias
        if (preg_match('/^((?:lhc?_[a-z0-9_]+\.)?[a-zA-Z_][a-zA-Z0-9_]*)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?\z/i', $expr, $m)) {
            self::validateColumnRef($m[1]);
            self::assertNotSensitiveColumn($m[1]);
            if (is_array($allowedTables)) {
                self::assertColumnExistsInTables($m[1], $allowedTables);
            }
            return isset($m[2]) && $m[2] !== '' ? ($m[1] . ' AS ' . $m[2]) : $m[1];
        }

        // Safe aggregate: COUNT(*), COUNT(DISTINCT col), SUM/AVG/MIN/MAX(col) with optional AS alias
        if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\(\s*(\*|(?:DISTINCT\s+)?(?:lhc?_[a-z0-9_]+\.)?[a-zA-Z_][a-zA-Z0-9_]*)\s*\)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?\z/i', $expr, $m)) {
            $func = strtoupper($m[1]);
            $arg = preg_replace('/\s+/', ' ', trim($m[2]));
            if ($arg === '*') {
                if ($func !== 'COUNT') {
                    throw new ToolCallException('Wildcard `*` is only allowed with COUNT(*).');
                }
            } else {
                $colPart = (string)preg_replace('/^DISTINCT\s+/i', '', $arg);
                self::validateColumnRef($colPart);
                self::assertNotSensitiveColumn($colPart);
                if (is_array($allowedTables)) {
                    self::assertColumnExistsInTables($colPart, $allowedTables);
                }
            }
            $out = $func . '(' . $arg . ')';
            if (isset($m[3]) && $m[3] !== '') {
                $out .= ' AS ' . $m[3];
            }
            return $out;
        }

        throw new ToolCallException('Unsafe or invalid SELECT column expression `' . $expr . '`.');
    }

    /**
     * Returns all non-sensitive column names for `$table` from `doc/update_db/db.json`.
     *
     * @param string $table
     *
     * @return string[]
     */
    public static function getSafeTableColumns($table)
    {
        $schema = self::loadSchema();
        if (!isset($schema['tables'][$table]['columns'])) {
            throw new ToolCallException('Unknown table `' . $table . '`.');
        }

        $safe = array();
        foreach (array_keys($schema['tables'][$table]['columns']) as $colName) {
            if (!self::isSensitiveColumnName($colName)) {
                $safe[] = (string)$colName;
            }
        }

        if (empty($safe)) {
            throw new ToolCallException('Table `' . $table . '` has no queryable non-sensitive columns.');
        }

        return $safe;
    }

    /**
     * Checks whether `$table` defines `$column` in `doc/update_db/db.json` (case-insensitive).
     *
     * @param string $table
     * @param string $column
     *
     * @return bool
     */
    private static function tableHasColumn($table, $column)
    {
        $schema = self::loadSchema();
        if (!isset($schema['tables'][$table]['columns'])) {
            return false;
        }
        $cols = $schema['tables'][$table]['columns'];
        if (isset($cols[$column])) {
            return true;
        }
        $lower = strtolower($column);
        foreach (array_keys($cols) as $existing) {
            if (strtolower((string)$existing) === $lower) {
                return true;
            }
        }
        return false;
    }

    /**
     * Verifies that `$colRef` belongs to one of `$allowedTables` and exists in `doc/update_db/db.json`.
     *
     * @param string   $colRef
     * @param string[] $allowedTables
     *
     * @return void
     */
    private static function assertColumnExistsInTables($colRef, array $allowedTables)
    {
        if (strpos($colRef, '.') !== false) {
            list($tbl, $col) = explode('.', $colRef, 2);
            if (!in_array($tbl, $allowedTables, true)) {
                throw new ToolCallException('Table `' . $tbl . '` in `' . $colRef . '` is not in FROM or JOIN clauses.');
            }
            if (!self::tableHasColumn($tbl, $col)) {
                throw new ToolCallException('Unknown column `' . $colRef . '`. Use `get_table_schema` to verify column names.');
            }
            return;
        }

        foreach ($allowedTables as $tbl) {
            if (self::tableHasColumn($tbl, $colRef)) {
                return;
            }
        }

        throw new ToolCallException('Unknown column `' . $colRef . '` for table `' . $allowedTables[0] . '`. Use `get_table_schema` to verify column names.');
    }

    /**
     * Extracts the `AS <alias>` identifier from a validated SELECT expression, if present.
     *
     * @param string $expr
     *
     * @return string|null
     */
    private static function extractSelectAlias($expr)
    {
        if (preg_match('/\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*)\z/i', $expr, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * Backtick-quotes a single validated SQL identifier.
     *
     * @param string $identifier
     *
     * @return string
     */
    private static function quoteIdentifier($identifier)
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*\z/', $identifier)) {
            throw new ToolCallException('Invalid SQL identifier `' . $identifier . '`.');
        }
        return '`' . $identifier . '`';
    }

    /**
     * Backtick-quotes a validated column reference (`col` or `table.col`).
     *
     * @param string $colRef
     *
     * @return string
     */
    private static function quoteColumnRef($colRef)
    {
        if (strpos($colRef, '.') !== false) {
            list($tbl, $col) = explode('.', $colRef, 2);
            return self::quoteIdentifier($tbl) . '.' . self::quoteIdentifier($col);
        }
        return self::quoteIdentifier($colRef);
    }

    /**
     * Backtick-quotes all identifiers and aliases in a validated SELECT expression.
     *
     * @param string $expr
     *
     * @return string
     */
    private static function quoteSelectExpression($expr)
    {
        if (preg_match('/^((?:lhc?_[a-z0-9_]+\.)?[a-zA-Z_][a-zA-Z0-9_]*)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?\z/i', $expr, $m)) {
            $out = self::quoteColumnRef($m[1]);
            if (isset($m[2]) && $m[2] !== '') {
                $out .= ' AS ' . self::quoteIdentifier($m[2]);
            }
            return $out;
        }

        if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\(\s*(\*|(?:DISTINCT\s+)?(?:lhc?_[a-z0-9_]+\.)?[a-zA-Z_][a-zA-Z0-9_]*)\s*\)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?\z/i', $expr, $m)) {
            $func = strtoupper($m[1]);
            $arg = preg_replace('/\s+/', ' ', trim($m[2]));
            if ($arg === '*') {
                if ($func !== 'COUNT') {
                    throw new ToolCallException('Wildcard `*` is only allowed with COUNT(*).');
                }
                $quotedArg = '*';
            } elseif (preg_match('/^DISTINCT\s+(.+)\z/i', $arg, $dm)) {
                $quotedArg = 'DISTINCT ' . self::quoteColumnRef($dm[1]);
            } else {
                $quotedArg = self::quoteColumnRef($arg);
            }

            $out = $func . '(' . $quotedArg . ')';
            if (isset($m[3]) && $m[3] !== '') {
                $out .= ' AS ' . self::quoteIdentifier($m[3]);
            }
            return $out;
        }

        throw new ToolCallException('Unsafe or invalid SELECT column expression `' . $expr . '`.');
    }

    /**
     * Backtick-quotes each column/alias in a validated ORDER BY string.
     *
     * @param string $sort
     *
     * @return string
     */
    private static function quoteSortExpression($sort)
    {
        $parts = array();
        foreach (explode(',', $sort) as $segment) {
            $segment = trim($segment);
            if (!preg_match('/^((?:lhc?_[a-z0-9_]+\.)?[a-zA-Z_][a-zA-Z0-9_]*)(?:\s+(ASC|DESC))?\z/i', $segment, $m)) {
                throw new ToolCallException('Invalid sort expression `' . $segment . '`.');
            }
            $dir = isset($m[2]) && $m[2] !== '' ? (' ' . strtoupper($m[2])) : '';
            $parts[] = self::quoteColumnRef($m[1]) . $dir;
        }
        return implode(', ', $parts);
    }

    /**
     * @param mixed    $rawGroup
     * @param string[] $allowedTables
     * @param string[] $selectAliases
     *
     * @return string[]
     */
    private static function normalizeGroup($rawGroup, array $allowedTables = array(), array $selectAliases = array())
    {
        if (is_string($rawGroup)) {
            $rawGroup = trim($rawGroup) === '' ? array() : explode(',', $rawGroup);
        }
        if (!is_array($rawGroup)) {
            throw new ToolCallException('`group` must be a string or array of column names.');
        }

        $out = array();
        foreach ($rawGroup as $item) {
            $item = trim((string)$item);
            if ($item !== '') {
                if (count($out) >= self::MAX_GROUP_COLUMNS) {
                    throw new ToolCallException('At most ' . self::MAX_GROUP_COLUMNS . ' GROUP BY columns are allowed per query.');
                }
                $validCol = self::validateColumnRef($item);
                self::assertNotSensitiveColumn($validCol);
                if (!empty($allowedTables)) {
                    $isDeclaredAlias = strpos($validCol, '.') === false && in_array(strtolower($validCol), $selectAliases, true);
                    if (!$isDeclaredAlias) {
                        self::assertColumnExistsInTables($validCol, $allowedTables);
                    }
                }
                $out[] = $validCol;
            }
        }
        return $out;
    }

    /**
     * @param string   $rawSort
     * @param string[] $allowedTables
     * @param string[] $selectAliases
     *
     * @return string
     */
    private static function normalizeSort($rawSort, array $allowedTables = array(), array $selectAliases = array())
    {
        $rawSort = trim((string)$rawSort);
        if ($rawSort === '') {
            return '';
        }

        $parts = array();
        foreach (explode(',', $rawSort) as $segment) {
            $segment = trim($segment);
            if (count($parts) >= self::MAX_SORT_COLUMNS) {
                throw new ToolCallException('At most ' . self::MAX_SORT_COLUMNS . ' ORDER BY expressions are allowed per query.');
            }
            if (!preg_match('/^((?:lhc?_[a-z0-9_]+\.)?[a-zA-Z_][a-zA-Z0-9_]*)(?:\s+(ASC|DESC))?\z/i', $segment, $m)) {
                throw new ToolCallException('Invalid sort expression `' . $segment . '`.');
            }
            self::validateColumnRef($m[1]);
            self::assertNotSensitiveColumn($m[1]);
            if (!empty($allowedTables)) {
                $isDeclaredAlias = strpos($m[1], '.') === false && in_array(strtolower($m[1]), $selectAliases, true);
                if (!$isDeclaredAlias) {
                    self::assertColumnExistsInTables($m[1], $allowedTables);
                }
            }
            $dir = isset($m[2]) && $m[2] !== '' ? (' ' . strtoupper($m[2])) : '';
            $parts[] = $m[1] . $dir;
        }

        return implode(', ', $parts);
    }

    /**
     * Validates a single filter entry, enforces scalar-only list items and list caps for IN/NOT IN.
     *
     * @param string   $op
     * @param string   $col
     * @param mixed    $val
     * @param string[] $allowedTables
     *
     * @return array{op:string,col:string,val:mixed}
     */
    private static function buildFilterEntry($op, $col, $val, array $allowedTables = array())
    {
        $validCol = self::validateColumnRef($col);
        self::assertNotSensitiveColumn($validCol);
        if (!empty($allowedTables)) {
            self::assertColumnExistsInTables($validCol, $allowedTables);
        }

        $isListOp = in_array($op, array('filterin', 'filternotin'), true);
        if ($isListOp && !is_array($val)) {
            $val = array($val);
        }

        if (is_array($val)) {
            if (!in_array($op, array('filter', 'filterin', 'filternot', 'filternotin'), true)) {
                throw new ToolCallException('Filter `' . $op . '` requires a scalar value for `' . $validCol . '`.');
            }
            if (count($val) > self::MAX_IN_VALUES) {
                throw new ToolCallException('Filter `' . $op . '` on `' . $validCol . '` exceeds maximum of ' . self::MAX_IN_VALUES . ' values.');
            }
            $cleanList = array();
            foreach ($val as $item) {
                if ((!is_int($item) && !is_float($item) && !is_string($item)) || (is_float($item) && !is_finite($item))) {
                    throw new ToolCallException('List filter values for `' . $validCol . '` must be finite scalar strings or numbers.');
                }
                $cleanList[] = $item;
            }
            $val = $cleanList;
        } elseif ($val !== null && (!is_scalar($val) || (is_float($val) && !is_finite($val)))) {
            throw new ToolCallException('Filter value for `' . $validCol . '` must be a finite scalar.');
        }

        return array(
            'op' => $op,
            'col' => $validCol,
            'val' => $val,
        );
    }

    /**
     * Returns true if a bare column name matches the sensitive allow/pattern denylist.
     *
     * @param string $colName
     *
     * @return bool
     */
    public static function isSensitiveColumnName($colName)
    {
        $lower = strtolower(trim((string)$colName));
        if (in_array($lower, self::SENSITIVE_COLUMNS, true)) {
            return true;
        }
        foreach (self::SENSITIVE_COLUMN_PATTERNS as $pattern) {
            if (strpos($lower, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $colRef
     *
     * @return void
     */
    private static function assertNotSensitiveColumn($colRef)
    {
        $parts = explode('.', $colRef);
        $colName = strtolower(end($parts));
        if (self::isSensitiveColumnName($colName)) {
            throw new ToolCallException('Accessing sensitive column `' . $colName . '` is not allowed.');
        }
    }

    /**
     * Redacts sensitive columns and truncates oversized cell payloads.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function sanitizeRow(array $row)
    {
        foreach ($row as $key => $value) {
            if (self::isSensitiveColumnName((string)$key)) {
                $row[$key] = '[REDACTED]';
                continue;
            }
            if (is_string($value) && strlen($value) > self::MAX_CELL_LENGTH) {
                $row[$key] = mb_substr($value, 0, self::MAX_CELL_LENGTH) . '... [truncated]';
            }
        }
        return $row;
    }

    /**
     * Strips database/schema names from PDO error messages before returning to the model.
     *
     * @param string $message
     *
     * @return string
     */
    private static function sanitizeDbError($message)
    {
        $clean = preg_replace("/'[a-zA-Z0-9_]+\\.([a-zA-Z0-9_]+)'/", "'$1'", (string)$message);
        return 'Query failed: ' . mb_substr(trim((string)$clean), 0, 300);
    }
}
