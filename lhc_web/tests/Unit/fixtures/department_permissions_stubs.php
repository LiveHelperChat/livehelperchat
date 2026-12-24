<?php

// Stubs for CopyAutoResponderTest and CannedMsgPermissionsTest. Modules, copy template and permission checks are the real ones.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

class erLhcoreClassUser
{
    public static $permissions = [];
    public $cache_version = 1;
    public static function instance() { return new self(); }
    public function getUserID() { return 7; }
    public function hasAccessTo($module, $function) { return in_array($module . '/' . $function, self::$permissions); }
    public function validateCSFRToken($token) { return $token === 'valid'; }
}

class erLhcoreClassUserDep
{
    public static $deps = true;
    public static function parseUserDepartmetnsForFilter($userId, $cacheVersion = 0) { return self::$deps; }
}

class erTranslationClassLhTranslation
{
    public static function getInstance() { return new self(); }
    public function getTranslation($context, $text, $params = []) { return $text; }
}

class erLhcoreClassChatEventDispatcher
{
    public static function getInstance() { return new self(); }
    public function dispatch($event, $params = []) { return false; }
}

class erLhcoreClassModelDepartament
{
    public $id;
    public $name;
    public static function getList($params = [])
    {
        $list = [];
        foreach ([1 => 'Sales', 2 => 'Support', 3 => 'Billing'] as $id => $name) {
            if (!isset($params['filterin']['id']) || in_array($id, $params['filterin']['id'])) {
                $list[$id] = new self();
                $list[$id]->id = $id;
                $list[$id]->name = $name;
            }
        }
        return $list;
    }
}

class ezcInputFormDefinitionElement
{
    const OPTIONAL = 0;
    public function __construct(...$a) {}
}

class ezcInputForm
{
    public function __construct($type, $definition) {}
    public static function hasPostData() { return !empty($_POST); }
    public function hasValidData($field) { return isset($_POST[$field]); }
    public function __isset($field) { return isset($_POST[$field]); }
    public function __get($field) { return $_POST[$field] ?? null; }
}

// Returns departments of auto responder or canned message, other queries are ignored
class ezcDbInstance
{
    public static $responderDepartments = [];
    public static $cannedDepartments = [];
    public static $changes = [];
    private $cannedId = 0;
    private $sql = '';
    public static function get() { return new self(); }
    public function prepare($sql) { $this->sql = $sql; $this->cannedId = preg_match('/`canned_id` = (\d+)/', $sql, $m) ? (int)$m[1] : 0; return $this; }
    public function bindValue($name, $value, $type = null) { $this->cannedId = $name == ':canned_id' ? $value : 0; }
    public function execute() { $this->query($this->sql); }
    public function fetch($mode) { return 0; }
    public function fetchAll($mode) { return $this->cannedId > 0 ? (self::$cannedDepartments[$this->cannedId] ?? []) : self::$responderDepartments; }
    public function query($sql) { if (strpos($sql, 'SELECT') !== 0) { self::$changes[] = $sql; } }
    public function beginTransaction() {}
    public function commit() {}
}

trait erLhcoreClassDBTrait
{
    public static $stored = false;
    public static $saved = [];
    public static $removed = [];
    public static $filters = [];
    public static function fetch($id) { return is_array(self::$stored) ? (self::$stored[$id] ?? false) : self::$stored; }
    public function saveThis() { self::$saved[] = $this instanceof erLhcoreClassModelCannedMsg ? $this->id : $this->dep_id; }
    public function removeThis() { self::$removed[] = $this->id; }
    public static $list = [];
    public static $updated = [];
    public function updateThis($params = []) { self::$updated[] = [$this->id, $this->disabled]; }
    public static function getList($params = []) { self::$filters[] = $params; return self::$list; }
    public static function getCount($params = [], ...$other) { self::$filters[] = $params; return 0; }
}

class erLhcoreClassChat
{
    public static function getSession() { return new self(); }
    public function load($class, $id) { return $class::fetch($id); }
}

class erLhcoreClassModelMailconvResponseTemplate
{
    public static $copied = [];
    public $id = 1;
    public $unique_id;
    public $template;
    public $template_plain;
    public $name;
    public $dep_id;
    public static function getCount($params) { return 0; }
    public function saveThis() { self::$copied[] = $this->unique_id; }
}

class erLhcoreClassModelCannedMsgSubject
{
    public static $saved = 0;
    public $canned_id;
    public $subject_id;
    public static function getList($params) { return []; }
    public static function findOne($params) { return false; }
    public function saveThis() { self::$saved++; }
}

class erLhcoreClassBBCode { public static function make_clickable($text) { return $text; } }
class erLhcoreClassAbstract { public static function setAuditTrail($object, $userId) {} }
class erLhcoreClassLog { public static function logObjectChange($params) {} }
class erLhcoreClassModule { public static function redirect(...$a) {} }
class erLhcoreClassChatValidator { public static function getSafeReferer() { return '/'; } }
class erLhcoreClassRestAPIHandler { public static function setHeaders() {} }
class erLhcoreClassChatStatistic { public static function formatUserFilter(&$params, ...$a) {} }
class erLhcoreClassAdminChatValidatorHelper { public static function validateCannedMessage(&$message, $departments) { return []; } }

class erLhcoreClassSearchHandler
{
    public static function getParams($params) { return ['filter' => ['customfilter' => ['search']], 'input_form' => (object)['department_id' => [], 'subject_id' => [], 'used_freq' => '']]; }
    public static function getURLAppendFromInput($input) { return ''; }
}

class lhPaginator
{
    public $serverURL = '';
    public $items_total = 0;
    public function setItemsPerPage($items) {}
    public function paginate() {}
}

class erLhcoreClassDesign
{
    public static function baseurl($url) { return $url; }
    public static function designJS($files) { return $files; }
    public static function designJSStatic($files) { return $files; }
    public static function designtpl($path) { return dirname(__DIR__, 3) . '/design/defaulttheme/tpl/' . $path; }
}

class erLhcoreClassTemplate
{
    private $file;
    private $vars = [];
    public static function getInstance($file) { $tpl = new self(); $tpl->file = $file; return $tpl; }
    public function setFile($file) { $this->file = $file; }
    public function set($name, $value) { $this->vars[$name] = $value; }
    public function fetch()
    {
        if (strpos($this->file, 'lhchat/cannedmsg') === 0 || strpos($this->file, 'lhcannedmsg/') === 0) {
            return $this->file . (isset($this->vars['errors']) ? ' errors' : '');
        }

        // Token and alert templates are not related to the tested functionality
        $code = preg_replace('/<\?php include\(erLhcoreClassDesign::designtpl\(\'lhkernel\/(csfr_token|alert_success)\.tpl\.php\'\)\);\s*\?>/', '', file_get_contents(erLhcoreClassDesign::designtpl($this->file)));
        extract($this->vars);
        ob_start();
        eval('?>' . $code);
        return ob_get_clean();
    }
}

require_once dirname(__DIR__, 3) . '/lib/models/lhabstract/erlhabstractmodelautoresponder.php';
require_once dirname(__DIR__, 3) . '/lib/models/lhchat/erlhcoreclassmodelcannedmsg.php';
