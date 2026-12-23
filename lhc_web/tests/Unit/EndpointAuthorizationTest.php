<?php

namespace Tests\Unit;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class EndpointAuthorizationTest extends TestCase
{
    public function test_endpoint_authorization(): void
    {
        require_once __DIR__ . '/fixtures/endpoint_authorization_stubs.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhchat/lhchat.php';
        require_once dirname(__DIR__, 2) . '/lib/vendor_lhc/LiveHelperChat/Helpers/Chat/OnlineUser.php';
        require_once dirname(__DIR__, 2) . '/lib/vendor_lhc/LiveHelperChat/Helpers/Chat/File.php';

$op = setOp(2, 0, [1], [], [
    'lhchat' => ['sees_all_online_visitors' => true, 'allowopenremotechat' => true, 'allowopenclosedchats' => true],
    'lhfile' => ['use_operator' => true],
]);

$chatGen = new \erLhcoreClassModelChat();
$chatGen->id = 10; $chatGen->dep_id = 1; $chatGen->user_id = 0;
\erLhcoreClassModelChat::$store[10] = $chatGen;

$chatBil = new \erLhcoreClassModelChat();
$chatBil->id = 20; $chatBil->dep_id = 2; $chatBil->user_id = 3;
\erLhcoreClassModelChat::$store[20] = $chatBil;

$ouBil = new \erLhcoreClassModelChatOnlineUser();
$ouBil->id = 20; $ouBil->dep_id = 2; $ouBil->chat_id = 20;
\erLhcoreClassModelChatOnlineUser::$store[20] = $ouBil;

$fForeignChat = new \erLhcoreClassModelChatFile();
$fForeignChat->id = 1; $fForeignChat->chat_id = 20; $fForeignChat->user_id = 0;
Assert::assertFalse(\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($fForeignChat), 'denies access to file attached to foreign-department chat');

$fOwnDepChat = new \erLhcoreClassModelChatFile();
$fOwnDepChat->id = 2; $fOwnDepChat->chat_id = 10; $fOwnDepChat->user_id = 0;
Assert::assertTrue(\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($fOwnDepChat), 'allows access to file attached to own-department chat');

$fForeignOu = new \erLhcoreClassModelChatFile();
$fForeignOu->id = 3; $fForeignOu->chat_id = 0; $fForeignOu->online_user_id = 20; $fForeignOu->user_id = 0;
Assert::assertFalse(\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($fForeignOu), 'denies access to file attached to foreign-department online user');

$fStandalone = new \erLhcoreClassModelChatFile();
$fStandalone->id = 4; $fStandalone->chat_id = 0; $fStandalone->online_user_id = 0; $fStandalone->user_id = 1;
Assert::assertTrue(\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($fStandalone), 'allows reading standalone global file');
Assert::assertFalse(\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($fStandalone, ['write' => true]), 'denies editing another user standalone file without file_list permission');

$filter = [];
\LiveHelperChat\Helpers\Chat\File::appendDepartmentFilter($filter, $op);
Assert::assertTrue(!empty($filter['customfilter'][0]), 'appends customfilter for department-scoped operator');
Assert::assertTrue(strpos($filter['customfilter'][0], '`dep_id` IN (1)') !== false, 'filter scopes chats and online users to dep 1');

$admin = setOp(1, 1, [], [], ['lhchat' => ['allowopenremotechat' => true]]);
$adminFilter = [];
\LiveHelperChat\Helpers\Chat\File::appendDepartmentFilter($adminFilter, $admin);
Assert::assertSame([], $adminFilter, 'does not restrict all-departments admin filter');

// ---------------------------------------------------------------------------
// 2. Subprocess integration tests for module endpoints
// ---------------------------------------------------------------------------

// 2a. chat/quotemessage (type)/group must filter by chat_id
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassModelChatConfig { public static function fetch($k) { return (object)['current_value' => 0]; } }
class erLhcoreClassChatEventDispatcher {
    public static function getInstance() { return new self(); }
    public function dispatch($e, $p = []) {}
}
class erLhcoreClassUserDep {
    public static function getUserDepartaments($u = false, $c = 0) { return [1]; }
}
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat {
    const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4;
    public $id = 1; public $dep_id = 1; public $user_id = 2; public $status = 1;
    public static function fetch($id) { $c = new self(); $c->id = (int)$id; $c->dep_id = ($id == 1 ? 1 : 2); return $c; }
}
class erLhcoreClassModelmsg {
    public $id; public $chat_id; public $user_id; public $msg;
    public static $filtersSeen = [];
    public static function fetch($id) {
        $m = new self(); $m->id = 50; $m->chat_id = 1; $m->user_id = 0; $m->msg = 'Own visitor msg'; return $m;
    }
    public static function getList($f) {
        self::$filtersSeen[] = $f;
        $rows = [
            ['id' => 49, 'chat_id' => 2, 'user_id' => 0, 'msg' => 'SECRET FOREIGN MSG'],
            ['id' => 48, 'chat_id' => 1, 'user_id' => 0, 'msg' => 'Own earlier msg'],
            ['id' => 51, 'chat_id' => 2, 'user_id' => 0, 'msg' => 'SECRET FOREIGN MSG 2'],
        ];
        $out = [];
        foreach ($rows as $r) {
            if (isset($f['filter']['chat_id']) && $r['chat_id'] != $f['filter']['chat_id']) continue;
            if (isset($f['filterlt']['id']) && !($r['id'] < $f['filterlt']['id'])) continue;
            if (isset($f['filtergt']['id']) && !($r['id'] > $f['filtergt']['id'])) continue;
            $o = new self();
            foreach ($r as $k => $v) $o->$k = $v;
            $out[] = $o;
        }
        return $out;
    }
}

$Params = ['user_parameters' => ['id' => 50], 'user_parameters_unordered' => ['type' => 'group']];
$currentUser = \erLhcoreClassUser::instance();
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhchat/quotemessage.php'));
ob_start();
eval($code);
$out = json_decode(ob_get_clean(), true);
echo json_encode(['out' => $out, 'filters' => \erLhcoreClassModelmsg::$filtersSeen]);
PHP);
Assert::assertSame("Own earlier msg\nOwn visitor msg", $res['out']['msg'] ?? null, 'quotemessage group mode excludes foreign chat messages');
Assert::assertSame(1, $res['filters'][0]['filter']['chat_id'] ?? null, 'quotemessage previous query filters by chat_id');
Assert::assertSame(1, $res['filters'][1]['filter']['chat_id'] ?? null, 'quotemessage next query filters by chat_id');

// 2b. xml/accepttransfer must reject foreign department transfer instead of overwriting owner first
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassModelChatConfig { public static function fetch($k) { return (object)['data' => ['notifications' => true]]; } }
class erLhcoreClassUserDep {
    public static function getUserDepartaments($u = false, $c = 0) { return [1]; }
    public static function getUserReadDepartments($u = false, $c = 0) { return []; }
    public static function getDefaultUserDepartment($u = false) { return 1; }
}
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function isLogged() { return true; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat {
    const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4;
    public $id = 9; public $dep_id = 2; public $user_id = 3; public $status = 1;
}
class erLhcoreClassModelTransfer {
    public $id = 77; public $chat_id = 9; public $dep_id = 2; public $transfer_to_user_id = 0;
}
class erLhcoreClassTransfer {
    public static $deleted = false;
    public static function getSession() {
        return new class {
            public function load($cls, $id) { return new \erLhcoreClassModelTransfer(); }
            public function delete($obj) { \erLhcoreClassTransfer::$deleted = true; }
        };
    }
}
$chatObj = new \erLhcoreClassModelChat();
$updated = false;
$mockChatSession = new class($chatObj, $updated) {
    public $chat; public $updated;
    public function __construct($c, &$u) { $this->chat = $c; $this->updated = &$u; }
    public function load($cls, $id) { return $this->chat; }
    public function update($obj) { $this->updated = true; }
};

$Params = ['user_parameters' => ['transfer_id' => 77]];
$code = file_get_contents($root . '/modules/lhxml/accepttransfer.php');
$code = str_replace('erLhcoreClassChat::getSession()', '$mockChatSession', $code);
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], $code);
ob_start();
eval($code);
$out = json_decode(ob_get_clean(), true);
echo json_encode(['out' => $out, 'updated' => $updated, 'deleted' => \erLhcoreClassTransfer::$deleted, 'user_id' => $chatObj->user_id]);
PHP);
Assert::assertSame('true', $res['out']['error'] ?? null, 'xml/accepttransfer rejects foreign-department transfer');
Assert::assertSame(false, $res['updated'] ?? null, 'xml/accepttransfer does not update foreign chat');
Assert::assertSame(false, $res['deleted'] ?? null, 'xml/accepttransfer does not delete transfer record');
Assert::assertSame(3, $res['user_id'] ?? null, 'xml/accepttransfer leaves chat owner unchanged');

// 2c. xml/chatssynchro must not leak user_typing_txt or user_status_front for unauthorized chat
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassModelChatConfig { public static function fetch($k) { return (object)['data' => ['notifications' => true]]; } }
class erLhcoreClassUserDep { public static function getUserDepartaments($u = false, $c = 0) { return [1]; } }
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function isLogged() { return true; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat {
    const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4;
    public $id = 9; public $dep_id = 2; public $user_id = 3; public $status = 1;
    public $last_msg_id = 5; public $is_user_typing = true;
    public $user_typing_txt = 'SECRET CREDIT CARD 4222'; public $user_status_front = 0;
}
$chatObj = new \erLhcoreClassModelChat();
$mockChatSession = new class($chatObj) {
    public $c; public function __construct($c) { $this->c = $c; }
    public function load($cls, $id) { return $this->c; }
};
$_POST = ['chats' => '9|0'];
$code = file_get_contents($root . '/modules/lhxml/chatssynchro.php');
$code = str_replace('erLhcoreClassChat::getSession()', '$mockChatSession', $code);
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], $code);
ob_start();
eval($code);
echo ob_get_clean();
PHP);
Assert::assertSame([], $res['result'] ?? null, 'xml/chatssynchro omits unauthorized chat typing text and status');

// 2d. groupchat/loadgroupchat denies SUPPORT_CHAT for foreign customer chat
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassUserDep { public static function getUserDepartaments($u = false, $c = 0) { return [1]; } }
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
    public function validateCSFRToken($t) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat {
    const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4;
    public $id = 9; public $dep_id = 2; public $user_id = 3; public $status = 1;
    public static function fetch($id) { return new self(); }
}
class erLhcoreClassModelGroupChat {
    const PRIVATE_CHAT = 1; const SUPPORT_CHAT = 2;
    public $id = 55; public $type = self::SUPPORT_CHAT; public $chat_id = 9;
    public static function fetch($id) { return new self(); }
}
class erLhcoreClassModelGroupChatMember {
    public static $saved = false;
    public static function getCount($p) { return 0; }
    public function saveThis() { self::$saved = true; }
}
$_SERVER['HTTP_X_CSRFTOKEN'] = 'ok';
$Params = ['user_parameters' => ['id' => 55]];
$currentUser = \erLhcoreClassUser::instance();
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhgroupchat/loadgroupchat.php'));
ob_start();
eval($code);
$out = json_decode(ob_get_clean(), true);
echo json_encode(['out' => $out, 'joined' => \erLhcoreClassModelGroupChatMember::$saved]);
PHP);
Assert::assertTrue(!empty($res['out']['error']), 'groupchat/loadgroupchat rejects SUPPORT_CHAT for foreign customer chat');
Assert::assertSame(false, $res['joined'] ?? null, 'groupchat/loadgroupchat does not auto-join operator into foreign SUPPORT_CHAT');

// 2e. views/shareview rejects cloning another user's saved view
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
class erLhcoreClassTemplate {
    public $file = '';
    public static function getInstance($f) { $t = new self(); $t->file = $f; return $t; }
    public function setFile($f) { $this->file = $f; }
    public function set($k, $v) {}
    public function fetch() { return json_encode(['file' => $this->file, 'saved' => \erLhAbstractModelSavedSearch::$saved]); }
}
class erLhAbstractModelSavedSearch {
    const INVITE = 1;
    public $id = 1; public $user_id = 1; // owned by admin (1)
    public static $saved = false;
    public static function fetch($id) { return new self(); }
    public function saveThis() { self::$saved = true; }
}
class ezcInputForm { public static function hasPostData() { return true; } }
$currentUser = new class {
    public function getUserID() { return 2; } // attacker (2)
    public function validateCSFRToken($t) { return true; }
};
$Params = ['user_parameters' => ['id' => 1]];
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhviews/shareview.php'));
ob_start();
eval($code);
echo ob_get_clean();
PHP);
Assert::assertSame('lhchat/errors/adminchatnopermission.tpl.php', $res['file'] ?? null, 'views/shareview renders no-permission template when view is owned by another user');
Assert::assertSame(false, $res['saved'] ?? null, 'views/shareview does not clone another user saved view');

// 2f. chatarchive/deletearchivechat refuses deleting foreign-department archived chat
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassUserDep {
    public static function getUserDepartaments($u = false, $c = 0) { return [1]; }
    public static function getUserReadDepartments($u = false, $c = 0) { return []; }
}
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function isLogged() { return true; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
    public function validateCSFRToken($t) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat { const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4; }
class erLhcoreClassModelChatArchiveRange {
    public $id = 1;
    public static function fetch($id) { return new self(); }
    public function setTables() {}
}
class erLhcoreClassModelChatArchive {
    public $id = 9; public $dep_id = 2; public $user_id = 3; public $status = 2;
    public static $removed = false;
    public static function fetch($id) { return new self(); }
    public function removeThis() { self::$removed = true; }
}
class erLhcoreClassModule {
    public static $redirected = false;
    public static function redirect($a, $b = '') { self::$redirected = true; }
}
$currentUser = \erLhcoreClassUser::instance();
$Params = ['user_parameters' => ['archive_id' => 1, 'chat_id' => 9], 'user_parameters_unordered' => ['csfr' => 'ok']];
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhchatarchive/deletearchivechat.php'));
eval($code);
echo json_encode(['removed' => \erLhcoreClassModelChatArchive::$removed, 'redirected' => \erLhcoreClassModule::$redirected]);
PHP);
Assert::assertSame(false, $res['removed'] ?? null, 'chatarchive/deletearchivechat refuses to delete foreign-department archived chat');
Assert::assertSame(true, $res['redirected'] ?? null, 'chatarchive/deletearchivechat redirects away cleanly');

// 2g. translation/translatevisitormessage must only rewrite messages belonging to the checked chat
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassUserDep {
    public static function getUserDepartaments($u = false, $c = 0) { return [1]; }
    public static function getUserReadDepartments($u = false, $c = 0) { return []; }
}
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function isLogged() { return true; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
    public function validateCSFRToken($t) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassSystem { public $Language = 'en_EN'; public static function instance() { return new self(); } }
class erLhcoreClassTranslate {
    const MESSAGE_OPERATOR = 1; const MESSAGE_VISITOR = 2;
    public static function isEnabled() { return true; }
    public static function translateTo($msg, $from, $to, $type) { return 'TRANSLATED'; }
}
class erLhcoreClassModelChat {
    const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4;
    public $id; public $dep_id; public $user_id = 0; public $status = 1;
    public $chat_locale = 'de'; public $chat_locale_to = 'en'; public $operation = '';
    public static function fetch($id) { $c = new self(); $c->id = (int)$id; $c->dep_id = ($id == 1 ? 1 : 2); return $c; }
    public function updateThis($p = []) {}
}
class erLhcoreClassModelmsg {
    public $id; public $chat_id; public $user_id = 0; public $msg;
    public static $saved = [];
    public static function fetch($id) {
        $m = new self(); $m->id = (int)$id; $m->chat_id = ($id == 99 ? 2 : 1); $m->msg = 'Original ' . $id; return $m;
    }
    public function saveThis() { self::$saved[$this->id] = $this->msg; }
}

$_SERVER['HTTP_X_CSRFTOKEN'] = 'ok';
$currentUser = \erLhcoreClassUser::instance();
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhtranslation/translatevisitormessage.php'));

$Params = ['user_parameters' => ['chat_id' => 1, 'msg_id' => 99]];
ob_start();
eval($code);
$foreign = json_decode(ob_get_clean(), true);

$Params = ['user_parameters' => ['chat_id' => 1, 'msg_id' => 50]];
ob_start();
eval($code);
$own = json_decode(ob_get_clean(), true);

echo json_encode(['foreign' => $foreign, 'own' => $own, 'saved' => \erLhcoreClassModelmsg::$saved]);
PHP);
Assert::assertSame(true, $res['foreign']['error'] ?? null, 'translation/translatevisitormessage rejects message from a different chat');
Assert::assertArrayNotHasKey(99, $res['saved'] ?? [], 'translation/translatevisitormessage does not rewrite foreign chat message');
Assert::assertSame(false, $res['own']['error'] ?? null, 'translation/translatevisitormessage translates message of the checked chat');
Assert::assertSame('Original 50[translation]TRANSLATED[/translation]', $res['saved'][50] ?? null, 'translation/translatevisitormessage saves translation for own chat message');

// 2h. mailconv/loadmessagebody archive path must only return a message belonging to the checked conversation
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassUserDep {
    public static function getUserDepartaments($u = false, $c = 0) { return [1]; }
    public static function getUserReadDepartments($u = false, $c = 0) { return []; }
}
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function isLogged() { return true; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
    public function validateCSFRToken($t) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat { const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4; }
class erLhcoreClassModelChatConfig { public static function fetch($k) { return (object)['current_value' => 0, 'data' => []]; } }
class erLhcoreClassMailconv { public static $conversationAttributes = []; public static $conversationAttributesRemove = []; public static $messagesAttributes = []; public static $messagesAttributesRemove = []; }
class ezcDbInstance { public static function get() { return new class { public function beginTransaction() {} public function commit() {} }; } }
class erLhcoreClassModelMailconvConversation {
    const START_OUT = 1;
    public $id; public $dep_id; public $user_id = 0; public $status = 1; public $start_type = 2;
    public $from_address = 'a@example.com'; public $from_name = 'A'; public $subject = 'S'; public $body = 'B';
    public static function fetch($id) { return false; } // not in live tables, so archive path is used
}
class erLhcoreClassModelMailconvMessage {
    const RESPONSE_INTERNAL = 3;
    public $id; public $conversation_id; public $response_type = 0; public $body = ''; public $body_front = ''; public $alt_body = ''; public $subject = ''; public $from_address = '';
}
class ArchiveMessageStub extends erLhcoreClassModelMailconvMessage {
    public static function fetchAndLock($id) {
        $m = new self(); $m->id = (int)$id; $m->conversation_id = ($id == 99 ? 20 : 10); $m->body_front = 'BODY OF ' . $id; return $m;
    }
}
class ArchiveStub {
    public static function fetchMailById($id) {
        $c = new erLhcoreClassModelMailconvConversation(); $c->id = (int)$id; $c->dep_id = ($id == 10 ? 1 : 2);
        return ['mail' => $c];
    }
}
class_alias('ArchiveMessageStub', 'LiveHelperChat\Models\mailConv\Archive\Message');
class_alias('ArchiveStub', 'LiveHelperChat\mailConv\Archive\Archive');
class GhostingStub { const MSG_TYPE_OPERATOR_EMAIL = 1; const MSG_TYPE_VISITOR_EMAIL = 2; }
class_alias('GhostingStub', 'LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting');
class erTranslationClassLhTranslation {
    public static function getInstance() { return new self(); }
    public function getTranslation($c, $s) { return $s; }
}

$_SERVER['HTTP_X_CSRFTOKEN'] = 'ok';
$currentUser = \erLhcoreClassUser::instance();
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhmailconv/loadmessagebody.php'));

$Params = ['user_parameters' => ['id_conv' => 10, 'id' => 99]];
ob_start();
eval($code);
$foreign = json_decode(ob_get_clean(), true);

$Params = ['user_parameters' => ['id_conv' => 10, 'id' => 50]];
ob_start();
eval($code);
$own = json_decode(ob_get_clean(), true);

echo json_encode(['foreign' => $foreign, 'own' => $own]);
PHP);
Assert::assertArrayNotHasKey('message', $res['foreign'] ?? [], 'mailconv/loadmessagebody does not return archived message from another conversation');
Assert::assertSame('No permission to read conversation.', $res['foreign']['error'] ?? null, 'mailconv/loadmessagebody reports no permission for mismatched archived message');
Assert::assertSame('BODY OF 50', $res['own']['message']['body_front'] ?? null, 'mailconv/loadmessagebody returns archived message of the checked conversation');

// 2i. restapi/surveychat must enforce chat department access
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];

class erLhcoreClassRestAPIHandler {
    public static $output = null;
    public static function validateRequest() {}
    public static function hasAccessTo($m, $f) { return true; }
    // API user is limited to department 1
    public static function hasAccessToRead($chat) { return in_array($chat->dep_id, [1]); }
    public static function hasAccessToWrite($chat) { return true; }
    // API user can write only to department 1
    public static function hasAccessToWriteDepartment($depId) { return in_array((int)$depId, [1]); }
    public static function outputResponse($d) { self::$output = $d; return ''; }
}
class erLhcoreClassModelChat {
    public $id; public $dep_id; public $user_id = 3;
    public static function fetch($id) { $c = new self(); $c->id = (int)$id; $c->dep_id = ($id == 1 ? 1 : 2); return $c; }
}
class erLhAbstractModelSurvey { public $id = 5; public static function fetch($id) { return new self(); } }
class erLhAbstractModelSurveyItem {
    public $id; public $chat_id; public $survey_id;
    public static $removed = []; public static $saved = [];
    public static function findOne($f) { return false; }
    public static function getList($f) { $i = new self(); $i->id = 100 + $f['filter']['chat_id']; $i->chat_id = $f['filter']['chat_id']; return [$i]; }
    public function removeThis() { self::$removed[] = $this->chat_id; }
    public function saveThis() { self::$saved[] = $this->chat_id; }
    public function getState() { return []; }
}

$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*\(?\s*\)?\s*;/'], ['', 'return;'], str_replace("file_get_contents('php://input')", '$__body', file_get_contents($root . '/modules/lhrestapi/surveychat.php')));
$__body = '{"status":1}';
$results = [];
foreach (['GET', 'DELETE', 'POST'] as $method) {
    foreach ([1, 2] as $chatId) {
        $_SERVER['REQUEST_METHOD'] = $method;
        $Params = ['user_parameters' => ['chat_id' => $chatId, 'survey_id' => 5]];
        \erLhcoreClassRestAPIHandler::$output = null;
        eval($code);
        $results[$method][$chatId] = \erLhcoreClassRestAPIHandler::$output;
    }
}
$saved = \erLhAbstractModelSurveyItem::$saved;

// POST to own-department chat trying to move survey item to another department
\erLhAbstractModelSurveyItem::$saved = [];
$_SERVER['REQUEST_METHOD'] = 'POST';
$Params = ['user_parameters' => ['chat_id' => 1, 'survey_id' => 5]];
foreach (['foreign' => '{"dep_id":2}', 'same' => '{"dep_id":1}'] as $case => $__body) {
    \erLhcoreClassRestAPIHandler::$output = null;
    eval($code);
    $results['dep_id'][$case] = \erLhcoreClassRestAPIHandler::$output;
}
echo json_encode(['results' => $results, 'removed' => \erLhAbstractModelSurveyItem::$removed, 'saved' => $saved, 'saved_dep' => \erLhAbstractModelSurveyItem::$saved]);
PHP);
Assert::assertSame('You do not have permission to assign survey to this department!', $res['results']['dep_id']['foreign']['result'] ?? null, 'restapi/surveychat POST refuses dep_id caller can not write to');
Assert::assertSame(true, $res['results']['dep_id']['same']['result'] ?? null, 'restapi/surveychat POST allows dep_id caller can write to');
Assert::assertSame([1], $res['saved_dep'] ?? null, 'restapi/surveychat POST does not save survey item moved to foreign department');
foreach (['GET', 'DELETE', 'POST'] as $method) {
    Assert::assertSame(true, $res['results'][$method][2]['error'] ?? null, "restapi/surveychat $method refuses foreign-department chat");
    Assert::assertSame(true, $res['results'][$method][1]['result'] ?? null, "restapi/surveychat $method allows own-department chat");
}
Assert::assertSame([1], $res['removed'] ?? null, 'restapi/surveychat DELETE removes only own-department survey items');
Assert::assertSame([1], $res['saved'] ?? null, 'restapi/surveychat POST saves only own-department survey items');

// 2i-a. erLhcoreClassRestAPIHandler::hasAccessToWriteDepartment honors assigned and read-only departments
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhrestapi/lhrestapivalidator.php';

class erLhcoreClassUserDep {
    public static $deps = []; public static $ro = [];
    public static function getUserDepartaments($u = false, $c = 0) { return self::$deps; }
    public static function getUserReadDepartments($u = false, $c = 0) { return self::$ro; }
}

$apiKey = new stdClass(); $apiKey->user = new stdClass(); $apiKey->user->id = 7; $apiKey->user->cache_version = 1;
$prop = new ReflectionProperty('erLhcoreClassRestAPIHandler', 'apiKey');
$prop->setAccessible(true);
$prop->setValue(null, $apiKey);

$results = [];
// Limited operator: departments 1 and 3 assigned, 3 is read only
$apiKey->user->all_departments = 0;
erLhcoreClassUserDep::$deps = ['1', '3']; erLhcoreClassUserDep::$ro = ['3'];
foreach ([1, 2, 3, '1'] as $dep) {
    $results['limited'][] = erLhcoreClassRestAPIHandler::hasAccessToWriteDepartment($dep);
}
// All departments operator with department 3 read only
$apiKey->user->all_departments = 1;
erLhcoreClassUserDep::$deps = ['3']; erLhcoreClassUserDep::$ro = ['3'];
foreach ([1, 2, 3] as $dep) {
    $results['all'][] = erLhcoreClassRestAPIHandler::hasAccessToWriteDepartment($dep);
}
echo json_encode($results);
PHP);
Assert::assertSame([true, false, false, true], $res['limited'] ?? null, 'hasAccessToWriteDepartment allows only assigned writable departments');
Assert::assertSame([true, true, false], $res['all'] ?? null, 'hasAccessToWriteDepartment allows all but read-only departments for all-departments operator');

// 2i-b. restapi/file GET/DELETE must enforce the file's chat department access
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];

class erLhcoreClassRestAPIHandler {
    public static $output = null;
    public static function validateRequest() {}
    public static function hasAccessTo($m, $f) { return true; }
    // API user can read departments 1 and 3, but modify only department 1
    public static function hasAccessToRead($chat) { return in_array($chat->dep_id, [1, 3]); }
    public static function hasAccessToWrite($chat) { return in_array($chat->dep_id, [1]); }
    public static function outputResponse($d) { self::$output = $d; return ''; }
}
class erLhcoreClassModelChat {
    public $id; public $dep_id;
    // chat N belongs to department N
    public static function fetch($id) { $c = new self(); $c->id = (int)$id; $c->dep_id = (int)$id; return $c; }
}
class erLhcoreClassModelChatFile {
    public $id; public $chat_id; public $security_hash = 'hash';
    public static $removed = [];
    // file 10 -> chat 1, file 20 -> chat 2, file 30 -> chat 3, file 40 -> no chat
    public static function fetch($id) { $f = new self(); $f->id = (int)$id; $f->chat_id = intdiv((int)$id, 10) % 4; return $f; }
    public function getState() { return ['id' => $this->id]; }
    public function removeThis() { self::$removed[] = $this->id; }
}

$code = preg_replace(['/^\s*<\?php/', '/\?>\s*$/', '/\bexit\s*\(?\s*\)?\s*;/'], ['', '', 'return;'], file_get_contents($root . '/modules/lhrestapi/file.php'));
$_GET['meta'] = 'true';
$results = [];
foreach (['GET', 'DELETE'] as $method) {
    foreach ([10, 20, 30, 40] as $fileId) {
        $_SERVER['REQUEST_METHOD'] = $method;
        $Params = ['user_parameters' => ['id' => $fileId]];
        \erLhcoreClassRestAPIHandler::$output = null;
        ob_start();
        eval($code);
        $body = ob_get_clean();
        $results[$method][$fileId] = \erLhcoreClassRestAPIHandler::$output ?? json_decode($body, true);
    }
}
echo json_encode(['results' => $results, 'removed' => \erLhcoreClassModelChatFile::$removed]);
PHP);
foreach ([10 => 'own-department', 30 => 'read-only department', 40 => 'chat-less'] as $fileId => $label) {
    Assert::assertSame($fileId, $res['results']['GET'][$fileId]['id'] ?? null, "restapi/file GET returns $label file");
}
Assert::assertSame(true, $res['results']['GET'][20]['error'] ?? null, 'restapi/file GET refuses foreign-department file');
Assert::assertArrayNotHasKey('security_hash', $res['results']['GET'][20] ?? [], 'restapi/file GET does not leak foreign-department file data');
Assert::assertSame(true, $res['results']['DELETE'][20]['error'] ?? null, 'restapi/file DELETE refuses foreign-department file');
Assert::assertSame(true, $res['results']['DELETE'][30]['error'] ?? null, 'restapi/file DELETE refuses file of chat without write access');
Assert::assertSame([10, 40], $res['removed'] ?? null, 'restapi/file DELETE removes only own-department and chat-less files');

// 2i-c. restapi/addmsguser and restapi/isonlinechat skip chat hash, so they must enforce chat department access
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];

class erLhcoreClassRestAPIHandler {
    public static $output = null;
    public static function setHeaders() {}
    public static function validateRequest() {}
    // API user can read departments 1 and 3, but modify only department 1
    public static function hasAccessToRead($chat) { return in_array($chat->dep_id, [1, 3]); }
    public static function hasAccessToWrite($chat) { return in_array($chat->dep_id, [1]); }
    public static function outputResponse($d) { self::$output = $d; return ''; }
}
class erLhcoreClassModelChat {
    const STATUS_PENDING_CHAT = 0; const STATUS_ACTIVE_CHAT = 1; const STATUS_BOT_CHAT = 5;
    const STATUS_SUB_SURVEY_SHOW = 6; const STATUS_SUB_CONTACT_FORM = 7;
    // chat N belongs to department N. Status is not valid for messages, so allowed request stops there.
    public $id; public $dep_id; public $hash = 'secret'; public $status = 99; public $status_sub = 0;
    public static function fetch($id) { return self::fetchAndLock($id); }
    public static function fetchAndLock($id) { $c = new self(); $c->id = (int)$id; $c->dep_id = (int)$id; return $c; }
}
class erLhcoreClassModelChatConfig {
    public $current_value = 500; public $data = ['online_timeout' => 300];
    public static function fetch($id) { return new self(); }
}
class ezcInputFormDefinitionElement { const OPTIONAL = 1; public function __construct(...$a) {} }
class ezcInputForm {
    public $msg = 'Hello';
    public function __construct(...$a) {}
    public function hasValidData($f) { return true; }
}
class ezcDbInstance {
    public static function get() { return new self(); }
    public function beginTransaction() {} public function commit() {} public function rollback() {}
}
class erLhcoreClassChatEventDispatcher {
    public static function getInstance() { return new self(); }
    public function dispatch($e, $p) { return false; }
}
class erTranslationClassLhTranslation {
    public static function getInstance() { return new self(); }
    public function getTranslation($c, $s) { return $s; }
}
class erLhcoreClassChatValidator { public static function stripHtmlBBCode($text) { return $text; } }
class erLhcoreClassChat {
    public static function safe_json_encode($d) { return json_encode($d); }
    public static function isOnline($depId, $exclude, $params) { return true; }
}

$prepare = function ($file) use ($root) {
    return preg_replace(['/^\s*<\?php/', '/\?>\s*$/', '/\bexit\s*\(?\s*\)?\s*;/'], ['', '', 'return;'], file_get_contents($root . $file));
};

$results = [];

$addMsgUserRestAPI = true;
$code = $prepare('/modules/lhrestapipublic/addmsguser.php');
foreach ([1, 2, 3] as $chatId) {
    $_POST = ['chat_id' => $chatId];
    ob_start();
    eval($code);
    $results['addmsguser'][$chatId] = json_decode(ob_get_clean(), true);
}

$isOnlineChatRestAPI = true;
$code = $prepare('/modules/lhrestapipublic/isonlinechat.php');
foreach ([1, 2] as $chatId) {
    $Params = ['user_parameters' => ['chat_id' => $chatId]];
    \erLhcoreClassRestAPIHandler::$output = null;
    eval($code);
    $results['isonlinechat'][$chatId] = \erLhcoreClassRestAPIHandler::$output;
}

echo json_encode($results);
PHP);
$denied = 'You do not have permission to modify this chat. Make sure you have assigned department';
Assert::assertSame($denied, $res['addmsguser'][2]['r'] ?? null, 'restapi/addmsguser refuses foreign-department chat');
Assert::assertSame($denied, $res['addmsguser'][3]['r'] ?? null, 'restapi/addmsguser refuses chat without write access');
Assert::assertSame('You cannot send messages to this chat. Please refresh your browser.', $res['addmsguser'][1]['r'] ?? null, 'restapi/addmsguser passes access check for own-department chat');
Assert::assertSame(true, $res['isonlinechat'][2]['error'] ?? null, 'restapi/isonlinechat refuses foreign-department chat');
Assert::assertSame(true, $res['isonlinechat'][1]['isonline'] ?? null, 'restapi/isonlinechat answers for own-department chat');

// 2i-d. restapi/department(s) are limited to assigned departments unless `lhdepartment`, `manageall` (same as web UI)
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhrestapi/lhrestapivalidator.php';

class erLhcoreClassRole {
    public static $access = [];
    public static function accessArrayByUserID($id) { return self::$access; }
}
class erLhcoreClassUserDep {
    public static function parseUserDepartmetnsForFilter($userId, $cacheVersion = 0) { return [1, 2, 4]; }
}
class erLhcoreClassModelDepartament {
    public $id; public $can_delete;
    public static $removed = []; public static $lastFilter = null;
    // department 2 has chats
    public static function fetch($id) { $d = new self(); $d->id = (int)$id; $d->can_delete = ($id != 2); return $d; }
    public static function getList($f = []) { self::$lastFilter = $f; return []; }
    public static function getCount($f = []) { return 0; }
    public function removeThis() { self::$removed[] = $this->id; }
}
class erLhcoreClassDepartament {
    public static function validateDepartment($dep, $params) { return ['validated ' . $dep->id]; }
}
class erLhcoreClassSearchHandler {
    public static function getParams($p) { return ['filter' => []]; }
}

$apiKey = new stdClass(); $apiKey->user = new stdClass(); $apiKey->user->id = 7; $apiKey->user->cache_version = 1;
$prop = new ReflectionProperty('erLhcoreClassRestAPIHandler', 'apiKey');
$prop->setAccessible(true);
$prop->setValue(null, $apiKey);

$prepare = function ($file) use ($root) {
    return preg_replace(['/^\s*<\?php/', '/\?>\s*$/', '/\bexit\s*\(?\s*\)?\s*;/', '/erLhcoreClassRestAPIHandler::validateRequest\(\);/', '/^\s*header\(.*$/m'], ['', '', 'return;', '', ''], str_replace("file_get_contents('php://input')", "'{}'", file_get_contents($root . $file)));
};
$run = function ($code, $method, $id = null) {
    global $Params;
    $_SERVER['REQUEST_METHOD'] = $method;
    $Params = ['user_parameters' => ['id' => $id]];
    ob_start();
    eval($code);
    return json_decode(ob_get_clean(), true);
};

$results = [];
$depCode = $prepare('/modules/lhrestapi/department.php');
$listCode = $prepare('/modules/lhrestapi/departments.php');
$listOldCode = $prepare('/modules/lhrestapi/departaments.php');

// Operator without `manageall`, assigned to departments 1, 2 and 4
erLhcoreClassRole::$access = ['lhdepartment' => ['list' => true, 'edit' => true, 'delete' => true]];
foreach ([1, 3] as $id) {
    $results['limited']['GET'][$id] = $run($depCode, 'GET', $id);
    $results['limited']['PUT'][$id] = $run($depCode, 'PUT', $id);
}
foreach ([1, 2, 3, 4] as $id) {
    $results['limited']['DELETE'][$id] = $run($depCode, 'DELETE', $id);
}
$run($listCode, 'GET');
$results['limited']['departments'] = erLhcoreClassModelDepartament::$lastFilter;
$run($listOldCode, 'GET');
$results['limited']['departaments'] = erLhcoreClassModelDepartament::$lastFilter;
$results['limited']['removed'] = erLhcoreClassModelDepartament::$removed;

// Operator with `manageall`
erLhcoreClassRole::$access = ['lhdepartment' => ['list' => true, 'edit' => true, 'manageall' => true]];
$results['all']['GET'][3] = $run($depCode, 'GET', 3);
$run($listCode, 'GET');
$results['all']['departments'] = erLhcoreClassModelDepartament::$lastFilter;
$run($listOldCode, 'GET');
$results['all']['departaments'] = erLhcoreClassModelDepartament::$lastFilter;

echo json_encode($results);
PHP);
$lim = $res['limited'] ?? [];
Assert::assertSame(1, $lim['GET'][1]['result']['id'] ?? null, 'restapi/department GET returns assigned department');
Assert::assertSame(true, $lim['GET'][3]['error'] ?? null, 'restapi/department GET refuses not assigned department');
Assert::assertSame('validated 1', $lim['PUT'][1]['result'] ?? null, 'restapi/department PUT allows assigned department');
Assert::assertStringContainsString('manageall', $lim['PUT'][3]['result'] ?? '', 'restapi/department PUT refuses not assigned department');
Assert::assertStringContainsString('manageall', $lim['DELETE'][3]['result'] ?? '', 'restapi/department DELETE refuses not assigned department');
Assert::assertSame('Default department can not be deleted!', $lim['DELETE'][1]['result'] ?? null, 'restapi/department DELETE refuses default department');
Assert::assertSame('You can not delete department because they have chats!', $lim['DELETE'][2]['result'] ?? null, 'restapi/department DELETE refuses department with chats');
Assert::assertSame([4], $lim['removed'] ?? null, 'restapi/department DELETE removes only assigned department without chats');
Assert::assertSame([1, 2, 4], $lim['departments']['filterin']['id'] ?? null, 'restapi/departments lists only assigned departments');
Assert::assertSame([1, 2, 4], $lim['departaments']['filterin']['id'] ?? null, 'restapi/departaments lists only assigned departments');
Assert::assertSame(3, $res['all']['GET'][3]['result']['id'] ?? null, 'restapi/department GET with manageall returns any department');
Assert::assertArrayNotHasKey('filterin', $res['all']['departments'] ?? [], 'restapi/departments with manageall lists all departments');
Assert::assertArrayNotHasKey('filterin', $res['all']['departaments'] ?? [], 'restapi/departaments with manageall lists all departments');

// 2i-e. restapi/agentstatistic is limited to operators API user can see (same as web UI)
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];

class erLhcoreClassRestAPIHandler {
    public static $output = null;
    public static function validateRequest() {}
    public static function hasAccessTo($m, $f) { return true; }
    public static function getUserId() { return 7; }
    public static function outputResponse($d) { self::$output = $d; return ''; }
}
class erLhcoreClassGroupUser {
    public static $calledWith = null;
    public static function getConditionalUserFilter($userId = false) { self::$calledWith = $userId; return ['filterin' => ['id' => [2, 3]]]; }
}
class erLhcoreClassSearchHandler {
    public static $filter = [];
    public static function getParams($p) { return ['filter' => self::$filter]; }
}
class erLhcoreClassChatStatistic {
    public static function getAgentStatistic($days, $filter) { return [['filter' => $filter]]; }
}

$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*\(?\s*\)?\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhrestapi/agentstatistic.php'));
$results = [];
foreach (['nofilter' => [], 'filtered' => ['filterin' => ['id' => [3, 4]]]] as $key => $filter) {
    \erLhcoreClassSearchHandler::$filter = $filter;
    $Params = ['user_parameters_unordered' => []];
    eval($code);
    $results[$key] = \erLhcoreClassRestAPIHandler::$output['result'][0]['filter']['filterin']['id'] ?? null;
}
$results['user'] = \erLhcoreClassGroupUser::$calledWith;
echo json_encode($results);
PHP);
Assert::assertSame(7, $res['user'] ?? null, 'restapi/agentstatistic resolves visible operators for API user');
Assert::assertSame([2, 3], $res['nofilter'] ?? null, 'restapi/agentstatistic limits to visible operators');
Assert::assertSame([3], $res['filtered'] ?? null, 'restapi/agentstatistic intersects requested operators with visible ones');

// 2j. chatcommand/command only renders global or chat-department commands (same scope as execution)
$res = runEndpointTest(<<<'PHP'
$root = $argv[1];
require_once $root . '/lib/core/lhchat/lhchat.php';

class erLhcoreClassUserDep {
    public static function getUserDepartaments($u = false, $c = 0) { return [1]; }
    public static function getUserReadDepartments($u = false, $c = 0) { return []; }
}
class erLhcoreClassUser {
    public static $inst;
    public static function instance() { return self::$inst; }
    public function isLogged() { return true; }
    public function getUserID() { return 2; }
    public function getUserData($c = false) { return (object)['id' => 2, 'all_departments' => 0, 'cache_version' => 1]; }
    public function hasAccessTo($m, $f) { return true; }
}
\erLhcoreClassUser::$inst = new \erLhcoreClassUser();
class erLhcoreClassModelChat {
    const STATUS_CLOSED_CHAT = 2; const STATUS_OPERATORS_CHAT = 4;
    public $id; public $dep_id; public $user_id = 0; public $status = 1;
    public static function fetch($id) { $c = new self(); $c->id = (int)$id; $c->dep_id = 1; return $c; }
}
class erLhcoreClassModelGenericBotCommand {
    public $id; public $dep_id; public $fields_array = [];
    public static function fetch($id) {
        $deps = [1 => 0, 2 => 1, 3 => 2];
        if (!isset($deps[$id])) return false;
        $c = new self(); $c->id = (int)$id; $c->dep_id = $deps[$id]; return $c;
    }
}
class ezcInputForm { public static function hasPostData() { return false; } }
class erLhcoreClassTemplate {
    public static $rendered = [];
    private $vars = [];
    public function __construct($t) {}
    public function set($k, $v) { $this->vars[$k] = $v; }
    public function fetch() { self::$rendered[] = $this->vars['command']->id; return ''; }
}

$currentUser = \erLhcoreClassUser::instance();
$code = preg_replace(['/^\s*<\?php/', '/\bexit\s*;/'], ['', 'return;'], file_get_contents($root . '/modules/lhchatcommand/command.php'));
foreach ([1, 2, 3, 4] as $commandId) {
    $Params = ['user_parameters' => ['chat_id' => 1, 'command_id' => $commandId]];
    eval($code);
}
echo json_encode(['rendered' => \erLhcoreClassTemplate::$rendered]);
PHP);
Assert::assertSame([1, 2], $res['rendered'] ?? null, 'chatcommand/command renders global and chat-department commands only, not foreign-department or missing ones');

    }
}
