<?php

namespace LiveHelperChat\Mcp;

/**
 * Object level access rules used by the `check_user_object_access` MCP tool.
 *
 * Every rule receives ($userId, $objectId, $action, $accessArray, $user) and returns an array of
 * check entries built with `Access::checkEntry()`.
 *
 * Rules must never put internal details into their output - no titles, user names, chat nicks,
 * department names, message bodies or e-mail addresses. Only numeric identifiers, booleans and
 * generic placeholders (`Department #12`) belong into `details`/`explain`, they end up in the output
 * of the `check_user_object_access` tool verbatim.
 *
 * Extensions can register their own types with the `ai_mcp.object_access_rules` event:
 *
 *     $dispatcher->listen('ai_mcp.object_access_rules', function($params) {
 *         $params['rules']['my_object'] = array(MyRules::class, 'myObject');
 *     });
 */
class Rules
{
    /** Registry of the object types the MCP tool knows how to diagnose. */
    public static function registry()
    {
        $rules = array(
            'department' => array(self::class, 'department'),
            'user' => array(self::class, 'user'),
            'chat' => array(self::class, 'chat'),
            'mail' => array(self::class, 'mail'),
            'chat_file' => array(self::class, 'chatFile'),
            'mail_file' => array(self::class, 'mailFile'),
            'canned_msg_replace' => array(self::class, 'cannedMsgReplace'),
        );

        \erLhcoreClassChatEventDispatcher::getInstance()->dispatch('ai_mcp.object_access_rules', array('rules' => & $rules));

        return $rules;
    }

    /**
     * Mirrors `modules/lhdepartment/edit.php` - `lhdepartment`/`manageall` or the department has to be assigned to the user.
     */
    public static function department($userId, $objectId, $action, $accessArray, $user)
    {
        $department = \erLhcoreClassModelDepartament::fetch($objectId);

        if (!($department instanceof \erLhcoreClassModelDepartament)) {
            return array(Access::checkEntry('object.exists', false, 'Department #' . $objectId . ' was not found.'));
        }

        $checks = array(Access::accountCheck($user));

        $manageAll = Access::checkPermission($accessArray, 'lhdepartment', 'manageall', 'Allow user to manage all departments, not only assigned to him', array('group' => 'access'));
        $checks[] = $manageAll;

        if (!$manageAll['allowed']) {
            $userDepartments = \erLhcoreClassUserDep::parseUserDepartmetnsForFilter($userId, $user->cache_version);

            $checks[] = Access::checkEntry(
                'scope.assigned_department',
                $userDepartments === true || in_array((int)$objectId, array_map('intval', (array)$userDepartments), true),
                $userDepartments === true
                    ? 'User is assigned to all departments.'
                    : 'User departments: [' . implode(', ', (array)$userDepartments) . '], department #' . $objectId . '.',
                'Without `lhdepartment`/`manageall` an operator can only work with departments assigned to him.',
                array('group' => 'access')
            );
        }

        if ($action == 'delete') {
            $checks[] = Access::checkPermission($accessArray, 'lhdepartment', 'delete', 'Allow to delete departments', array('group' => 'delete'));
            $checks[] = Access::checkEntry(
                'object.can_delete',
                $department->can_delete == true,
                $department->can_delete == true ? 'Department can be deleted.' : 'Department cannot be deleted, it still has chats or it is the default department.',
                'Department #1 is never deletable.',
                array('group' => 'delete')
            );
        }

        return $checks;
    }

    /**
     * Mirrors `modules/lhuser/edit.php` - `lhuser`/`editusergroupall` or the target account has to be inside the operated groups.
     *
     * Groups limit only saving, account itself can be viewed by anyone who has `lhuser`/`edituser` or `lhuser`/`userlist`.
     */
    public static function user($userId, $objectId, $action, $accessArray, $user)
    {
        $target = \erLhcoreClassModelUser::fetch($objectId);

        if (!($target instanceof \erLhcoreClassModelUser)) {
            return array(Access::checkEntry('object.exists', false, 'User #' . $objectId . ' was not found.'));
        }

        $checks = array(Access::accountCheck($user));
        $targetGroups = array_values((array)$target->user_groups_id);

        $checks[] = Access::checkEntry(
            'object.self',
            $userId == $objectId,
            $userId == $objectId
                ? 'Operator is editing his own account.'
                : 'Operator #' . $userId . ' is editing account #' . $objectId . '.',
            'Own account edit is granted by `lhuser`/`selfedit`.',
            array('affects' => false)
        );

        if ($action != 'delete') {
            $module = array('group' => 'module');
            $checks[] = Access::checkPermission($accessArray, 'lhuser', 'edituser', 'Allow user to edit another user', $module);
            if ($action != 'edit') {
                $checks[] = Access::checkPermission($accessArray, 'lhuser', 'userlist', 'Allow user to list users', $module);
            }
            if ($userId == $objectId) {
                $checks[] = Access::checkPermission($accessArray, 'lhuser', 'selfedit', 'Allow user to edit their own data', $module);
            }
        }

        $affects = $action == 'edit' || $action == 'delete';
        $canEditGroups = \erLhcoreClassGroupRole::canEditUserGroups($user, $target);

        if ($canEditGroups === true) {
            $checks[] = Access::checkEntry(
                'scope.user_groups',
                true,
                'Operator can work with all groups of this account (`lhuser`/`editusergroupall` or all groups are accessible).',
                'Allow user to edit other user groups even if they are not a member of it.',
                array('group' => 'groups', 'affects' => $affects)
            );
        } else {
            $groups = \erLhcoreClassGroupRole::getGroupsAccessedByUser($user);
            $groupsRead = array_merge($groups['groups'], \erLhcoreClassGroupRole::getGroupsAccessedByUser($target)['read']);

            $checks[] = Access::checkPermission($accessArray, 'lhuser', 'editusergroupall', 'Allow user to edit other user groups even if they are not a member of it.', array('group' => 'groups', 'affects' => $affects));
            $checks[] = Access::checkEntry(
                'scope.user_groups.write',
                empty(array_diff($targetGroups, $groups['groups'])),
                'Operator can write groups [' . implode(', ', $groups['groups']) . '], account groups [' . implode(', ', $targetGroups) . '].',
                'Without `editusergroupall` the account groups have to be inside the groups the operator can work with.',
                array('group' => 'groups', 'affects' => $affects)
            );
            $checks[] = Access::checkEntry(
                'scope.user_groups.read',
                empty(array_diff($targetGroups, $groupsRead)),
                'Groups with read access: [' . implode(', ', $groupsRead) . '].',
                'Read only access to the groups is not enough to save the account.',
                array('affects' => false)
            );
        }

        if ($action == 'delete') {
            $checks[] = Access::checkPermission($accessArray, 'lhuser', 'deleteuser', 'Allow user to delete another user', array('group' => 'delete'));
        }

        return $checks;
    }

    /** Mirrors `erLhcoreClassChat::hasAccessToRead()`/`hasAccessToWrite()` for an arbitrary user. */
    public static function chat($userId, $objectId, $action, $accessArray, $user)
    {
        list($chat, $isArchive) = self::fetchChat($objectId);

        if ($chat === null) {
            return array(Access::checkEntry('object.exists', false, 'Chat #' . $objectId . ' was not found.'));
        }

        if ($action === 'delete') {
            return self::chatDelete($userId, $chat, $accessArray, $user, $isArchive);
        }

        $access = Access::chatAccess($userId, $chat, $action, $accessArray, $user, $isArchive);

        $checks = $access['checks'];
        $checks[] = Access::checkEntry(
            'chat.' . ($action == 'edit' ? 'write' : 'read') . '_access',
            $access['allowed'],
            empty($access['reasons']) ? 'All chat access conditions are satisfied.' : implode(' ', $access['reasons']),
            'Chat department has to be assigned to the operator (or the operator has to have access to all departments) and read only departments cannot be replied in.'
        );

        return $checks;
    }

    /** Mirrors `modules/lhmailconv/single.php`, `conversations.php`, and `loadmainconv.php` for an arbitrary user. */
    public static function mail($userId, $objectId, $action, $accessArray, $user)
    {
        $conv = \erLhcoreClassModelMailconvConversation::fetch($objectId);
        $isArchive = false;

        if (!($conv instanceof \erLhcoreClassModelMailconvConversation)) {
            $mailData = \LiveHelperChat\mailConv\Archive\Archive::fetchMailById($objectId);
            if (isset($mailData['mail']) && $mailData['mail'] instanceof \erLhcoreClassModelMailconvConversation) {
                $conv = $mailData['mail'];
                $isArchive = true;
            }
        }

        if (!($conv instanceof \erLhcoreClassModelMailconvConversation)) {
            return array(Access::checkEntry('object.exists', false, 'Email conversation #' . $objectId . ' was not found.'));
        }

        // Same permission the back office requires to show the delete action
        if ($action === 'delete') {
            $access = Access::mailAccess($userId, $conv, 'view', $accessArray, $user, $isArchive);

            return array(
                Access::accountCheck($user),
                self::readAccessCheck('mail.read_access', $access),
                self::writeAccessCheck('mail.write_access', $access, $conv->dep_id),
                Access::checkPermission($accessArray, 'lhmailconv', 'delete_conversation', 'Permission to delete conversation'),
            );
        }

        $access = Access::mailAccess($userId, $conv, $action, $accessArray, $user, $isArchive);

        $checks = $access['checks'];
        $checks[] = Access::checkEntry(
            'mail.' . ($action == 'edit' ? 'write' : ($action == 'see' ? 'list' : 'read')) . '_access',
            $access['allowed'],
            empty($access['reasons']) ? 'All email conversation access conditions are satisfied.' : implode(' ', $access['reasons']),
            'Requires `lhmailconv`/`use_admin`, department assignment (or all departments), list/open permissions, and non-read-only department for replying.'
        );

        if ($action == 'download') {
            $checks[] = Access::checkPermission($accessArray, 'lhmailconv', 'can_download', 'Allow operator to download raw mail message.');
        }

        return $checks;
    }

    /**
     * Mirrors `modules/lhcannedmsg/editreplace.php` - sensitive replaceable variables require an extra permission.
     */
    public static function cannedMsgReplace($userId, $objectId, $action, $accessArray, $user)
    {
        $item = \erLhcoreClassModelCannedMsgReplace::fetch($objectId);

        if (!($item instanceof \erLhcoreClassModelCannedMsgReplace)) {
            return array(Access::checkEntry('object.exists', false, 'Replaceable variable #' . $objectId . ' was not found.'));
        }

        $restricted = !empty($item->configuration_array['restricted_access']);

        if (!$restricted) {
            return array(
                Access::accountCheck($user),
                Access::checkEntry(
                    'object.restricted_access',
                    true,
                    'The variable is not marked as restricted, no extra permission is required.',
                    'Restricted variables may contain sensitive data and are limited to `lhcannedmsg`/`use_replace_sensitive`.',
                    array('affects' => false)
                )
            );
        }

        return array(
            Access::accountCheck($user),
            Access::checkEntry('object.restricted_access', true, 'The variable is marked as restricted.', '', array('affects' => false)),
            Access::checkPermission($accessArray, 'lhcannedmsg', 'use_replace_sensitive', 'Allow operator manage sensitive replaceable variables'),
        );
    }

    /**
     * Object types of the `permission/explorer` "Object access" tab.
     *
     * `permissions` lists the permission required by the controller of that action, on top of the object rule.
     */
    public static function explorerTypes()
    {
        return array(
            'chat_file' => array(
                'rule' => array(self::class, 'chatFile'),
                'actions' => array('read', 'download', 'edit'),
            ),
            'mail_file' => array(
                'rule' => array(self::class, 'mailFile'),
                'actions' => array('read', 'download'),
            ),
            'chat' => array(
                'rule' => array(self::class, 'chat'),
                'actions' => array('read', 'edit'),
            ),
            'mail' => array(
                'rule' => array(self::class, 'mail'),
                'actions' => array('read', 'download', 'edit'),
            ),
            'user' => array(
                'rule' => array(self::class, 'user'),
                'actions' => array('read', 'edit'),
            ),
            'department' => array(
                'rule' => array(self::class, 'department'),
                'actions' => array('read', 'edit'),
                'permissions' => array(
                    'read' => array('lhdepartment', 'list', 'Access to list departments'),
                    'edit' => array('lhdepartment', 'edit', 'Permission to edit department'),
                ),
            ),
        );
    }

    /** List types of the `permission/explorer` "Object access" tab => scope of `Access::listScope()`. */
    public static function explorerListTypes()
    {
        return array(
            'chat_list' => 'chats',
            'mail_list' => 'mails',
        );
    }

    /** What the given operator would see in the list, see `Access::listScope()`. */
    public static function exploreList($user, $listType)
    {
        $userId = (int)$user->id;

        return Access::listScope($userId, self::explorerListTypes()[$listType], \erLhcoreClassRole::accessArrayByUserID($userId), $user);
    }

    /**
     * Evaluates every action the object type supports for the given operator.
     *
     * @return array{found:bool,message:string,actions:array<string,array{allowed:bool,reasons:array<int,string>,checks:array<int,array<string,mixed>>}>}
     */
    public static function explore($user, $objectType, $objectId)
    {
        $type = self::explorerTypes()[$objectType];
        $userId = (int)$user->id;
        $accessArray = \erLhcoreClassRole::accessArrayByUserID($userId);

        $result = array('found' => true, 'message' => '', 'actions' => array());

        foreach ($type['actions'] as $action) {
            $checks = call_user_func($type['rule'], $userId, (int)$objectId, $action === 'read' ? 'view' : $action, $accessArray, $user);

            if ($checks[0]['requirement'] === 'object.exists' && $checks[0]['allowed'] === false) {
                return array('found' => false, 'message' => $checks[0]['details'], 'actions' => array());
            }

            if (isset($type['permissions'][$action])) {
                list($module, $function, $explain) = $type['permissions'][$action];
                array_splice($checks, 1, 0, array(Access::checkPermission($accessArray, $module, $function, $explain)));
            }

            $result['actions'][$action] = array(
                'allowed' => Access::verdict($checks) === true,
                'reasons' => self::failedReasons($checks),
                'checks' => $checks,
            );
        }

        return $result;
    }

    /** Details of the checks which made `Access::verdict()` negative. */
    private static function failedReasons($checks)
    {
        $groups = array();

        foreach ($checks as $check) {
            if (!isset($check['affects']) || $check['affects'] !== false) {
                $groups[isset($check['group']) ? $check['group'] : $check['requirement']][] = $check;
            }
        }

        $reasons = array();

        foreach ($groups as $group) {
            if (!in_array(true, array_column($group, 'allowed'), true)) {
                foreach ($group as $check) {
                    $reasons[] = '`' . $check['requirement'] . '` - ' . $check['details'];
                }
            }
        }

        return $reasons;
    }

    /** Returns array(chat or null, is archived). */
    private static function fetchChat($chatId)
    {
        $chat = \erLhcoreClassModelChat::fetch($chatId);

        if ($chat instanceof \erLhcoreClassModelChat) {
            return array($chat, false);
        }

        try {
            $archiveData = \erLhcoreClassChatArcive::fetchChatById((int)$chatId);
        } catch (\Exception $e) {
            $archiveData = null; // In archive range, but the chat itself does not exist
        }

        if (isset($archiveData['chat']) && $archiveData['chat'] instanceof \erLhcoreClassModelChat) {
            return array($archiveData['chat'], true);
        }

        return array(null, false);
    }

    /**
     * The part of `erLhcoreClassUser` the file helpers use, answered for an arbitrary operator
     * instead of the logged one.
     */
    private static function userContext($userId, $accessArray, $user)
    {
        return new class($userId, $accessArray, $user->cache_version) {
            private $userId;
            private $accessArray;
            public $cache_version;

            public function __construct($userId, $accessArray, $cacheVersion)
            {
                $this->userId = $userId;
                $this->accessArray = $accessArray;
                $this->cache_version = $cacheVersion;
            }

            public function getUserID()
            {
                return $this->userId;
            }

            public function hasAccessTo($module, $function)
            {
                return Access::checkPermission($this->accessArray, $module, $function)['allowed'];
            }
        };
    }

    /**
     * Chat files.
     *  - `view` - `modules/lhfile/chatfileslist.php`, `lhfile`/`use_operator` + `Helpers\Chat\File::hasAccessToFile()`
     *  - `edit` - `modules/lhfile/edit.php`, the same with write access
     *  - `download` - `modules/lhfile/downloadfile.php`
     *  - `delete` - `modules/lhfile/delete.php` and `modules/lhfile/deletechatfile.php`
     */
    public static function chatFile($userId, $objectId, $action, $accessArray, $user)
    {
        $file = \erLhcoreClassModelChatFile::fetch($objectId);

        if (!($file instanceof \erLhcoreClassModelChatFile)) {
            return array(Access::checkEntry('object.exists', false, 'Chat file #' . $objectId . ' was not found.'));
        }

        list($chat, $isArchive) = (int)$file->chat_id > 0 ? self::fetchChat($file->chat_id) : array(null, false);
        $chatAccess = $chat !== null ? Access::chatAccess($userId, $chat, 'view', $accessArray, $user, $isArchive) : null;

        $checks = array(
            Access::accountCheck($user),
            Access::checkEntry(
                'object.relation',
                true,
                'Chat #' . (int)$file->chat_id . ($isArchive ? ' (archived)' : ((int)$file->chat_id > 0 && $chat === null ? ' (not found)' : '')) . ', online visitor #' . (int)$file->online_user_id . ', uploaded by operator #' . (int)$file->user_id . '.',
                '',
                array('affects' => false)
            )
        );

        if ($action === 'download') {
            return array_merge($checks, self::chatFileDownload($userId, $file, $chat, $chatAccess, $accessArray));
        }

        if ($action === 'delete') {
            $isOwner = (int)$file->user_id === (int)$userId || ($chat !== null && !$isArchive && (int)$chat->user_id === (int)$userId);
            $deleteOwn = Access::checkPermission($accessArray, 'lhfile', 'file_delete_chat', 'Allow operators to delete their chat files');
            $group = array('group' => 'delete');

            $checks[] = Access::checkPermission($accessArray, 'lhfile', 'file_delete', 'Allow operators to delete all files', $group);
            $checks[] = Access::checkEntry(
                'file.delete_own',
                $deleteOwn['allowed'] && $isOwner,
                ($isOwner ? 'File or its chat belongs to the operator.' : 'Neither the file nor its chat belongs to the operator.') . ' `lhfile`/`file_delete_chat`: ' . $deleteOwn['details'],
                'Own files and files of own chats can be deleted with `lhfile`/`file_delete_chat`.',
                $group
            );

            return $checks;
        }

        $write = $action === 'edit';

        $checks[] = Access::checkPermission($accessArray, 'lhfile', 'use_operator', 'Allow operators to send files to visitor');

        if ($chatAccess !== null) {
            $checks[] = self::readAccessCheck('chat.read_access', $chatAccess);

            if ($write) {
                $checks[] = self::writeAccessCheck('chat.write_access', $chatAccess, $chat->dep_id);
            }
        } else {
            $hasAccess = \LiveHelperChat\Helpers\Chat\File::hasAccessToFile($file, array(
                'current_user' => self::userContext($userId, $accessArray, $user),
                'write' => $write
            ));

            if ((int)$file->chat_id > 0) {
                $explain = 'Chat of the file does not exist, access to all departments or being the uploader is required.';
            } elseif ((int)$file->online_user_id > 0) {
                $explain = 'Access to the online visitor of the file is required (department of the visitor or `lhchat`/`sees_all_online_visitors`).';
            } else {
                $explain = $write
                    ? 'File does not belong to a chat, access to all departments, being the uploader or `lhfile`/`file_list` is required.'
                    : 'File does not belong to a chat, no access to a chat is required.';
            }

            $checks[] = Access::checkEntry('file.' . ($write ? 'write' : 'read') . '_access', $hasAccess, $explain);
        }

        return $checks;
    }

    private static function chatFileDownload($userId, $file, $chat, $chatAccess, $accessArray)
    {
        $fileData = (array)\erLhcoreClassModelChatConfig::fetch('file_configuration')->data;
        $visitorPolicy = isset($fileData['chat_file_policy_v']) ? (int)$fileData['chat_file_policy_v'] : 0;
        $operatorPolicy = isset($fileData['chat_file_policy_o']) ? (int)$fileData['chat_file_policy_o'] : 0;

        $checks = array();
        $operatorRequest = false;

        if ((int)$file->chat_id <= 0) {
            $checks[] = Access::checkEntry('file.policy', true, 'File does not belong to a chat, anyone who has a link can download it.');
        } elseif ($visitorPolicy === 2) {
            $checks[] = Access::checkEntry('file.policy', true, 'Visitor files policy allows to download chat files for anyone who has a link.');
        } elseif ($operatorPolicy === 1) {
            $operatorRequest = true;
            $checks[] = Access::checkEntry('file.policy', true, 'Operator files policy requires read access to the chat.', '', array('affects' => false));
            $checks[] = $chatAccess !== null
                ? self::readAccessCheck('chat.read_access', $chatAccess)
                : Access::checkEntry('chat.read_access', false, 'Chat #' . (int)$file->chat_id . ' was not found.');
        } else {
            $operatorRequest = true;
            $checks[] = Access::checkEntry('file.policy', true, 'Operator files policy requires `lhfile`/`use_operator` and one of: persistent file, own file, chat which does not exist anymore or read access to the chat.', '', array('affects' => false));
            $checks[] = Access::checkPermission($accessArray, 'lhfile', 'use_operator', 'Allow operators to send files to visitor');

            $group = array('group' => 'file_access');
            $checks[] = Access::checkEntry('file.persistent', $file->persistent == 1, $file->persistent == 1 ? 'File is persistent.' : 'File is not persistent.', '', $group);
            $checks[] = Access::checkEntry('file.owner', (int)$file->user_id === (int)$userId, 'File was uploaded by operator #' . (int)$file->user_id . '.', '', $group);
            $checks[] = $chatAccess !== null
                ? self::readAccessCheck('chat.read_access', $chatAccess, $group)
                : Access::checkEntry('chat.read_access', true, 'Chat #' . (int)$file->chat_id . ' does not exist anymore.', '', $group);
        }

        // Verification of the images sent by visitors
        if (
            $operatorRequest === true && (int)$file->user_id === 0 &&
            in_array($file->extension, array('jfif', 'jpg', 'jpeg', 'png')) &&
            isset($fileData['img_download_policy']) && $fileData['img_download_policy'] == 1
        ) {
            $minDim = isset($fileData['img_verify_min_dim']) ? (int)$fileData['img_verify_min_dim'] : 100;

            if ($file->width > $minDim || $file->height > $minDim) {
                $checks = array_merge($checks, self::imageVerificationChecks('lhfile', $file, $accessArray));
            }
        }

        $expectedMime = \erLhcoreClassChatWebhookIncoming::getExtensionByMime($file->extension, true);

        $checks[] = Access::checkEntry(
            'file.mime_type',
            $expectedMime !== null && $expectedMime === $file->type,
            'Stored file type ' . ($expectedMime !== null && $expectedMime === $file->type ? 'matches' : 'does not match') . ' `' . $file->extension . '` extension.',
            'File with a not matching or unknown type can not be downloaded by anyone.'
        );

        return $checks;
    }

    /**
     * Mail attachments. They can not be edited in the back office.
     *  - `view` - `modules/lhfile/editmail.php` (`lhfile`/`file_list_mail`) or the conversation itself
     *  - `download` - `modules/lhmailconv/inlinedownload.php`
     */
    public static function mailFile($userId, $objectId, $action, $accessArray, $user)
    {
        $file = \erLhcoreClassModelMailconvFile::fetch($objectId);

        if (!($file instanceof \erLhcoreClassModelMailconvFile)) {
            return array(Access::checkEntry('object.exists', false, 'Mail file #' . $objectId . ' was not found. Files of archived mails can not be checked by their ID.'));
        }

        if ($action === 'edit' || $action === 'delete') {
            return array(Access::checkEntry('action.supported', false, 'Mail files can not be edited or deleted in the back office.'));
        }

        $message = \erLhcoreClassModelMailconvMessage::fetch($file->message_id);
        $conv = $message instanceof \erLhcoreClassModelMailconvMessage ? $message->conversation : null;
        $convAccess = $conv instanceof \erLhcoreClassModelMailconvConversation ? Access::mailAccess($userId, $conv, 'view', $accessArray, $user) : null;

        $useAdmin = Access::checkPermission($accessArray, 'lhmailconv', 'use_admin', 'Permission to use mail conversation module');

        $checks = array(
            Access::accountCheck($user),
            Access::checkEntry(
                'object.relation',
                true,
                'Message #' . (int)$file->message_id . ', conversation ' . ($convAccess !== null ? '#' . (int)$conv->id : 'was not found') . '.',
                '',
                array('affects' => false)
            )
        );

        if ($action === 'download') {
            $checks[] = $useAdmin;
            return array_merge($checks, self::mailFileDownload($file, $convAccess, $accessArray));
        }

        $group = array('group' => 'access');
        $checks[] = Access::checkPermission($accessArray, 'lhfile', 'file_list_mail', 'Allow to list mail messages files', $group);
        $checks[] = $convAccess !== null
            ? Access::checkEntry(
                'mail.open',
                $convAccess['allowed'],
                $convAccess['allowed'] ? 'Operator can open the conversation of the file.' : 'Operator can not open the conversation of the file. ' . implode(' ', $convAccess['reasons']),
                '',
                $group
            )
            : Access::checkEntry('mail.open', false, 'Conversation of the file was not found.', '', $group);

        return $checks;
    }

    private static function mailFileDownload($file, $convAccess, $accessArray)
    {
        $fileData = (array)\erLhcoreClassModelChatConfig::fetch('file_configuration')->data;
        $mailOptions = (array)\erLhcoreClassModelChatConfig::fetch('mailconv_options')->data;

        $checks = array();
        $extension = strtolower((string)$file->extension);
        $fileOnDisk = file_exists($file->file_path_server);

        // Restrictions by file extension
        if (
            isset($mailOptions['file_download_mode']) && $mailOptions['file_download_mode'] == 1 &&
            (isset($mailOptions['allowed_extensions_public']) || isset($mailOptions['allowed_extensions_restricted']))
        ) {
            $public = isset($mailOptions['allowed_extensions_public']) ? explode('|', strtolower($mailOptions['allowed_extensions_public'])) : array();
            $restricted = isset($mailOptions['allowed_extensions_restricted']) ? explode('|', strtolower($mailOptions['allowed_extensions_restricted'])) : array();

            $downloadRestricted = Access::checkPermission($accessArray, 'lhmailconv', 'download_restricted', 'Allow operators to download restricted file types');

            if (in_array($extension, $public)) {
                $checks[] = Access::checkEntry('file.extension', true, 'Extension `' . $extension . '` is allowed for all operators.');
            } elseif (in_array($extension, $restricted)) {
                $checks[] = Access::checkEntry('file.extension', true, 'Extension `' . $extension . '` is restricted, `lhmailconv`/`download_restricted` is required.', '', array('affects' => false));
                $checks[] = $downloadRestricted;
            } else {
                $checks[] = Access::checkEntry('file.extension', false, 'Extension `' . $extension . '` is not allowed to be downloaded by anyone.');
            }

            if ($extension === 'pdf' && !$downloadRestricted['allowed'] && isset($mailOptions['check_suspicious_pdf']) && $mailOptions['check_suspicious_pdf'] == 1) {
                if ($fileOnDisk) {
                    $validPDF = \LiveHelperChat\mailConv\helpers\ValidationHelper::isValidPDF($file->file_path_server);
                    $checks[] = Access::checkEntry(
                        'file.pdf_content',
                        $validPDF,
                        $validPDF ? 'PDF has no suspicious content.' : 'PDF contains suspicious content, `lhmailconv`/`download_restricted` is required.'
                    );
                } else {
                    $checks[] = Access::checkEntry('file.pdf_content', false, 'PDF content was not checked, file is not fetched from the mail server yet. Download is denied if suspicious content is found.', '', array('affects' => false));
                }
            }
        }

        // Compared the same way as in `inlinedownload.php`
        if (isset($fileData['mail_file_policy']) && $fileData['mail_file_policy'] === 1) {
            $checks[] = $convAccess !== null
                ? self::readAccessCheck('mail.read_access', $convAccess)
                : Access::checkEntry('mail.read_access', false, 'Conversation of the file was not found.');
        } else {
            $checks[] = Access::checkEntry('file.policy', true, 'Mail files policy does not require access to the conversation, any operator with `lhmailconv`/`use_admin` can download the file.', '', array('affects' => false));
        }

        // Verification of the images
        if (
            isset($fileData['mail_img_download_policy']) && $fileData['mail_img_download_policy'] === 1 &&
            in_array($file->extension, \erLhcoreClassMailconvParser::IMAGE_EXTENSIONS) &&
            (!isset($fileData['mail_img_verify_skip']) || !in_array($file->extension, explode('|', $fileData['mail_img_verify_skip'])))
        ) {
            $minDim = isset($fileData['mail_img_verify_min_dim']) ? (int)$fileData['mail_img_verify_min_dim'] : 100;
            $width = (int)$file->width;
            $height = (int)$file->height;

            if (($width <= 0 || $height <= 0) && $fileOnDisk && is_array($size = @getimagesize($file->file_path_server))) {
                list($width, $height) = $size;
            }

            if ($width > $minDim || $height > $minDim) {
                $checks = array_merge($checks, self::imageVerificationChecks('lhmailconv', $file, $accessArray));
            } elseif ($width <= 0 || $height <= 0) {
                $checks[] = Access::checkEntry('file.verification', false, 'Image dimensions are not known yet. If image is larger than ' . $minDim . 'px, permission to download not verified files can be required.', '', array('affects' => false));
            }
        }

        return $checks;
    }

    private static function readAccessCheck($requirement, $access, $options = array())
    {
        return Access::checkEntry(
            $requirement,
            $access['read_access'],
            $access['read_access'] ? 'Operator has read access.' : implode(' ', $access['read_reasons']),
            '',
            $options
        );
    }

    private static function writeAccessCheck($requirement, $access, $depId)
    {
        return Access::checkEntry(
            $requirement,
            $access['write_access'],
            $access['write_access'] ? 'Operator can write in department #' . (int)$depId . '.' : 'Operator has read only access to department #' . (int)$depId . '.'
        );
    }

    /** Mirrors `modules/lhchat/deletechatadmin.php` and `modules/lhchatarchive/deletearchivechat.php` */
    private static function chatDelete($userId, $chat, $accessArray, $user, $isArchive)
    {
        $access = Access::chatAccess($userId, $chat, 'view', $accessArray, $user, $isArchive);

        $checks = array(
            Access::accountCheck($user),
            self::readAccessCheck('chat.read_access', $access),
            self::writeAccessCheck('chat.write_access', $access, $chat->dep_id),
        );

        if ($isArchive) {
            $checks[] = Access::checkPermission($accessArray, 'lhchatarchive', 'configuration', 'Allow user to configure archive');
            return $checks;
        }

        $isOwner = (int)$chat->user_id === (int)$userId;
        $deleteOwn = Access::checkPermission($accessArray, 'lhchat', 'deletechat');
        $group = array('group' => 'delete');

        $checks[] = Access::checkPermission($accessArray, 'lhchat', 'deleteglobalchat', 'Allow to delete all chats', $group);
        $checks[] = Access::checkEntry(
            'chat.delete_own',
            $deleteOwn['allowed'] && $isOwner,
            ($isOwner ? 'Chat is assigned to this operator.' : 'Chat is assigned to operator #' . (int)$chat->user_id . '.') . ' `lhchat`/`deletechat`: ' . $deleteOwn['details'],
            'Own chats can be deleted with `lhchat`/`deletechat`.',
            $group
        );

        return $checks;
    }

    /** Images have to be verified before download, `$module` is either `lhfile` or `lhmailconv`. */
    private static function imageVerificationChecks($module, $file, $accessArray)
    {
        $meta = $file->meta_msg_array;
        $verified = isset($meta['verified']) && !empty($meta['verified']['success']);
        $sensitive = $verified && !empty($meta['verified']['sensitive']);

        if ($verified && !$sensitive) {
            return array(Access::checkEntry('file.verification', true, 'Image is verified and is not sensitive.'));
        }

        $group = array('group' => 'verification');

        $checks = array(
            Access::checkEntry('file.verification', true, $sensitive ? 'Image is verified as sensitive.' : 'Image is not verified.', '', array('affects' => false)),
            Access::checkPermission($accessArray, $module, 'download_unverified', 'Allow operators to download unverified files', $group)
        );

        if ($sensitive) {
            $checks[] = Access::checkPermission($accessArray, $module, 'download_verified', 'Allow operators to download verified, but sensitive files', $group);
        }

        return $checks;
    }
}
