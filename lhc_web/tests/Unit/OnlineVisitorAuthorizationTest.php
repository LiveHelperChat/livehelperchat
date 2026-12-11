<?php

namespace Tests\Unit;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class OnlineVisitorAuthorizationTest extends TestCase
{
    public function test_online_visitor_authorization(): void
    {
        require_once __DIR__ . '/fixtures/online_visitor_authorization_stubs.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhchat/lhchat.php';
        require_once dirname(__DIR__, 2) . '/lib/vendor_lhc/LiveHelperChat/Helpers/Chat/OnlineUser.php';

$defaultPerms = [
    'sees_all_online_visitors' => true,
    'allowopenremotechat' => true,
    'writeremotechat' => true,
    'allowopenclosedchats' => true,
];
configureOperator(2, 0, [1], [], $defaultPerms);

Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor(false, ['write' => true, 'start_chat' => true]),
    'rejects missing visitor'
);

// Foreign unassigned chat (exact PoC arm 1)
makeChat(9, 2, 0, \erLhcoreClassModelChat::STATUS_PENDING_CHAT);
$vForeignUnassigned = makeVisitor(9, 2, 9);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignUnassigned, ['write' => true, 'start_chat' => true]),
    'denies start_chat on foreign-department visitor with unassigned chat'
);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignUnassigned, ['write' => true, 'start_chat' => false]),
    'denies proactive notice on foreign-department visitor even with sees_all_online_visitors'
);

// Foreign assigned chat (exact PoC arm 2)
makeChat(8, 2, 3, \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT);
$vForeignAssigned = makeVisitor(8, 2, 8);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignAssigned, ['write' => true, 'start_chat' => true]),
    'denies start_chat injection on foreign-department visitor with assigned chat'
);

// Transferred chat bypass: visitor dep_id=1 (or 0), chat dep_id=2
$vTransferredFromDep1 = makeVisitor(10, 1, 9);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vTransferredFromDep1, ['write' => true, 'start_chat' => true]),
    'denies start_chat when visitor dep_id=1 but active/pending chat was transferred to dep 2'
);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vTransferredFromDep1, ['write' => true, 'start_chat' => false]),
    'denies proactive notice when visitor has active/pending chat in foreign dep 2'
);

$vDepZeroForeignChat = makeVisitor(11, 0, 9);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vDepZeroForeignChat, ['write' => true, 'start_chat' => true]),
    'denies start_chat when visitor dep_id=0 but active/pending chat is in foreign dep 2'
);

// Bot chat in foreign dep 2
makeChat(12, 2, 0, \erLhcoreClassModelChat::STATUS_BOT_CHAT);
$vDepZeroForeignBot = makeVisitor(12, 0, 12);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vDepZeroForeignBot, ['write' => true, 'start_chat' => true]),
    'denies start_chat when visitor dep_id=0 but has open bot chat in foreign dep 2'
);

// Legitimate same-department visitor & unassigned chat
makeChat(13, 1, 0, \erLhcoreClassModelChat::STATUS_PENDING_CHAT);
$vOwnDepUnassigned = makeVisitor(13, 1, 13);
Assert::assertTrue(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vOwnDepUnassigned, ['write' => true, 'start_chat' => true]),
    'allows start_chat on own-department unassigned chat'
);

// Legitimate visitor with dep_id=0 and no chat (homepage visitor)
$vHomepage = makeVisitor(14, 0, 0);
Assert::assertTrue(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vHomepage, ['write' => true, 'start_chat' => true]),
    'allows start_chat on dep_id=0 visitor with no chat when operator has sees_all_online_visitors and writable dep'
);

// ---------------------------------------------------------------------------
// 2. Restricted operator (no sees_all_online_visitors, no writeremotechat)
// ---------------------------------------------------------------------------
configureOperator(2, 0, [1], [], [
    'sees_all_online_visitors' => false,
    'allowopenremotechat' => true,
    'writeremotechat' => false,
]);

Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vHomepage, ['write' => true, 'start_chat' => true]),
    'denies dep_id=0 visitor when lacking sees_all_online_visitors'
);
Assert::assertTrue(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vOwnDepUnassigned, ['write' => true, 'start_chat' => true]),
    'allows own-department unassigned chat without sees_all_online_visitors'
);

makeChat(15, 1, 3, \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT);
$vOwnDepRemoteAssigned = makeVisitor(15, 1, 15);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vOwnDepRemoteAssigned, ['write' => true, 'start_chat' => true]),
    'denies start_chat on same-department chat owned by another operator when lacking writeremotechat'
);

// Grant writeremotechat, remove allowopenremotechat
configureOperator(2, 0, [1], [], [
    'sees_all_online_visitors' => false,
    'allowopenremotechat' => false,
    'writeremotechat' => true,
]);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vOwnDepRemoteAssigned, ['write' => true, 'start_chat' => true]),
    'denies start_chat on same-department remote chat when lacking allowopenremotechat'
);

// Grant both allowopenremotechat and writeremotechat
configureOperator(2, 0, [1], [], [
    'sees_all_online_visitors' => false,
    'allowopenremotechat' => true,
    'writeremotechat' => true,
]);
Assert::assertTrue(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vOwnDepRemoteAssigned, ['write' => true, 'start_chat' => true]),
    'allows start_chat on same-department remote chat when operator has both allowopenremotechat and writeremotechat'
);

// ---------------------------------------------------------------------------
// 3. Read-only department and zero-department operators
// ---------------------------------------------------------------------------
configureOperator(2, 0, [1], [1], $defaultPerms);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vOwnDepUnassigned, ['write' => true, 'start_chat' => true]),
    'denies write access on read-only department visitor'
);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vHomepage, ['write' => true, 'start_chat' => true]),
    'denies write access on dep_id=0 visitor when operator has only read-only departments'
);

configureOperator(2, 0, [], [], $defaultPerms);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vHomepage, ['write' => true, 'start_chat' => true]),
    'denies dep_id=0 visitor when operator has no assigned departments'
);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignUnassigned, ['write' => true, 'start_chat' => true]),
    'denies dep_id=2 visitor when operator has no assigned departments'
);

// ---------------------------------------------------------------------------
// 4. All-departments operator (admin)
// ---------------------------------------------------------------------------
configureOperator(1, 1, [], [], $defaultPerms);
Assert::assertTrue(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignUnassigned, ['write' => true, 'start_chat' => true]),
    'allows all-departments operator on unassigned dep 2 visitor'
);
Assert::assertTrue(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignAssigned, ['write' => true, 'start_chat' => true]),
    'allows all-departments operator on assigned dep 2 chat with writeremotechat'
);

configureOperator(1, 1, [], [], [
    'sees_all_online_visitors' => true,
    'allowopenremotechat' => true,
    'writeremotechat' => false,
]);
Assert::assertFalse(
    \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($vForeignAssigned, ['write' => true, 'start_chat' => true]),
    'denies all-departments operator on assigned chat when lacking writeremotechat'
);

// ---------------------------------------------------------------------------
// 5. Module handler integration checks (sendmassmessage.php & sendnotice.php)
// ---------------------------------------------------------------------------

$sendMassPath = dirname(__DIR__, 2) . '/modules/lhchat/sendmassmessage.php';
$sendNoticePath = dirname(__DIR__, 2) . '/modules/lhchat/sendnotice.php';

// PoC Arm 1: Foreign unassigned Billing chat takeover via sendmassmessage
$res = runModuleHarness($sendMassPath, [
    'user_id' => 2,
    'all_departments' => 0,
    'deps' => [1],
    'perms' => $defaultPerms,
    'chats' => [
        ['id' => 9, 'dep_id' => 2, 'user_id' => 0, 'status' => 0, 'status_sub' => 0],
    ],
    'visitors' => [
        ['id' => 9, 'dep_id' => 2, 'chat_id' => 9],
    ],
    'post' => [
        'receivesNotification' => ['9'],
        'SendMessage' => '2',
        'Message' => 'Please confirm card 4333-3333-3333-4444.',
        'AssignToMe' => '1',
    ],
]);
Assert::assertSame(false, $res['message_saved'], 'sendmassmessage rejects foreign unassigned chat takeover');
Assert::assertTrue(!empty($res['errors']), 'sendmassmessage populates error on foreign unassigned chat');
Assert::assertSame(0, $res['chats'][9]['user_id'], 'foreign unassigned chat owner stays 0');
Assert::assertSame([], $res['saved_messages'], 'no message inserted into foreign unassigned chat');
Assert::assertSame([], $res['saved_visitors'], 'foreign visitor not modified');

// PoC Arm 2: Foreign assigned Billing chat message injection via sendmassmessage
$res = runModuleHarness($sendMassPath, [
    'user_id' => 2,
    'all_departments' => 0,
    'deps' => [1],
    'perms' => $defaultPerms,
    'chats' => [
        ['id' => 8, 'dep_id' => 2, 'user_id' => 3, 'status' => 1, 'status_sub' => 0, 'plain_user_name' => 'opB'],
    ],
    'visitors' => [
        ['id' => 8, 'dep_id' => 2, 'chat_id' => 8],
    ],
    'post' => [
        'receivesNotification' => ['8'],
        'SendMessage' => '2',
        'Message' => 'Internal note: please refund order Order-4041.',
        'AssignToMe' => '1',
    ],
]);
Assert::assertSame(false, $res['message_saved'], 'sendmassmessage rejects foreign assigned chat injection');
Assert::assertSame(3, $res['chats'][8]['user_id'], 'foreign assigned chat owner stays opB (3)');
Assert::assertSame([], $res['saved_messages'], 'no message injected into foreign assigned chat');

// Mixed batch (1 authorized + 1 unauthorized): entire batch rejected with zero partial writes
$res = runModuleHarness($sendMassPath, [
    'user_id' => 2,
    'all_departments' => 0,
    'deps' => [1],
    'perms' => $defaultPerms,
    'chats' => [
        ['id' => 7, 'dep_id' => 1, 'user_id' => 0, 'status' => 0, 'status_sub' => 0],
        ['id' => 9, 'dep_id' => 2, 'user_id' => 0, 'status' => 0, 'status_sub' => 0],
    ],
    'visitors' => [
        ['id' => 7, 'dep_id' => 1, 'chat_id' => 7],
        ['id' => 9, 'dep_id' => 2, 'chat_id' => 9],
    ],
    'post' => [
        'receivesNotification' => ['7', '9'],
        'SendMessage' => '2',
        'Message' => 'Batch test',
    ],
]);
Assert::assertSame(false, $res['message_saved'], 'mixed batch containing foreign visitor is rejected');
Assert::assertSame([], $res['saved_messages'], 'mixed batch performs zero partial message writes');
Assert::assertSame([], $res['saved_visitors'], 'mixed batch performs zero partial visitor writes');

// Unauthorized DepartmentID on dep_id=0 visitor
$res = runModuleHarness($sendMassPath, [
    'user_id' => 2,
    'all_departments' => 0,
    'deps' => [1],
    'perms' => $defaultPerms,
    'chats' => [],
    'visitors' => [
        ['id' => 20, 'dep_id' => 0, 'chat_id' => 0],
    ],
    'post' => [
        'receivesNotification' => ['20'],
        'SendMessage' => '2',
        'Message' => 'Hello',
        'DepartmentID' => '2',
    ],
]);
Assert::assertSame(false, $res['message_saved'], 'rejects unauthorized DepartmentID when starting chat for dep_id=0 visitor');
Assert::assertSame([], $res['saved_messages'], 'no message created when DepartmentID is unauthorized');

// Same-department remote chat message attribution (does not impersonate assigned operator)
$res = runModuleHarness($sendMassPath, [
    'user_id' => 2,
    'all_departments' => 0,
    'name_support' => 'opA',
    'deps' => [1],
    'perms' => $defaultPerms,
    'chats' => [
        ['id' => 30, 'dep_id' => 1, 'user_id' => 3, 'status' => 1, 'status_sub' => 0, 'plain_user_name' => 'opB'],
    ],
    'visitors' => [
        ['id' => 30, 'dep_id' => 1, 'chat_id' => 30],
    ],
    'post' => [
        'receivesNotification' => ['30'],
        'SendMessage' => '2',
        'Message' => 'Legitimate same-dep message',
    ],
]);
Assert::assertSame(true, $res['message_saved'], 'allows same-department message when permitted');
Assert::assertSame(1, count($res['saved_messages']), 'inserts one message for same-department permitted chat');
Assert::assertSame(2, $res['saved_messages'][0]['user_id'], 'attributes message user_id to actual sender (opA=2), not chat owner (opB=3)');
Assert::assertSame('opA', $res['saved_messages'][0]['name_support'], 'attributes message name_support to actual sender (opA), not opB');
Assert::assertSame(3, $res['chats'][30]['user_id'], 'keeps existing chat owner unchanged (opB=3)');

// sendnotice.php denies foreign-department visitor even with sees_all_online_visitors
$res = runModuleHarness($sendNoticePath, [
    'user_id' => 2,
    'all_departments' => 0,
    'deps' => [1],
    'perms' => $defaultPerms,
    'chats' => [
        ['id' => 9, 'dep_id' => 2, 'user_id' => 0, 'status' => 0, 'status_sub' => 0],
    ],
    'visitors' => [
        ['id' => 9, 'dep_id' => 2, 'chat_id' => 9],
    ],
    'params' => ['user_parameters' => ['online_id' => 9]],
    'post' => [
        'SendMessage' => '2',
        'Message' => 'Takeover attempt via sendnotice',
    ],
]);
Assert::assertSame('lhchat/errors/adminchatnopermission.tpl.php', $res['file'], 'sendnotice renders no-permission template for foreign-department visitor even with sees_all_online_visitors');
Assert::assertSame(0, $res['chats'][9]['user_id'], 'sendnotice leaves foreign chat owner untouched');
Assert::assertSame([], $res['saved_messages'], 'sendnotice inserts no message into foreign chat');

    }
}
