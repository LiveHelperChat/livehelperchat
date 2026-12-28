<?php

namespace Tests\Unit;

use LiveHelperChat\Mcp\Access;
use LiveHelperChat\Mcp\Rules;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * `permission/explorer` "Object access" tab. The rules answer for an arbitrary operator, so they have to
 * give the same answer as the core checks give for the logged operator.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class PermissionObjectAccessTest extends TestCase
{
    private const USER_ID = 2;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/fixtures/object_access_stubs.php';
    }

    private function operator(array $permissions, array $departments = [1], array $readOnly = [], $allDepartments = 0, $disabled = 0)
    {
        \setOp(self::USER_ID, $allDepartments, $departments, $readOnly, $permissions);
        \erLhcoreClassRole::$access = $permissions;

        $user = new \erLhcoreClassModelUser();
        $user->id = self::USER_ID;
        $user->all_departments = $allDepartments;
        $user->disabled = $disabled;
        $user->user_groups_id = [1];

        return \erLhcoreClassModelUser::$store[self::USER_ID] = $user;
    }

    private function allowed($user, $type, $id): array
    {
        $result = Rules::explore($user, $type, $id);
        $this->assertTrue($result['found'], $result['message']);

        return array_map(fn($action) => $action['allowed'], $result['actions']);
    }

    private function chat($id, $depId, $userId, $status = 1)
    {
        $chat = new \erLhcoreClassModelChat();
        $chat->id = $id;
        $chat->dep_id = $depId;
        $chat->user_id = $userId;
        $chat->status = $status;

        return \erLhcoreClassModelChat::$store[$id] = $chat;
    }

    private function chatFile(array $attributes)
    {
        $file = new \erLhcoreClassModelChatFile();
        foreach ($attributes + ['id' => 1, 'extension' => 'png', 'type' => 'image/png', 'width' => 500, 'height' => 500, 'meta_msg_array' => []] as $key => $value) {
            $file->$key = $value;
        }

        return \erLhcoreClassModelChatFile::$store[$file->id] = $file;
    }

    public function test_chat_access_matches_core_checks(): void
    {
        $optional = ['allowopenremotechat', 'allowopenclosedchats', 'writeremotechat'];
        $compared = 0;

        for ($mask = 0; $mask < 8; $mask++) {
            $permissions = ['lhchat' => ['use' => true]];
            foreach ($optional as $index => $function) {
                if ($mask & (1 << $index)) {
                    $permissions['lhchat'][$function] = true;
                }
            }

            foreach ([[[1], [], 0], [[1], [1], 0], [[], [], 0], [[0], [], 1]] as [$departments, $readOnly, $all]) {
                $user = $this->operator($permissions, $departments, $readOnly, $all);

                foreach ([0, 1, 2] as $depId) {
                    foreach ([0, self::USER_ID, 3] as $ownerId) {
                        foreach ([0, 1, 2, 4, 5] as $status) {
                            $chat = $this->chat(10, $depId, $ownerId, $status);
                            $read = \erLhcoreClassChat::hasAccessToRead($chat);
                            // Same condition as in `modules/lhchat/addmsgadmin.php`
                            $edit = $read && \erLhcoreClassChat::hasAccessToWrite($chat) &&
                                ($status == 4 || $ownerId == 0 || $ownerId == self::USER_ID || isset($permissions['lhchat']['writeremotechat']));

                            $this->assertSame(
                                ['read' => $read, 'edit' => $edit],
                                $this->allowed($user, 'chat', 10),
                                json_encode([$permissions, $departments, $readOnly, $all, $depId, $ownerId, $status])
                            );
                            $compared++;
                        }
                    }
                }
            }
        }

        $this->assertSame(1440, $compared);
    }

    public function test_directly_granted_permission_overrides_exclude_permission(): void
    {
        $access = ['*' => ['*' => true], 'lhchat' => ['use' => true], 'ex_perm' => ['lhchat' => ['use' => '', 'delete' => '']]];

        $this->assertTrue(Access::checkPermission($access, 'lhchat', 'use')['allowed']);
        $this->assertFalse(Access::checkPermission($access, 'lhchat', 'delete')['allowed']);
    }

    public function test_chat_file_of_chat(): void
    {
        $this->chat(10, 1, 0);
        $this->chat(20, 2, 3);
        $this->chatFile(['id' => 1, 'chat_id' => 10]);
        $this->chatFile(['id' => 2, 'chat_id' => 20]);
        $this->chatFile(['id' => 3, 'chat_id' => 20, 'persistent' => 1]);
        $this->chatFile(['id' => 4, 'chat_id' => 10, 'type' => 'text/html']);

        $user = $this->operator(['lhfile' => ['use_operator' => true]]);
        $this->assertSame(['read' => true, 'download' => true, 'edit' => true], $this->allowed($user, 'chat_file', 1));
        $this->assertSame(['read' => false, 'download' => false, 'edit' => false], $this->allowed($user, 'chat_file', 2));
        $this->assertSame(['read' => false, 'download' => true, 'edit' => false], $this->allowed($user, 'chat_file', 3), 'persistent files are downloadable');
        $this->assertFalse($this->allowed($user, 'chat_file', 4)['download'], 'mime type does not match');

        $user = $this->operator(['lhfile' => ['use_operator' => true]], [1], [1]);
        $this->assertSame(['read' => true, 'download' => true, 'edit' => false], $this->allowed($user, 'chat_file', 1), 'read only department');

        $user = $this->operator([]);
        $this->assertSame(['read' => false, 'download' => false, 'edit' => false], $this->allowed($user, 'chat_file', 1), 'use_operator is required');

        \erLhcoreClassModelChatConfig::$store['file_configuration'] = ['chat_file_policy_o' => 1];
        $this->assertTrue($this->allowed($user, 'chat_file', 1)['download'], 'policy requires only access to the chat');
        $this->assertFalse($this->allowed($user, 'chat_file', 3)['download'], 'persistent file does not matter for this policy');

        \erLhcoreClassModelChatConfig::$store['file_configuration'] = ['chat_file_policy_v' => 2];
        $this->assertTrue($this->allowed($user, 'chat_file', 2)['download'], 'files are public');
    }

    public function test_chat_file_without_chat(): void
    {
        $this->chatFile(['id' => 5, 'chat_id' => 0, 'user_id' => 3]);

        $user = $this->operator(['lhfile' => ['use_operator' => true]]);
        $this->assertSame(['read' => true, 'download' => true, 'edit' => false], $this->allowed($user, 'chat_file', 5));

        $user = $this->operator(['lhfile' => ['use_operator' => true, 'file_list' => true]]);
        $this->assertTrue($this->allowed($user, 'chat_file', 5)['edit']);

        $visitor = new \erLhcoreClassModelChatOnlineUser();
        $visitor->id = 7;
        $visitor->dep_id = 2;
        \erLhcoreClassModelChatOnlineUser::$store[7] = $visitor;
        $this->chatFile(['id' => 6, 'chat_id' => 0, 'online_user_id' => 7]);
        $this->assertFalse($this->allowed($user, 'chat_file', 6)['read'], 'visitor of a foreign department');
    }

    public function test_chat_image_verification(): void
    {
        \erLhcoreClassModelChatConfig::$store['file_configuration'] = ['img_download_policy' => 1];
        $this->chat(10, 1, 0);
        $this->chatFile(['id' => 1, 'chat_id' => 10]);
        $this->chatFile(['id' => 2, 'chat_id' => 10, 'meta_msg_array' => ['verified' => ['success' => true, 'sensitive' => true]]]);
        $this->chatFile(['id' => 3, 'chat_id' => 10, 'meta_msg_array' => ['verified' => ['success' => true]]]);
        $this->chatFile(['id' => 4, 'chat_id' => 10, 'width' => 50, 'height' => 50]);

        $download = fn($user) => array_map(fn($id) => $this->allowed($user, 'chat_file', $id)['download'], [1, 2, 3, 4]);

        $this->assertSame([false, false, true, true], $download($this->operator(['lhfile' => ['use_operator' => true]])));
        $this->assertSame([false, true, true, true], $download($this->operator(['lhfile' => ['use_operator' => true, 'download_verified' => true]])));
        $this->assertSame([true, true, true, true], $download($this->operator(['lhfile' => ['use_operator' => true, 'download_unverified' => true]])));
    }

    public function test_archived_chat_is_read_only(): void
    {
        $chat = $this->chat(30, 1, 0, 2);
        unset(\erLhcoreClassModelChat::$store[30]);
        \erLhcoreClassChatArcive::$store[30] = $chat;

        $user = $this->operator(['lhchat' => ['use' => true, 'allowopenclosedchats' => true]]);
        $this->assertSame(['read' => false, 'edit' => false], $this->allowed($user, 'chat', 30));

        $user = $this->operator(['lhchat' => ['allowopenclosedchats' => true], 'lhchatarchive' => ['archive' => true]]);
        $this->assertSame(['read' => true, 'edit' => false], $this->allowed($user, 'chat', 30));
    }

    public function test_mail_and_mail_file(): void
    {
        foreach ([1 => 1, 2 => 2] as $id => $depId) {
            $conv = new \erLhcoreClassModelMailconvConversation();
            $conv->id = $id;
            $conv->dep_id = $depId;
            \erLhcoreClassModelMailconvConversation::$store[$id] = $conv;

            $message = new \erLhcoreClassModelMailconvMessage();
            $message->conversation = $conv;
            \erLhcoreClassModelMailconvMessage::$store[$id] = $message;

            $file = new \erLhcoreClassModelMailconvFile();
            $file->id = $id;
            $file->message_id = $id;
            \erLhcoreClassModelMailconvFile::$store[$id] = $file;
        }

        $user = $this->operator(['lhmailconv' => ['use_admin' => true]]);
        $this->assertSame(['read' => true, 'download' => false, 'edit' => true], $this->allowed($user, 'mail', 1));
        $this->assertSame(['read' => true, 'download' => true], $this->allowed($user, 'mail_file', 1));
        $this->assertSame(['read' => false, 'download' => true], $this->allowed($user, 'mail_file', 2), 'by default conversation is not checked');

        \erLhcoreClassModelChatConfig::$store['file_configuration'] = ['mail_file_policy' => 1];
        $this->assertFalse($this->allowed($user, 'mail_file', 2)['download']);

        \erLhcoreClassModelChatConfig::$store['mailconv_options'] = ['file_download_mode' => 1, 'allowed_extensions_public' => 'jpg', 'allowed_extensions_restricted' => 'zip|exe'];
        $this->assertFalse($this->allowed($user, 'mail_file', 1)['download'], 'restricted extension');

        $user = $this->operator(['lhmailconv' => ['use_admin' => true, 'download_restricted' => true, 'can_download' => true]]);
        $this->assertTrue($this->allowed($user, 'mail_file', 1)['download']);
        $this->assertSame(['read' => true, 'download' => true, 'edit' => true], $this->allowed($user, 'mail', 1));
        $this->assertSame(['read' => false, 'download' => false, 'edit' => false], $this->allowed($user, 'mail', 2));
    }

    public function test_department(): void
    {
        $user = $this->operator(['lhdepartment' => ['list' => true]]);
        $this->assertSame(['read' => true, 'edit' => false], $this->allowed($user, 'department', 1));
        $this->assertSame(['read' => false, 'edit' => false], $this->allowed($user, 'department', 2));

        // Database driver can return department IDs as strings
        $user = $this->operator(['lhdepartment' => ['list' => true, 'edit' => true]], ['1']);
        $this->assertSame(['read' => true, 'edit' => true], $this->allowed($user, 'department', 1));

        $user = $this->operator(['lhdepartment' => ['list' => true, 'edit' => true, 'manageall' => true]]);
        $this->assertSame(['read' => true, 'edit' => true], $this->allowed($user, 'department', 2));
    }

    public function test_user(): void
    {
        foreach ([5 => 1, 6 => 2] as $id => $groupId) {
            $target = new \erLhcoreClassModelUser();
            $target->id = $id;
            $target->user_groups_id = [$groupId];
            \erLhcoreClassModelUser::$store[$id] = $target;
        }

        $user = $this->operator(['lhuser' => ['edituser' => true]]);
        $this->assertSame(['read' => true, 'edit' => true], $this->allowed($user, 'user', 5));
        $this->assertSame(['read' => true, 'edit' => false], $this->allowed($user, 'user', 6), 'foreign group can be viewed, but not saved');

        $user = $this->operator(['lhuser' => ['edituser' => true, 'editusergroupall' => true]]);
        $this->assertSame(['read' => true, 'edit' => true], $this->allowed($user, 'user', 6));

        $user = $this->operator(['lhuser' => ['userlist' => true]]);
        $this->assertSame(['read' => true, 'edit' => false], $this->allowed($user, 'user', 5));

        $user = $this->operator(['lhuser' => ['selfedit' => true]]);
        $this->assertSame(['read' => false, 'edit' => false], $this->allowed($user, 'user', 5));
        $this->assertSame(['read' => true, 'edit' => true], $this->allowed($user, 'user', self::USER_ID), 'own account');
    }

    public function test_files_in_mcp_tool(): void
    {
        $this->chat(10, 1, 0);
        $this->chat(20, 1, self::USER_ID);
        $this->chatFile(['id' => 1, 'chat_id' => 10]);
        $this->chatFile(['id' => 2, 'chat_id' => 20]);
        \erLhcoreClassModelMailconvFile::$store[1] = new \erLhcoreClassModelMailconvFile();

        $tools = new \LiveHelperChat\Mcp\Tools\AccessTools();
        $check = fn($action, $type, $id) => $tools->checkUserObjectAccess(self::USER_ID, $action, null, null, null, $type, $id)['allowed'];

        $this->operator(['lhfile' => ['use_operator' => true, 'file_delete_chat' => true], 'lhmailconv' => ['use_admin' => true]]);
        $this->assertTrue($check('download', 'chat_file', 1));
        $this->assertFalse($check('delete', 'chat_file', 1));
        $this->assertTrue($check('delete', 'chat_file', 2), 'file of own chat');
        $this->assertTrue($check('download', 'mail_file', 1));
        $this->assertFalse($check('edit', 'mail_file', 1), 'mail files can not be edited');

        $this->operator(['lhfile' => ['file_delete' => true]]);
        $this->assertTrue($check('delete', 'chat_file', 1));
        $this->assertFalse($check('download', 'chat_file', 1));
    }

    public function test_delete_of_chat_and_mail_in_mcp_tool(): void
    {
        $this->chat(10, 1, 0);
        $this->chat(20, 1, self::USER_ID);
        $this->chat(30, 2, 0);
        $archived = $this->chat(40, 1, 0);
        unset(\erLhcoreClassModelChat::$store[40]);
        \erLhcoreClassChatArcive::$store[40] = $archived;

        $tools = new \LiveHelperChat\Mcp\Tools\AccessTools();
        $chats = fn() => array_map(fn($id) => $tools->checkUserObjectAccess(self::USER_ID, 'delete', null, null, null, 'chat', $id)['allowed'], [10, 20, 30, 40]);

        $this->operator(['lhchat' => ['use' => true]]);
        $this->assertSame([false, false, false, false], $chats(), 'being able to open a chat is not enough');

        $this->operator(['lhchat' => ['use' => true, 'deletechat' => true]]);
        $this->assertSame([false, true, false, false], $chats(), 'only own chat');

        $this->operator(['lhchat' => ['use' => true, 'deleteglobalchat' => true]]);
        $this->assertSame([true, true, false, false], $chats(), 'access to the chat is still required');

        $this->operator(['lhchat' => ['use' => true, 'deleteglobalchat' => true]], [1], [1]);
        $this->assertSame([false, true, false, false], $chats(), 'read only department');

        $this->operator(['lhchatarchive' => ['configuration' => true]]);
        $this->assertSame([false, false, false, true], $chats(), 'archived chat');

        foreach ([1 => 1, 2 => 2] as $id => $depId) {
            $conv = new \erLhcoreClassModelMailconvConversation();
            $conv->id = $id;
            $conv->dep_id = $depId;
            \erLhcoreClassModelMailconvConversation::$store[$id] = $conv;
        }
        $mails = fn() => array_map(fn($id) => $tools->checkUserObjectAccess(self::USER_ID, 'delete', null, null, null, 'mail', $id)['allowed'], [1, 2]);

        $this->operator(['lhmailconv' => ['use_admin' => true]]);
        $this->assertSame([false, false], $mails());

        $this->operator(['lhmailconv' => ['use_admin' => true, 'delete_conversation' => true]]);
        $this->assertSame([true, false], $mails());

        $this->operator(['lhmailconv' => ['use_admin' => true, 'delete_conversation' => true]], [1], [1]);
        $this->assertSame([false, false], $mails(), 'read only department');
    }

    public static function listTypes(): array
    {
        return [
            'chats' => ['chat_list', 'lhchat', 'use', 'chats', 'lh_chat', [0, 1, 2, 5, 4]],
            'mails' => ['mail_list', 'lhmailconv', 'use_admin', 'mails', 'lhc_mailconv_conversation', [0, 1, 2]],
        ];
    }

    /** Compares with the SQL condition `chat/list` and `mailconv/conversations` add for the logged operator. */
    #[\PHPUnit\Framework\Attributes\DataProvider('listTypes')]
    public function test_list_scope_matches_list_filter($type, $module, $use, $scope, $table, $statuses): void
    {
        $own = '(`user_id` = 2)';
        $ownPending = '(`user_id` = 2 OR (`user_id` = 0 AND `status` = 0))';

        for ($mask = 0; $mask < 8; $mask++) {
            $permissions = [$module => [$use => true]];
            foreach (['list_all_', 'list_my_', 'list_pending_'] as $index => $function) {
                if ($mask & (1 << $index)) {
                    $permissions[$module][$function . $scope] = true;
                }
            }

            foreach ([[[3, 1], 0], [[], 0], [[0], 1]] as [$departments, $all]) {
                $user = $this->operator($permissions, $departments, [], $all);
                $filter = \erLhcoreClassChat::getDepartmentLimitation($table, ['check_list_permissions' => true, 'check_list_scope' => $scope]);

                $result = Rules::exploreList($user, $type);
                $message = json_encode([$permissions, $departments, $all, $filter]);

                $this->assertSame($statuses, array_keys($result['statuses']), $message);
                $this->assertSame($filter !== false, $result['visible'], $message);
                $this->assertSame($filter === false, !empty($result['reasons']), $message);
                $this->assertSame($all == 1, $result['all_departments'], $message);
                $this->assertSame($all == 1 ? [] : $departments, $result['department_ids'], $message);

                foreach ($result['statuses'] as $status => $owners) {
                    $seesAll = $filter !== false && !str_contains((string)$filter, 'user_id');
                    $this->assertSame([
                        'own' => $filter !== false,
                        'unassigned' => $seesAll || ($status === 0 && str_contains((string)$filter, $ownPending)),
                        'other' => $seesAll,
                    ], $owners, $message . ' status ' . $status);
                }

                if ($filter !== false && !isset($permissions[$module]['list_all_' . $scope])) {
                    $this->assertStringContainsString(isset($permissions[$module]['list_pending_' . $scope]) ? $ownPending : $own, $filter);
                }
            }
        }
    }

    public function test_list_scope_departments_and_gates(): void
    {
        $permissions = ['lhchat' => ['use' => true, 'list_all_chats' => true]];

        $result = Rules::exploreList($this->operator($permissions, ['-1', '4', '4', '5'], ['5']), 'chat_list');
        $this->assertSame([4, 5], $result['department_ids']);
        $this->assertSame([5], $result['read_only_department_ids']);
        $this->assertTrue($result['visible']);

        $result = Rules::exploreList($this->operator($permissions, [-1]), 'chat_list');
        $this->assertFalse($result['visible'], 'service record is not a department');

        $result = Rules::exploreList($this->operator(['lhchat' => ['list_all_chats' => true]]), 'chat_list');
        $this->assertFalse($result['visible'], 'module permission is required');
        $this->assertStringContainsString('lhchat/use', implode(' ', $result['reasons']));

        $result = Rules::exploreList($this->operator($permissions, [1], [], 0, 1), 'chat_list');
        $this->assertFalse($result['visible'], 'disabled account');
        $this->assertStringContainsString('disabled', implode(' ', $result['reasons']));

        $this->assertFalse(Rules::exploreList($this->operator($permissions), 'mail_list')['visible'], 'chat permissions do not affect mails');
    }

    public function test_disabled_operator_and_missing_object(): void
    {
        $this->chat(10, 1, 0);
        $user = $this->operator(['*' => ['*' => true]], [0], [], 1, 1);
        $result = Rules::explore($user, 'chat', 10);

        $this->assertFalse($result['actions']['read']['allowed']);
        $this->assertStringContainsString('disabled', implode(' ', $result['actions']['read']['reasons']));

        foreach (array_keys(Rules::explorerTypes()) as $type) {
            if ($type !== 'mail') { // Archive lookup requires a database
                $this->assertFalse(Rules::explore($user, $type, 999)['found'], $type);
            }
        }
    }
}
