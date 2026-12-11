<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

class erLhcoreClassModelChatOnlineUser
{
    public $id = 0;
    public $dep_id = 0;
    public $chat_id = 0;
    public static $store = [];

    public static function fetch($id)
    {
        return self::$store[(int)$id] ?? false;
    }
}

class erLhcoreClassModelChat
{
    const STATUS_PENDING_CHAT = 0;
    const STATUS_ACTIVE_CHAT = 1;
    const STATUS_CLOSED_CHAT = 2;
    const STATUS_CHATBOX_CHAT = 3;
    const STATUS_OPERATORS_CHAT = 4;
    const STATUS_BOT_CHAT = 5;

    const STATUS_SUB_DEFAULT = 0;
    const STATUS_SUB_USER_CLOSED_CHAT = 2;
    const STATUS_SUB_SURVEY_SHOW = 4;
    const STATUS_SUB_CONTACT_FORM = 5;
    const STATUS_SUB_SURVEY_COMPLETED = 6;

    public $id = 0;
    public $dep_id = 0;
    public $user_id = 0;
    public $status = self::STATUS_PENDING_CHAT;
    public $status_sub = self::STATUS_SUB_DEFAULT;
    public static $store = [];

    public static function fetch($id)
    {
        return self::$store[(int)$id] ?? false;
    }
}

class erLhcoreClassUser
{
    public static $instance;

    public $userId = 2;
    public $cache_version = 1;
    public $all_departments = 0;
    public $name_support = 'opA';
    public $permissions = [];

    public static function instance()
    {
        return self::$instance;
    }

    public function isLogged()
    {
        return true;
    }

    public function getUserID()
    {
        return $this->userId;
    }

    public function getUserData($useCache = false)
    {
        return (object)[
            'id' => $this->userId,
            'all_departments' => $this->all_departments,
            'cache_version' => $this->cache_version,
            'name_support' => $this->name_support,
        ];
    }

    public function hasAccessTo($module, $function)
    {
        return !empty($this->permissions[$module][$function]);
    }
}

class erLhcoreClassUserDep
{
    public static $userDepartments = [];
    public static $parsedDepartments = [-1];
    public static $readOnlyDepartments = [];

    public static function getUserDepartaments($userID = false, $cacheVersion = 0)
    {
        return self::$userDepartments;
    }

    public static function parseUserDepartmetnsForFilter($userID, $cacheVersion = 0)
    {
        return self::$parsedDepartments;
    }

    public static function getUserReadDepartments($userID = false, $cacheVersion = 0)
    {
        return self::$readOnlyDepartments;
    }
}

function makeVisitor($id, $depId, $chatId = 0)
{
    $v = new erLhcoreClassModelChatOnlineUser();
    $v->id = $id;
    $v->dep_id = $depId;
    $v->chat_id = $chatId;
    erLhcoreClassModelChatOnlineUser::$store[$id] = $v;
    return $v;
}

function makeChat($id, $depId, $userId = 0, $status = erLhcoreClassModelChat::STATUS_PENDING_CHAT, $statusSub = erLhcoreClassModelChat::STATUS_SUB_DEFAULT)
{
    $c = new erLhcoreClassModelChat();
    $c->id = $id;
    $c->dep_id = $depId;
    $c->user_id = $userId;
    $c->status = $status;
    $c->status_sub = $statusSub;
    erLhcoreClassModelChat::$store[$id] = $c;
    return $c;
}

function configureOperator($userId, $allDeps, $assignedDeps, $readOnlyDeps, $perms)
{
    $u = new erLhcoreClassUser();
    $u->userId = $userId;
    $u->all_departments = $allDeps;
    $u->permissions = ['lhchat' => $perms];
    erLhcoreClassUser::$instance = $u;

    if ($allDeps) {
        erLhcoreClassUserDep::$userDepartments = [0];
        erLhcoreClassUserDep::$parsedDepartments = true;
    } else {
        erLhcoreClassUserDep::$userDepartments = $assignedDeps;
        erLhcoreClassUserDep::$parsedDepartments = empty($assignedDeps) ? [-1] : $assignedDeps;
    }
    erLhcoreClassUserDep::$readOnlyDepartments = $readOnlyDeps;
    return $u;
}

// ---------------------------------------------------------------------------
// 1. Default-role operator (all_departments=0, dep 1, HAS sees_all_online_visitors)
// ---------------------------------------------------------------------------

function runModuleHarness($scriptPath, array $scenario)
{
    $harness = <<<'PHP'
<?php
$scenario = json_decode($argv[1], true);
$moduleFile = $argv[2];
$lhcWebRoot = $argv[3];

require_once $lhcWebRoot . '/lib/core/lhchat/lhchat.php';
require_once $lhcWebRoot . '/lib/core/lhchat/lhchatvalidator.php';
require_once $lhcWebRoot . '/lib/vendor_lhc/LiveHelperChat/Helpers/Chat/OnlineUser.php';

class ezcInputFormDefinitionElement {
    const OPTIONAL = 0;
    public function __construct($t, $f, $p = null) {}
}

class ezcInputForm {
    private $data;
    public function __construct($src, $def) { $this->data = $_POST; }
    public function hasValidData($k) { return isset($this->data[$k]) && $this->data[$k] !== ''; }
    public function __get($k) { return $this->data[$k] ?? null; }
}
class erTranslationClassLhTranslation {
    public static function getInstance() { return new self(); }
    public function getTranslation($ctx, $msg) { return $msg; }
}
class erLhcoreClassTemplate {
    public $vars = [];
    public $file = '';
    public static $lastInstance;
    public static function getInstance($tpl) {
        self::$lastInstance = new self();
        self::$lastInstance->file = $tpl;
        return self::$lastInstance;
    }
    public function set($k, $v) { $this->vars[$k] = $v; }
    public function setFile($f) { $this->file = $f; }
    public function fetch() {
        return json_encode([
            'file' => $this->file,
            'errors' => $this->vars['errors'] ?? null,
            'message_saved' => $this->vars['message_saved'] ?? false,
            'chats_started' => isset($this->vars['chats_started']) ? count($this->vars['chats_started']) : 0,
            'saved_messages' => erLhcoreClassModelmsg::$saved,
            'saved_visitors' => erLhcoreClassModelChatOnlineUser::$savedIds,
            'chats' => array_map(function($c) {
                return ['id' => $c->id, 'dep_id' => $c->dep_id, 'user_id' => $c->user_id, 'nick' => $c->nick, 'email' => $c->email];
            }, erLhcoreClassModelChat::$store),
        ]);
    }
}
class erLhcoreClassChatEventDispatcher {
    public static function getInstance() { return new self(); }
    public function dispatch($ev, $params = []) {}
}
class erLhcoreClassModelChatConfig {
    public static function fetch($k) {
        $map = ['max_message_length' => 5000, 'remember_phone_email' => 1, 'remember_username' => 1];
        return (object)['current_value' => $map[$k] ?? 0];
    }
}
class Mobile_Detect {
    public function setUserAgent($ua) {}
    public function isMobile() { return false; }
    public function isTablet() { return false; }
}
class erLhAbstractModelProactiveChatCampaignConversion {
    const INV_SEND = 0; const INV_SHOWN = 1; const INV_SEEN = 2;
    public $id = 99;
    public static function findOne($p) { return false; }
    public function saveThis() {}
}
class erLhcoreClassModelDepartament {
    public static $deps = [1, 2];
    public $id = 1;
    public static function getCount($p) {
        return in_array((int)($p['filter']['id'] ?? 0), self::$deps, true) ? 1 : 0;
    }
    public static function findOne($p) {
        $candidates = self::$deps;
        if (isset($p['filterin']['id'])) {
            $candidates = array_values(array_intersect($candidates, array_map('intval', $p['filterin']['id'])));
        }
        if (empty($candidates)) return false;
        $d = new self();
        $d->id = $candidates[0];
        return $d;
    }
}
class erLhcoreClassModelChatOnlineUser {
    public $id = 0;
    public $dep_id = 0;
    public $chat_id = 0;
    public $online_attr_system_array = [];
    public $online_attr_system = '{}';
    public $additional_data_array = [];
    public $user_agent = 'TestAgent';
    public $ip = '127.0.0.1';
    public $vid = 'vid1';
    public $visitor_tz = 'UTC';
    public $device_type = 1;
    public $nick = '';
    public $has_nick = false;
    public $operator_message = '';
    public static $store = [];
    public static $savedIds = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
    public function saveThis() { self::$savedIds[] = $this->id; }
}
class erLhcoreClassModelChat {
    const STATUS_PENDING_CHAT = 0;
    const STATUS_ACTIVE_CHAT = 1;
    const STATUS_CLOSED_CHAT = 2;
    const STATUS_OPERATORS_CHAT = 4;
    const STATUS_BOT_CHAT = 5;
    const STATUS_SUB_DEFAULT = 0;
    const STATUS_SUB_USER_CLOSED_CHAT = 2;
    const STATUS_SUB_SURVEY_SHOW = 4;
    const STATUS_SUB_CONTACT_FORM = 5;
    const STATUS_SUB_SURVEY_COMPLETED = 6;

    public $id = 0;
    public $dep_id = 0;
    public $user_id = 0;
    public $status = 0;
    public $status_sub = 0;
    public $nick = 'Visitor';
    public $phone = '';
    public $email = '';
    public $plain_user_name = 'opB';
    public $last_msg_id = 0;
    public static $store = [];
    public static $nextId = 100;

    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
    public static function detectLocation($c, $v) {}
    public function saveThis() {
        if ($this->id === 0) $this->id = self::$nextId++;
        self::$store[$this->id] = $this;
    }
    public function updateThis() { self::$store[$this->id] = $this; }
}
class erLhcoreClassModelmsg {
    public $id = 0;
    public $msg = '';
    public $time = 0;
    public $chat_id = 0;
    public $user_id = 0;
    public $name_support = '';
    public static $saved = [];
    public function saveThis() {
        $this->id = count(self::$saved) + 1;
        self::$saved[] = [
            'chat_id' => $this->chat_id,
            'user_id' => $this->user_id,
            'name_support' => $this->name_support,
            'msg' => $this->msg,
        ];
    }
}
class erLhcoreClassUser {
    public static $instance;
    public $userId = 2;
    public $cache_version = 1;
    public $all_departments = 0;
    public $name_support = 'opA';
    public $permissions = [];
    public static function instance() { return self::$instance; }
    public function isLogged() { return true; }
    public function getUserID() { return $this->userId; }
    public function getUserData($useCache = false) {
        return (object)[
            'id' => $this->userId,
            'all_departments' => $this->all_departments,
            'cache_version' => $this->cache_version,
            'name_support' => $this->name_support,
        ];
    }
    public function hasAccessTo($m, $f) { return !empty($this->permissions[$m][$f]); }
    public function validateCSFRToken($t) { return $t === 'valid-csrf'; }
}
class erLhcoreClassUserDep {
    public static $userDepartments = [];
    public static $parsedDepartments = [-1];
    public static $readOnlyDepartments = [];
    public static function getUserDepartaments($u = false, $c = 0) { return self::$userDepartments; }
    public static function parseUserDepartmetnsForFilter($u, $c = 0) { return self::$parsedDepartments; }
    public static function getUserReadDepartments($u = false, $c = 0) { return self::$readOnlyDepartments; }
}

$u = new erLhcoreClassUser();
$u->userId = $scenario['user_id'];
$u->all_departments = $scenario['all_departments'];
$u->name_support = $scenario['name_support'] ?? 'opA';
$u->permissions = ['lhchat' => $scenario['perms']];
erLhcoreClassUser::$instance = $u;
erLhcoreClassUserDep::$userDepartments = $scenario['all_departments'] ? [0] : $scenario['deps'];
erLhcoreClassUserDep::$parsedDepartments = $scenario['all_departments'] ? true : (empty($scenario['deps']) ? [-1] : $scenario['deps']);
erLhcoreClassUserDep::$readOnlyDepartments = $scenario['ro_deps'] ?? [];

foreach ($scenario['chats'] as $cData) {
    $c = new erLhcoreClassModelChat();
    foreach ($cData as $k => $v) $c->$k = $v;
    erLhcoreClassModelChat::$store[$c->id] = $c;
}
foreach ($scenario['visitors'] as $vData) {
    $v = new erLhcoreClassModelChatOnlineUser();
    foreach ($vData as $k => $vVal) $v->$k = $vVal;
    erLhcoreClassModelChatOnlineUser::$store[$v->id] = $v;
}

$_SERVER['HTTP_X_CSRFTOKEN'] = 'valid-csrf';
$_POST = $scenario['post'];
$Params = $scenario['params'] ?? ['user_parameters' => []];
$currentUser = $u;
$Result = [];

// Skip the 5-second sleep during unit testing by executing in-memory copy without sleep(5)
$code = file_get_contents($moduleFile);
$code = preg_replace('/^\s*<\?php/', '', $code);
$code = preg_replace('/\bsleep\s*\(\s*5\s*\)\s*;/', '', $code);
$code = preg_replace('/\bexit\s*;/', 'return;', $code);

ob_start();
eval($code);
$out = ob_get_clean();

if ($out !== '') {
    echo $out;
} else {
    echo $Result['content'] ?? '';
}
PHP;

    $tmp = tempnam(sys_get_temp_dir(), 'lhc_ov_test_');
    file_put_contents($tmp, $harness);
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp) . ' ' . escapeshellarg(json_encode($scenario)) . ' ' . escapeshellarg($scriptPath) . ' ' . escapeshellarg(dirname(__DIR__, 3));
    $output = shell_exec($cmd);
    unlink($tmp);
    return json_decode((string)$output, true);
}
