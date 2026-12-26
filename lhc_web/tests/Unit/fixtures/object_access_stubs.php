<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/endpoint_authorization_stubs.php';

class erLhcoreClassRole
{
    public static $access = [];
    public static function accessArrayByUserID($userId) { return self::$access; }
    public static function canUseByModuleAndFunction($access, $module, $function) { return isset($access[$module][$function]); }
}

class erLhcoreClassModelChatConfig
{
    public static $store = [];
    public static function fetch($identifier) { return (object)['data' => self::$store[$identifier] ?? []]; }
}

class erLhcoreClassChatArcive
{
    public static $store = [];
    public static function fetchChatById($id) { return isset(self::$store[$id]) ? ['chat' => self::$store[$id]] : null; }
}

class erLhcoreClassModelDepartament
{
    public $id = 0;
    public static function fetch($id) { $dep = new self(); $dep->id = $id; return $id < 100 ? $dep : false; }
}

class erLhcoreClassModelMailconvFile
{
    public $id = 0;
    public $message_id = 1;
    public $extension = 'zip';
    public $file_path_server = '/not/existing/file';
    public $width = 0;
    public $height = 0;
    public $meta_msg_array = [];
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

class erLhcoreClassModelMailconvMessage
{
    public $conversation;
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

class erLhcoreClassModelMailconvConversation
{
    const STATUS_PENDING = 0;
    const STATUS_ACTIVE = 1;
    const STATUS_CLOSED = 2;

    public $id = 0;
    public $dep_id = 0;
    public $user_id = 0;
    public $status = self::STATUS_ACTIVE;
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

class erLhcoreClassModelUser
{
    public $id = 0;
    public $disabled = 0;
    public $all_departments = 0;
    public $invisible_mode = 0;
    public $cache_version = 1;
    public $user_groups_id = [];
    public static $store = [];
    public static function fetch($id) { return self::$store[(int)$id] ?? false; }
}

class erLhcoreClassModelGroupWork
{
    public static function getList($params = []) { return []; }
}

class erLhcoreClassChatEventDispatcher
{
    public static function getInstance() { return new self(); }
    public function dispatch($event, $params = []) {}
}
