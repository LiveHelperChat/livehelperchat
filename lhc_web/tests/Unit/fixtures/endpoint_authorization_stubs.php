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
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

class erLhcoreClassModelChat
{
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
    public $status = self::STATUS_PENDING_CHAT;
    public $status_sub = self::STATUS_SUB_DEFAULT;
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

#[\AllowDynamicProperties]
class erLhcoreClassModelChatFile
{
    public $id = 0;
    public $chat_id = 0;
    public $online_user_id = 0;
    public $user_id = 0;
    public $persistent = 0;
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

class erLhcoreClassUser
{
    public static $instance;
    public $userId = 2;
    public $cache_version = 1;
    public $all_departments = 0;
    public $permissions = [];

    public static function instance() { return self::$instance; }
    public function isLogged() { return true; }
    public function getUserID() { return $this->userId; }
    public function getUserData($useCache = false)
    {
        return (object)[
            'id' => $this->userId,
            'all_departments' => $this->all_departments,
            'cache_version' => $this->cache_version,
        ];
    }
    public function hasAccessTo($m, $f) { return !empty($this->permissions[$m][$f]); }
}

class erLhcoreClassUserDep
{
    public static $userDepartments = [1];
    public static $parsedDepartments = [1];
    public static $readOnlyDepartments = [];

    public static function getUserDepartaments($u = false, $c = 0) { return self::$userDepartments; }
    public static function parseUserDepartmetnsForFilter($u, $c = 0) { return self::$parsedDepartments; }
    public static function getUserReadDepartments($u = false, $c = 0) { return self::$readOnlyDepartments; }
}

function setOp($uid, $allDeps, $deps, $roDeps, $perms)
{
    $u = new erLhcoreClassUser();
    $u->userId = $uid;
    $u->all_departments = $allDeps;
    $u->permissions = $perms;
    erLhcoreClassUser::$instance = $u;
    erLhcoreClassUserDep::$userDepartments = $allDeps ? [0] : $deps;
    erLhcoreClassUserDep::$parsedDepartments = $allDeps ? true : (empty($deps) ? [-1] : $deps);
    erLhcoreClassUserDep::$readOnlyDepartments = $roDeps;
    return $u;
}


function runEndpointTest($phpCode)
{
    $tmp = tempnam(sys_get_temp_dir(), 'lhc_ep_test_');
    file_put_contents($tmp, "<?php\n" . $phpCode);
    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmp) . ' ' . escapeshellarg(dirname(__DIR__, 3)));
    unlink($tmp);
    return json_decode((string)$output, true);
}
