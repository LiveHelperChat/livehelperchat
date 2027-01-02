<?php

// Stubs for RestAPIPermissionsTest. REST API handler, permission checks and modules are the real ones.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__, 3);

class erLhcoreClassRole
{
    public static $access = [];
    public static function accessArrayByUserID($id) { return self::$access; }
}

class erLhcoreClassUserDep
{
    public static $deps = [];
    public static $ro = [];
    public static function getUserDepartaments($u = false, $c = 0) { return self::$deps; }
    public static function getUserReadDepartments($u = false, $c = 0) { return self::$ro; }
    public static function parseUserDepartmetnsForFilter($u, $c = 0) { return in_array(0, self::$deps) ? true : (empty(self::$deps) ? [-1] : self::$deps); }
}

class erTranslationClassLhTranslation
{
    public static function getInstance() { return new self(); }
    public function getTranslation($c, $t, $p = []) { return $t; }
}

class erLhcoreClassChatEventDispatcher
{
    public static function getInstance() { return new self(); }
    public function dispatch($e, $p = []) { return false; }
}

class erLhcoreClassModelChatConfig
{
    public static $guardrails = 0;
    public $current_value = 0;
    public $data = [];
    public static function fetch($id) { $c = new self(); $c->current_value = $id == 'guardrails_enabled' ? self::$guardrails : 0; return $c; }
}

class erConfigClassLhConfig
{
    public static function getInstance() { return new self(); }
    public function getSetting(...$a) { return false; }
}

#[\AllowDynamicProperties]
class erLhcoreClassModelUser
{
    public $id = 7;
    public $username = 'op';
    public $email = 'op@example.com';
    public $password = 'HASH';
    public $session_id = 'SESSION';
    public $name_support = 'Operator';
    public $all_departments = 0;
    public $cache_version = 1;
    public $disabled = 0;
    public $passwordless_login = 0;
    public $api_key_login_only = 0;
    public $invisible_mode = 0;
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
    public static function findOne($p) { return reset(self::$store); }
    public function hasAccessTo($m, $f) { return true; }
}

class erLhcoreClassModelUserLogin
{
    public static $failed = 0;
    public static function getThrottleSecondsLeft() { return self::$failed >= 2 ? 60 : 0; }
    public static function getThrottleMessage($s) { return 'throttled'; }
    public static function logFailedLogin(...$a) { self::$failed++; }
}

class erLhAbstractModelRestAPIKey
{
    public $user;
    public $ip_restrictions = '';
    public static $key = false;
    public static function findOne($p) { return self::$key; }
}

class erLhcoreClassIPDetect { public static function getIP() { return '127.0.0.1'; } }

#[\AllowDynamicProperties]
class erLhcoreClassModelChat
{
    const STATUS_PENDING_CHAT = 0;
    const STATUS_ACTIVE_CHAT = 1;
    const STATUS_CLOSED_CHAT = 2;
    const STATUS_CHATBOX_CHAT = 3;
    const STATUS_OPERATORS_CHAT = 4;
    const STATUS_BOT_CHAT = 5;
    const STATUS_SUB_USER_CLOSED_CHAT = 2;
    const STATUS_SUB_SURVEY_SHOW = 4;
    const STATUS_SUB_CONTACT_FORM = 5;
    const STATUS_SUB_SURVEY_COMPLETED = 6;

    public $id = 1;
    public $dep_id = 1;
    public $user_id = 0;
    public $status = 1;
    public $status_sub = 0;
    public $last_msg_id = 0;
    public $nick = 'Visitor';
    public $email = 'visitor@example.com';
    public $phone = '+37061234567';
    public $city = '';
    public $remarks = '';
    public static $store = [];
    public static $saved = 0;
    public static $filter;

    public static function make($props) { $c = new static(); foreach ($props as $k => $v) { $c->{$k} = $v; } return self::$store[$c->id] = $c; }
    public static function fetch($id, ...$a) { return self::$store[(int)$id] ?? false; }
    public static function fetchAndLock($id) { return self::fetch($id); }
    public static function getList($f) { self::$filter = $f; return self::$store; }
    public static function getCount($f) { self::$filter = $f; return count(self::$store); }
    public function getState() { return get_object_vars($this); }
    public function saveThis() { self::$saved++; }
    public function updateThis() { self::$saved++; }
}

#[\AllowDynamicProperties]
class erLhcoreClassModelmsg
{
    const STATUS_SENT = 1;
    public $id = 1;
    public $chat_id = 1;
    public $user_id = 0;
    public $msg = 'card 4111';
    public static $filter;
    public static function getList($f) { self::$filter = $f; return []; }
}

class erLhcoreClassModelMailconvMailbox { public $mail = 'box@example.com'; public $password = 'IMAP'; public $password_smtp = ''; }
class erLhcoreClassModelChatIncomingWebhook { public $name = 'WhatsApp'; public $identifier = 'SECRET'; public $configuration = '{}'; }

class erLhcoreClassModelChatOnlineUser
{
    public $id = 0;
    public $dep_id = 0;
    public $chat_id = 0;
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
    public static function getList($f) { return self::$store; }
}

#[\AllowDynamicProperties]
class erLhAbstractModelProactiveChatCampaignConversion
{
    public $id;
    public $department_id;
    public $vid_id;
    public static $rows = [];
    public static $filters = [];
    public static function getList($f)
    {
        self::$filters[] = $f;
        return array_filter(self::$rows, function ($row) use ($f) { return !isset($f['filterin']['department_id']) || in_array($row->department_id, $f['filterin']['department_id']); });
    }
    public static function getCount($f) { return count(self::getList($f)); }
}

class erLhcoreClassModelChatFile
{
    public $id = 1;
    public $chat_id = 0;
    public $online_user_id = 0;
    public $user_id = 0;
    public static function make($props) { $f = new self(); foreach ($props as $k => $v) { $f->{$k} = $v; } return $f; }
}

class erLhcoreClassChatHelper
{
    public static $changed = [];
    public static function changeStatus($p) { self::$changed[] = $p; }
}

class CommandProcessed extends Exception {}

class erLhcoreClassChatCommand
{
    public static $user;
    // There is no need to go further, only access checks are tested
    public static function processCommand($p) { self::$user = $p['user']->id; throw new CommandProcessed('command processed'); }
}

class ezcInputFormDefinitionElement
{
    const OPTIONAL = 0;
    const REQUIRED = 1;
    public function __construct(...$a) {}
}

class ezcInputForm
{
    public function __construct($type, $definition) { $this->source = $type === INPUT_POST ? $_POST : $_GET; }
    private $source;
    public function hasValidData($f) { return isset($this->source[$f]); }
    public function __get($f) { return $this->source[$f] ?? null; }
}

class ezcDbInstance
{
    public static function get() { return new self(); }
    public function beginTransaction() {}
    public function commit() {}
    public function rollback() {}
}

#[\AllowDynamicProperties]
class erLhcoreClassModelDepartament
{
    public $id = 5;
    public $name = 'Sales';
    public $alias = '';
    public $email = '';
    public $priority = 0;
    public $max_active_chats = 0;
    public $department_transfer_id = 0;
    public $pending_chats_counter = 3;
    public $bot_configuration = '{"survey_id":0,"bot_id":1}';
    public function getState()
    {
        $state = get_object_vars($this);
        unset($state['bot_configuration_array'], $state['departament_products_id']);
        return $state;
    }
    public function __get($v) { return $v == 'bot_configuration_array' ? json_decode($this->bot_configuration, true) : null; }
}

eval('namespace LiveHelperChat\Models\LHCAbstract; class ChatMessagesGhosting { public static $dep; public static function maskMessage($m, $p) { self::$dep = $p["dep_id"]; return "[masked]"; } }');

require_once $root . '/lib/core/lhuser/lhuserutils.php';
require_once $root . '/lib/core/lhchat/lhchat.php';
require_once $root . '/lib/core/lhchat/lhchatvalidator.php';
require_once $root . '/lib/vendor_lhc/LiveHelperChat/Validators/DepartmentValidator.php';
require_once $root . '/lib/core/lhrestapi/lhrestapivalidator.php';
require_once $root . '/lib/vendor_lhc/LiveHelperChat/Helpers/Anonymizer.php';
require_once $root . '/lib/vendor_lhc/LiveHelperChat/Helpers/Chat/OnlineUser.php';

function restApiUser($permissions = [], $deps = [1], $ro = [])
{
    erLhcoreClassRole::$access = [];
    foreach ($permissions as $module => $functions) {
        erLhcoreClassRole::$access[$module] = array_fill_keys($functions, true);
    }
    $user = new erLhcoreClassModelUser();
    $user->all_departments = $deps === true ? 1 : 0;
    erLhcoreClassUserDep::$deps = $deps === true ? [0] : $deps;
    erLhcoreClassUserDep::$ro = $ro;
    $key = new stdClass();
    $key->user = $user;
    (new ReflectionProperty('erLhcoreClassRestAPIHandler', 'apiKey'))->setValue(null, $key);
    return $user;
}

/**
 * Executes the real module as already authorised API user
 */
function restApiCall($module, $method, $body = null, $id = 1)
{
    $_SERVER['REQUEST_METHOD'] = $method;
    $Params = ['user_parameters' => ['id' => $id]];
    $requestBodyRaw = json_encode($body);

    $code = str_replace("file_get_contents('php://input')", '$requestBodyRaw', file_get_contents(dirname(__DIR__, 3) . '/modules/lhrestapi/' . $module . '.php'));
    $code = preg_replace(['/^\s*<\?php/', '/\?>\s*$/', '/\bexit\s*(\(\s*\))?\s*;/', '/erLhcoreClassRestAPIHandler::validateRequest\(\);/', '/^\s*header\(.*$/m', '/http_response_code\(\d+\);/'], ['', '', 'return;', '', '', ''], $code);

    // Chat creation itself is not tested, module continues with a new chat
    $code = str_replace('include "modules/lhwidgetrestapi/submitonline.php";', '$chat = erLhcoreClassModelChat::make(["hash" => "HASH", "operation" => "", "operation_admin" => "", "status" => 0]); $outputResponse = ["success" => true];', $code);

    // `return` inside of module has to leave only the module
    $run = function () use ($code, $Params, $requestBodyRaw) { eval($code); };
    ob_start();
    $run();
    return json_decode(ob_get_clean(), true);
}
