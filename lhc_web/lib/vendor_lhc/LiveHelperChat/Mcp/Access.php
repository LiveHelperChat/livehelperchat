<?php

namespace LiveHelperChat\Mcp;

/**
 * Read only permission evaluation helpers shared by the MCP tools.
 *
 * This is the logic that used to live inline in `modules/lhaimcp/mcp.php`, moved into a class so
 * the tool classes stay thin and the rules live in one place.
 *
 * Live Helper Chat core classes are referenced from the global namespace on purpose (leading
 * backslash) - this file is namespaced, the core is not.
 */
class Access
{
    /**
     * Resolves a Live Helper Chat URL into module/view and the permissions required to access it.
     * Same logic as `lhpermission/explorer.php` (action = 2), just without any HTML output.
     */
    public static function resolveUrl($url)
    {
        $sysConfiguration = \erLhcoreClassSystem::instance();

        // --- Resolve module/function the exact same way `lhpermission/explorer.php` does -----------
        // The URL is handed over untouched: `erLhcoreClassURL` is configured with `basedir = WWWDir`
        // and `script = IndexFile`, so it understands every form the back office hands out - absolute
        // URL, plain path, with or without `index.php`, with or without the siteaccess (a first
        // segment which is not a known siteaccess is then used as the module).
        // Normalizing the path by hand used to drop `index.php` only when it sat right after the
        // leading slash, so `https://host/index.php/site_admin/...` was shifted and resolved wrong.
        $requestURIOriginal = $sysConfiguration->RequestURI;

        // `getInstance()` re-detects the siteaccess from the parsed URL, keep the real request state.
        $siteAccessState = array(
            'SiteAccess' => $sysConfiguration->SiteAccess,
            'WWWDirLang' => $sysConfiguration->WWWDirLang,
            'Language' => $sysConfiguration->Language,
            'ThemeSite' => $sysConfiguration->ThemeSite,
            'ContentLanguage' => $sysConfiguration->ContentLanguage,
        );

        $sysConfiguration->RequestURI = str_replace('index.php','',$url);
        \erLhcoreClassURL::resetInstance();

        $urlInstance = \erLhcoreClassURL::getInstance();

        $currentModuleName = preg_replace('/[^a-zA-Z0-9\-_]/', '', (string)$urlInstance->getParam('module'));
        $currentView = preg_replace('/[^a-zA-Z0-9\-_]/', '', (string)$urlInstance->getParam('function'));

        // Back to the real request, the instance is recreated lazily if anything asks for it.
        $sysConfiguration->RequestURI = $requestURIOriginal;
        foreach ($siteAccessState as $property => $value) {
            $sysConfiguration->$property = $value;
        }
        \erLhcoreClassURL::resetInstance();

        if ($currentModuleName == '' || $currentView == '') {
            return array(
                'resolved' => false,
                'url' => $url,
                'message' => 'URL does not contain both module and view segments.',
            );
        }

        $permissionModule = 'lh' . $currentModuleName;
        $moduleName = \erLhcoreClassModules::getModuleName($permissionModule);

        if ($moduleName === '') {
            return array(
                'resolved' => false,
                'url' => $url,
                'module' => $permissionModule,
                'view' => $currentView,
                'message' => 'Module `' . $permissionModule . '` was not found.',
            );
        }

        // Permissions which grant access to this URL.
        $moduleFunctions = \erLhcoreClassModules::getModuleFunctions($permissionModule, array('extract_url' => true));

        $requiredPermissions = array();

        foreach ($moduleFunctions as $permission => $moduleFunction) {
            if (isset($moduleFunction['url']) && in_array($permissionModule . '/' . $currentView, $moduleFunction['url'])) {
                $requiredPermissions[] = array(
                    'permission' => $permission,
                    'module' => $permissionModule,
                    'function' => $permission,
                    'explain' => isset($moduleFunction['explain']) ? $moduleFunction['explain'] : '',
                );
            }
        }

        return array(
            'resolved' => true,
            'url' => $url,
            'module' => $permissionModule,
            'name' => $moduleName,
            'view' => $currentView,
            'public' => empty($requiredPermissions),
            'permissions' => $requiredPermissions,
        );
    }

    /**
     * Single check entry used by `checkUserObjectAccess`.
     *
     * Checks sharing the same `group` are OR-ed (only one of them has to pass), different groups are AND-ed.
     * `affects => false` marks a purely informational entry which does not influence the verdict.
     */
    public static function checkEntry($requirement, $allowed, $details, $explain = '', $options = array())
    {
        $entry = array(
            'requirement' => $requirement,
            'allowed' => (bool)$allowed,
            'details' => $details,
            'explain' => $explain,
        );

        if (isset($options['granted'])) {
            $entry['granted'] = (bool)$options['granted'];
        }
        if (isset($options['group'])) {
            $entry['group'] = $options['group'];
        }
        if (isset($options['affects'])) {
            $entry['affects'] = (bool)$options['affects'];
        }

        return $entry;
    }

    /** Renders the limitation payload (`true` or a JSON string) of a role entry. */
    public static function limitationDetails($limitation)
    {
        if ($limitation === true || $limitation === null || $limitation === '') {
            return '';
        }

        if (is_string($limitation)) {
            $decoded = json_decode($limitation, true);
            return ' Limitation: ' . ($decoded === null ? $limitation : json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return ' Limitation: ' . json_encode($limitation, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Evaluates one `module`/`function` requirement against a raw access array
     * (`erLhcoreClassRole::accessArrayByUserID()`). Mirrors `erLhcoreClassRole::canUseByModuleAndFunction()`
     * plus the limitation handling of `erLhcoreClassUser::hasAccessTo()`.
     */
    public static function checkPermission($accessArray, $module, $function, $explain = '', $options = array())
    {
        // Cast so a missing/null module or function never becomes a `null` array offset (deprecated in PHP 8.1+).
        $module = (string)$module;
        $function = (string)$function;

        if ($module === '' || $function === '') {
            return self::checkEntry($module . '/' . $function, false, '`module`/`function` is missing for this requirement, it cannot be evaluated.', (string)$explain, $options + array('granted' => false));
        }

        $requirement = $module . '/' . $function;

        // A directly granted function overrides an exclude entry, wildcard grants do not.
        if (isset($accessArray[$module][$function])) {
            return self::checkEntry($requirement, true, 'Granted directly.' . self::limitationDetails($accessArray[$module][$function]), $explain, $options + array('granted' => true));
        }

        if (isset($accessArray['ex_perm'][$module][$function])) {
            return self::checkEntry($requirement, false, 'Explicitly denied by an `ex_perm` role entry.', $explain, $options + array('granted' => false));
        }

        if (isset($accessArray['*']['*'])) {
            return self::checkEntry($requirement, true, 'Granted by the global `*`/`*` role entry.' . self::limitationDetails($accessArray['*']['*']), $explain, $options + array('granted' => true));
        }

        if (isset($accessArray[$module]['*'])) {
            return self::checkEntry($requirement, true, 'Granted by the `' . $module . '`/`*` role entry.' . self::limitationDetails($accessArray[$module]['*']), $explain, $options + array('granted' => true));
        }

        return self::checkEntry($requirement, false, 'Permission is not granted by any of the user groups.', $explain, $options + array('granted' => false));
    }

    /**
     * Account level gate which has to be part of every verdict.
     *
     * `modules/lhuser/login.php` refuses to authenticate a disabled account, so none of its roles,
     * permissions or department assignments can ever be exercised. It is checked separately because
     * the role array of a disabled user is still fully populated - evaluating only the roles is what
     * made the tools answer "yes, he can edit that" for accounts which cannot even log in.
     */
    public static function accountCheck($user)
    {
        $disabled = isset($user->disabled) && $user->disabled == 1;

        return self::checkEntry(
            'user.enabled',
            !$disabled,
            $disabled
                ? 'Account is disabled (`lh_users`.`disabled` = 1).'
                : 'Account is not disabled.',
            'A disabled account cannot log in, therefore it has no permissions or department access at all.',
            array('group' => 'account')
        );
    }

    /** AND between groups, OR inside a group. Returns null when nothing affects the verdict. */
    public static function verdict($checks)
    {
        $groups = array();

        foreach ($checks as $check) {
            if (isset($check['affects']) && $check['affects'] === false) {
                continue;
            }
            $groups[isset($check['group']) ? $check['group'] : $check['requirement']][] = $check['allowed'];
        }

        if (empty($groups)) {
            return null;
        }

        foreach ($groups as $groupResults) {
            if (!in_array(true, $groupResults, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Which departments the operator can access and how.
     *
     * Department assignment is materialized into `lh_userdep`:
     *  - `type = 0` rows are individual assignments (`dep_group_id` = 0)
     *  - `type = 1` rows are expanded from `lh_departament_group_user` + `lh_departament_group_member`
     *    (one row per member department of the group)
     * `ro = 1` marks a read only department, so the operator can read chats but not reply.
     */
    public static function userDepartments($userId, $user)
    {
        $rows = \erLhcoreClassModelUserDep::getList(array(
            'limit' => false,
            'filter' => array('user_id' => $userId),
            'sort' => 'type ASC, id ASC',
        ));

        $individual = array();
        $groups = array();
        $allIds = array();
        $readOnlyIds = array();

        foreach ($rows as $row) {
            $depId = (int)$row->dep_id;
            $allIds[] = $depId;

            if ($row->ro == 1) {
                $readOnlyIds[] = $depId;
            }

            if ($row->type == 0) {
                $individual[] = array(
                    'dep_id' => $depId,
                    'label' => 'Department #' . $depId,
                    'read_only' => $row->ro == 1,
                    'exclude_autoasign' => $row->exclude_autoasign == 1,
                    'exclude_autoasign_mails' => $row->exclude_autoasign_mails == 1,
                    'max_chats' => (int)$row->max_chats,
                    'max_mails' => (int)$row->max_mails,
                );
            } else {
                $groupId = (int)$row->dep_group_id;
                if (!isset($groups[$groupId])) {
                    $groups[$groupId] = array(
                        'dep_group_id' => $groupId,
                        'label' => 'Department group #' . $groupId,
                        'read_only' => $row->ro == 1,
                        'departments' => array(),
                    );
                }
                $groups[$groupId]['departments'][] = $depId;
            }
        }

        $groups = array_values($groups);

        // Names are deliberately not exposed, only `Department #N` placeholders.
        return array(
            'all_departments' => $user->all_departments != 0,
            'department_ids' => array_values(array_unique($allIds)),
            'write_department_ids' => array_values(array_diff(array_unique($allIds), $readOnlyIds)),
            'read_only_department_ids' => array_values(array_unique($readOnlyIds)),
            'individual' => $individual,
            'from_groups' => $groups,
        );
    }

    /**
     * Faithful port of `erLhcoreClassChat::getDepartmentLimitation(..., ['check_list_permissions' => true])`
     * for an arbitrary operator user ID.
     *
     * Answers whether the operator can SEE a chat (`$scope = 'chats'`) or email conversation
     * (`$scope = 'mails'`) in the back office list views.
     *
     * @return array{visible:bool,reasons:array<int,string>,blocked_by:array<int,string>,checks:array<int,array<string,mixed>>}
     */
    public static function listVisibility($userId, $object, $scope, $accessArray, $user)
    {
        $scope = $scope === 'mails' ? 'mails' : 'chats';
        $module = $scope === 'mails' ? 'lhmailconv' : 'lhchat';
        $label = $scope === 'mails' ? 'Email' : 'Chat';

        $allDepartments = $user->all_departments != 0;
        $userDepartments = $allDepartments ? array() : array_map('intval', \erLhcoreClassUserDep::getUserDepartaments($userId, $user->cache_version));
        $inDepartment = $allDepartments || in_array((int)$object->dep_id, $userDepartments, true);
        $isOwner = (int)$object->user_id === (int)$userId;
        $isPendingUnassigned = (int)$object->user_id === 0 && (int)$object->status === 0;

        $listAll = self::checkPermission($accessArray, $module, 'list_all_' . $scope, 'Allow operator to list all ' . $scope, array('affects' => false));
        $listMy = self::checkPermission($accessArray, $module, 'list_my_' . $scope, 'Allow operator to list his own ' . $scope, array('affects' => false));
        $listPending = self::checkPermission($accessArray, $module, 'list_pending_' . $scope, 'Allow operator to list pending unassigned ' . $scope, array('affects' => false));

        $reasons = array();
        $blockedBy = array();
        $visible = true;

        if (!$listAll['allowed']) {
            if ($listMy['allowed']) {
                if (!$isOwner && !($listPending['allowed'] && $isPendingUnassigned)) {
                    $visible = false;
                    $blockedBy[] = 'list_scope_restricted';
                    if ($isPendingUnassigned) {
                        $reasons[] = 'Operator lacks `' . $module . '`/`list_all_' . $scope . '` and `' . $module . '`/`list_pending_' . $scope . '` to see unassigned pending ' . $scope . ' in the list.';
                    } else {
                        $reasons[] = 'Operator lacks `' . $module . '`/`list_all_' . $scope . '` and only has `' . $module . '`/`list_my_' . $scope . '`, while ' . strtolower($label) . ' is assigned to operator #' . (int)$object->user_id . '.';
                    }
                }
            } else {
                $visible = false;
                $blockedBy[] = 'no_list_permission';
                $reasons[] = 'Operator has neither `' . $module . '`/`list_all_' . $scope . '` nor `' . $module . '`/`list_my_' . $scope . '` permission.';
            }
        }

        if (!$allDepartments) {
            if (empty($userDepartments)) {
                $visible = false;
                $blockedBy[] = 'no_departments_assigned';
                $reasons[] = 'Operator is not assigned to any department.';
            } elseif (!$inDepartment) {
                $visible = false;
                $blockedBy[] = 'department_not_assigned';
                $reasons[] = $label . ' department #' . (int)$object->dep_id . ' is not among the operator departments [' . implode(', ', $userDepartments) . '].';
            }
        }

        $accountCheck = self::accountCheck($user);
        if ($accountCheck['allowed'] === false) {
            $visible = false;
            array_unshift($reasons, 'Operator account is disabled (`lh_users`.`disabled` = 1).');
            array_unshift($blockedBy, 'user_disabled');
        }

        return array(
            'visible' => $visible,
            'reasons' => $reasons,
            'blocked_by' => $blockedBy,
            'checks' => array(
                $listAll,
                $listMy,
                $listPending,
            ),
        );
    }

    /**
     * What an operator sees in the back office chats (`$scope = 'chats'`) or mails (`$scope = 'mails'`)
     * list without any filter applied. Same rules as `listVisibility()`, just answered for every
     * status and owner combination instead of a single object.
     *
     * Extensions can narrow the list further with `chat.list_filter`/`mailconv.list_filter` events,
     * those are not evaluated.
     *
     * @return array{visible:bool,all_departments:bool,department_ids:array<int,int>,read_only_department_ids:array<int,int>,statuses:array<int,array{own:bool,unassigned:bool,other:bool}>,reasons:array<int,string>,checks:array<int,array<string,mixed>>}
     */
    public static function listScope($userId, $scope, $accessArray, $user)
    {
        $scope = $scope === 'mails' ? 'mails' : 'chats';

        if ($scope === 'mails') {
            $usePermission = self::checkPermission($accessArray, 'lhmailconv', 'use_admin', 'General permission required to access the mail list');
            $statuses = array(
                \erLhcoreClassModelMailconvConversation::STATUS_PENDING,
                \erLhcoreClassModelMailconvConversation::STATUS_ACTIVE,
                \erLhcoreClassModelMailconvConversation::STATUS_CLOSED,
            );
        } else {
            $usePermission = self::checkPermission($accessArray, 'lhchat', 'use', 'General permission required to access the chat list');
            $statuses = array(
                \erLhcoreClassModelChat::STATUS_PENDING_CHAT,
                \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT,
                \erLhcoreClassModelChat::STATUS_CLOSED_CHAT,
                \erLhcoreClassModelChat::STATUS_BOT_CHAT,
                \erLhcoreClassModelChat::STATUS_OPERATORS_CHAT,
            );
        }

        $allDepartments = $user->all_departments != 0;
        $departments = $readOnlyDepartments = array();

        if (!$allDepartments) {
            // `-1` and `0` are service records, not real departments
            $isDepartment = function ($depId) { return $depId > 0; };
            $departments = array_values(array_unique(array_filter(array_map('intval', \erLhcoreClassUserDep::getUserDepartaments($userId, $user->cache_version)), $isDepartment)));
            $readOnlyDepartments = array_values(array_intersect($departments, array_map('intval', \erLhcoreClassUserDep::getUserReadDepartments($userId, $user->cache_version))));
        }

        $hasDepartments = $allDepartments || !empty($departments);
        $owners = array('own' => (int)$userId, 'unassigned' => 0, 'other' => (int)$userId + 1);
        $anyVisible = false;
        $matrix = array();
        $checks = array();

        foreach ($statuses as $status) {
            foreach ($owners as $owner => $ownerId) {
                $visibility = self::listVisibility($userId, (object)array(
                    'dep_id' => $allDepartments || !$hasDepartments ? 0 : $departments[0],
                    'user_id' => $ownerId,
                    'status' => $status,
                ), $scope, $accessArray, $user);

                $checks = $visibility['checks'];
                $matrix[$status][$owner] = $hasDepartments && $usePermission['allowed'] && $visibility['visible'];
                $anyVisible = $anyVisible || $matrix[$status][$owner];
            }
        }

        list($listAll, $listMy, $listPending) = $checks;
        $accountCheck = self::accountCheck($user);
        $reasons = array();

        if (!$accountCheck['allowed']) {
            $reasons[] = $accountCheck['details'];
        }

        if (!$usePermission['allowed']) {
            $reasons[] = 'Operator does not have `' . $usePermission['requirement'] . '` permission, the list cannot be opened.';
        }

        if (!$listAll['allowed'] && !$listMy['allowed']) {
            $reasons[] = 'Operator has neither `' . $listAll['requirement'] . '` nor `' . $listMy['requirement'] . '` permission.';

            if ($listPending['allowed']) {
                $reasons[] = '`' . $listPending['requirement'] . '` has no effect without `' . $listMy['requirement'] . '`.';
            }
        }

        if (!$hasDepartments) {
            $reasons[] = 'Operator is not assigned to any department.';
        }

        return array(
            'visible' => $anyVisible,
            'all_departments' => $allDepartments,
            'department_ids' => $departments,
            'read_only_department_ids' => $readOnlyDepartments,
            'statuses' => $matrix,
            'reasons' => $reasons,
            'checks' => array($accountCheck, $usePermission, $listAll, $listMy, $listPending),
        );
    }

    /**
     * Faithful port of `erLhcoreClassChat::hasAccessToRead()` / `hasAccessToWrite()` plus list
     * visibility (`getDepartmentLimitation`) for an arbitrary user ID.
     *
     * Returns array('allowed' => bool, 'can_see' => bool, 'can_open' => bool, 'can_reply' => bool,
     *               'list_visibility' => array, 'reasons' => array, 'blocked_by' => array, 'checks' => array,
     *               'read_access' => bool, 'write_access' => bool, 'read_reasons' => array).
     * The `checks` are informational - the verdict is `allowed`.
     *
     * `read_access`/`write_access` are the plain `hasAccessToRead()`/`hasAccessToWrite()` results, without
     * the module permission - other modules (e.g. `lhfile`) check only those.
     *
     * Archived chats are opened from the `lhchatarchive` module and cannot be replied in.
     */
    public static function chatAccess($userId, $chat, $action, $accessArray, $user, $isArchive = false)
    {
        $isClosed = $chat->status == \erLhcoreClassModelChat::STATUS_CLOSED_CHAT;
        $isOperatorChat = $chat->status == \erLhcoreClassModelChat::STATUS_OPERATORS_CHAT;
        $isOwner = $chat->user_id == $userId;
        $allDepartments = $user->all_departments != 0;

        $userDepartments = $allDepartments ? array() : array_map('intval', \erLhcoreClassUserDep::getUserDepartaments($userId, $user->cache_version));
        $readOnlyDepartments = array_map('intval', \erLhcoreClassUserDep::getUserReadDepartments($userId, $user->cache_version));
        $inDepartment = $allDepartments || in_array((int)$chat->dep_id, $userDepartments, true);

        $useModule = $isArchive ? 'lhchatarchive' : 'lhchat';
        $useFunction = $isArchive ? 'archive' : 'use';
        $useChat = self::checkPermission($accessArray, $useModule, $useFunction, $isArchive ? 'Allow user to use archive functionality' : 'General permission to use chat module', array('affects' => false));
        $writeRemote = self::checkPermission($accessArray, 'lhchat', 'writeremotechat', 'Allow operator to write to another operator chat', array('affects' => false));
        $allowRemote = self::checkPermission($accessArray, 'lhchat', 'allowopenremotechat', 'Allow operator to open other operators chats from same department', array('affects' => false));
        $allowClosed = self::checkPermission($accessArray, 'lhchat', 'allowopenclosedchats', 'Allow operator to open closed chats', array('affects' => false));
        $listVisibility = self::listVisibility($userId, $chat, 'chats', $accessArray, $user);

        $reasons = array();
        $blockedBy = array();
        $canOpen = false;

        if (!$allDepartments && $chat->dep_id != 0) {
            if ($isClosed && !$allowClosed['allowed']) {
                $blockedBy[] = 'closed_chat_without_allowopenclosedchats';
                $reasons[] = 'Chat is closed and the operator has no `lhchat`/`allowopenclosedchats` permission.';
            } elseif ($isOwner) {
                $canOpen = true;
            } elseif (empty($userDepartments)) {
                $blockedBy[] = 'no_departments_assigned';
                $reasons[] = 'Operator is not assigned to any department.';
            } elseif ($inDepartment) {
                if ($allowRemote['allowed'] || $isOperatorChat) {
                    $canOpen = true;
                } elseif ($chat->user_id == 0 || $isOwner) {
                    $canOpen = true;
                } else {
                    $blockedBy[] = 'other_operator_chat';
                    $reasons[] = 'Chat is assigned to another operator #' . $chat->user_id . ' and the operator has no `lhchat`/`allowopenremotechat` permission.';
                }
            } else {
                $blockedBy[] = 'department_not_assigned';
                $reasons[] = 'Chat department #' . $chat->dep_id . ' is not among the operator departments [' . implode(', ', $userDepartments) . '].';
            }
        } else {
            if ($allDepartments && $chat->user_id != 0 && !$isOwner && !$allowRemote['allowed']) {
                $blockedBy[] = 'other_operator_chat';
                $reasons[] = 'Chat is assigned to another operator #' . $chat->user_id . ' and the operator has no `lhchat`/`allowopenremotechat` permission.';
            } elseif ($isClosed && !$allowClosed['allowed']) {
                $blockedBy[] = 'closed_chat_without_allowopenclosedchats';
                $reasons[] = 'Chat is closed and the operator has no `lhchat`/`allowopenclosedchats` permission.';
            } else {
                $canOpen = true;
            }
        }

        $readAccess = $canOpen;
        $readReasons = $reasons;

        if (!$useChat['allowed']) {
            $canOpen = false;
            $blockedBy[] = 'missing_' . $useModule . '_' . $useFunction;
            $reasons[] = 'Operator does not have `' . $useModule . '`/`' . $useFunction . '` permission.';
        }

        // `erLhcoreClassChat::hasAccessToWrite()` - own chats or departments which are not read only.
        $hasWriteRight = $isOwner || !in_array((int)$chat->dep_id, $readOnlyDepartments, true);
        // `modules/lhchat/addmsgadmin.php` - writing to a chat of another operator requires `writeremotechat`.
        $writeRemoteBlocked = !$isOperatorChat && $chat->user_id != 0 && !$isOwner && !$writeRemote['allowed'];
        $canReply = $canOpen && $hasWriteRight && !$writeRemoteBlocked && !$isArchive;
        $canSee = $listVisibility['visible'] && $useChat['allowed'];

        if ($action == 'see') {
            $allowed = $canSee;
            $reasons = $listVisibility['reasons'];
            $blockedBy = $listVisibility['blocked_by'];
            if (!$useChat['allowed']) {
                $blockedBy[] = 'missing_' . $useModule . '_' . $useFunction;
                $reasons[] = 'Operator does not have `' . $useModule . '`/`' . $useFunction . '` permission.';
            }
        } elseif ($action == 'edit') {
            $allowed = $canReply;
            if ($hasWriteRight) {
                if (!$canOpen) {
                    $reasons[] = 'Operator can reply in this department, but read access is denied.';
                }
            } else {
                $blockedBy[] = 'read_only_department';
                $reasons[] = 'Operator has read only access to department #' . $chat->dep_id . ' and cannot reply.';
            }
            if ($writeRemoteBlocked) {
                $blockedBy[] = 'other_operator_chat_write';
                $reasons[] = 'Chat is assigned to another operator #' . $chat->user_id . ' and the operator has no `lhchat`/`writeremotechat` permission.';
            }
            if ($isArchive) {
                $blockedBy[] = 'archived_chat';
                $reasons[] = 'Chat is archived, archived chats cannot be replied in.';
            }
        } else {
            $allowed = $canOpen;
        }

        // The account gate wins over everything above - a disabled account is rejected at login.
        $accountCheck = self::accountCheck($user);

        if ($accountCheck['allowed'] === false) {
            $allowed = false;
            $canSee = false;
            $canOpen = false;
            $canReply = false;
            if (!in_array('user_disabled', $blockedBy, true)) {
                array_unshift($reasons, 'Operator account is disabled (`lh_users`.`disabled` = 1).');
                array_unshift($blockedBy, 'user_disabled');
            }
        }

        $checks = array_merge(
            array(
                $accountCheck,
                $useChat,
                self::checkEntry(
                    'user.all_departments',
                    $allDepartments,
                    $allDepartments ? 'Operator has access to all departments (`lh_users`.`all_departments` = 1).' : 'Operator is limited to the assigned departments.',
                    '',
                    array('affects' => false)
                ),
                self::checkEntry(
                    'user.departments',
                    $inDepartment,
                    'Operator departments: [' . implode(', ', $userDepartments) . '], read only: [' . implode(', ', $readOnlyDepartments) . '], chat department: #' . $chat->dep_id . '.',
                    '',
                    array('affects' => false)
                ),
                self::checkEntry(
                    'object.assignee',
                    $isOwner,
                    $isOwner ? 'Chat is assigned to this operator.' : 'Chat is assigned to operator #' . $chat->user_id . '.',
                    '',
                    array('affects' => false)
                ),
                self::checkEntry(
                    'object.status',
                    !$isClosed,
                    'Chat status: ' . $chat->status . ($isClosed ? ' (closed)' : '') . '.',
                    '',
                    array('affects' => false)
                ),
                $allowClosed,
                $allowRemote,
                $writeRemote,
            ),
            $listVisibility['checks']
        );

        return array(
            'allowed' => $allowed,
            'can_see' => $canSee,
            'can_open' => $canOpen,
            'can_reply' => $canReply,
            'list_visibility' => $listVisibility,
            'reasons' => $reasons,
            'blocked_by' => $blockedBy,
            'checks' => $checks,
            'read_access' => $readAccess,
            'write_access' => $hasWriteRight,
            'read_reasons' => $readReasons,
        );
    }

    /**
     * Faithful port of mail conversation access checks across:
     *  - `modules/lhmailconv/conversations.php` (`getDepartmentLimitation` with `check_list_scope => 'mails'`)
     *  - `modules/lhmailconv/single.php` & `view.php` (`lhmailconv/use_admin` + `erLhcoreClassChat::hasAccessToRead`)
     *  - `modules/lhmailconv/loadmainconv.php` (`hasAccessToWrite`, `lhmailconv/open_all`, `lhmailconv/open_unassigned_mail`)
     *
     * @return array<string, mixed>
     */
    public static function mailAccess($userId, $conv, $action, $accessArray, $user, $isArchive = false)
    {
        $isPending = (int)$conv->status === \erLhcoreClassModelMailconvConversation::STATUS_PENDING;
        $isClosed = (int)$conv->status === \erLhcoreClassModelMailconvConversation::STATUS_CLOSED;
        $isOwner = (int)$conv->user_id === (int)$userId;
        $allDepartments = $user->all_departments != 0;

        $userDepartments = $allDepartments ? array() : array_map('intval', \erLhcoreClassUserDep::getUserDepartaments($userId, $user->cache_version));
        $readOnlyDepartments = array_map('intval', \erLhcoreClassUserDep::getUserReadDepartments($userId, $user->cache_version));
        $inDepartment = $allDepartments || in_array((int)$conv->dep_id, $userDepartments, true);

        $useAdmin = self::checkPermission($accessArray, 'lhmailconv', 'use_admin', 'Allow operator to use mail conversation module', array('affects' => false));
        $allowRemote = self::checkPermission($accessArray, 'lhchat', 'allowopenremotechat', 'Allow operator to open other operators chats/mails from same department', array('affects' => false));
        $allowClosed = self::checkPermission($accessArray, 'lhchat', 'allowopenclosedchats', 'Allow operator to open closed chats/mails', array('affects' => false));
        $openAll = self::checkPermission($accessArray, 'lhmailconv', 'open_all', 'Allow operator to open all pending mails, not only assigned to him', array('affects' => false));
        $openUnassigned = self::checkPermission($accessArray, 'lhmailconv', 'open_unassigned_mail', 'Allow operator to open unassigned pending mail', array('affects' => false));
        $listVisibility = self::listVisibility($userId, $conv, 'mails', $accessArray, $user);

        $reasons = array();
        $blockedBy = array();
        $canRead = false;

        // 1. `erLhcoreClassChat::hasAccessToRead($conv)`
        if (!$allDepartments && (int)$conv->dep_id != 0) {
            if ($isClosed && !$allowClosed['allowed']) {
                $blockedBy[] = 'closed_mail_without_allowopenclosedchats';
                $reasons[] = 'Email conversation is closed and the operator has no `lhchat`/`allowopenclosedchats` permission.';
            } elseif ($isOwner) {
                $canRead = true;
            } elseif (empty($userDepartments)) {
                $blockedBy[] = 'no_departments_assigned';
                $reasons[] = 'Operator is not assigned to any department.';
            } elseif ($inDepartment) {
                if ($allowRemote['allowed'] || (int)$conv->user_id === 0 || $isOwner) {
                    $canRead = true;
                } else {
                    $blockedBy[] = 'other_operator_mail';
                    $reasons[] = 'Email conversation is assigned to another operator #' . (int)$conv->user_id . ' and the operator has no `lhchat`/`allowopenremotechat` permission.';
                }
            } else {
                $blockedBy[] = 'department_not_assigned';
                $reasons[] = 'Email department #' . (int)$conv->dep_id . ' is not among the operator departments [' . implode(', ', $userDepartments) . '].';
            }
        } else {
            if ($allDepartments && (int)$conv->user_id != 0 && !$isOwner && !$allowRemote['allowed']) {
                $blockedBy[] = 'other_operator_mail';
                $reasons[] = 'Email conversation is assigned to another operator #' . (int)$conv->user_id . ' and the operator has no `lhchat`/`allowopenremotechat` permission.';
            } elseif ($isClosed && !$allowClosed['allowed']) {
                $blockedBy[] = 'closed_mail_without_allowopenclosedchats';
                $reasons[] = 'Email conversation is closed and the operator has no `lhchat`/`allowopenclosedchats` permission.';
            } else {
                $canRead = true;
            }
        }

        $readAccess = $canRead;
        $readReasons = $reasons;

        // 2. Module permission (`lhmailconv/use_admin`)
        if (!$useAdmin['allowed']) {
            $canRead = false;
            $blockedBy[] = 'missing_lhmailconv_use_admin';
            $reasons[] = 'Operator does not have `lhmailconv`/`use_admin` permission.';
        }

        // 3. `erLhcoreClassChat::hasAccessToWrite($conv)`
        $hasWriteRight = $isOwner || !in_array((int)$conv->dep_id, $readOnlyDepartments, true);

        // 4. Pending mail open gate from `modules/lhmailconv/loadmainconv.php`
        $pendingGateBlocked = false;
        if (
            !$isArchive
            && $isPending
            && !$isOwner
            && (int)$user->invisible_mode === 0
            && $hasWriteRight
            && !$openAll['allowed']
            && ((int)$conv->user_id !== 0 || !$openUnassigned['allowed'])
        ) {
            $pendingGateBlocked = true;
            $blockedBy[] = 'pending_mail_open_restricted';
            if ((int)$conv->user_id === 0) {
                $reasons[] = 'Email conversation is pending and unassigned; opening it in normal mode requires `lhmailconv`/`open_all` or `lhmailconv`/`open_unassigned_mail`.';
            } else {
                $reasons[] = 'Email conversation is pending and assigned to operator #' . (int)$conv->user_id . '; opening it in normal mode requires `lhmailconv`/`open_all`.';
            }
        }

        $canSee = $listVisibility['visible'] && $useAdmin['allowed'];
        $canOpen = $canRead && !$pendingGateBlocked;
        $canReply = $canOpen && $hasWriteRight && !$isArchive; // `apisendreply` works only with not archived messages

        if ($action == 'see') {
            $allowed = $canSee;
            $reasons = $listVisibility['reasons'];
            $blockedBy = $listVisibility['blocked_by'];
            if (!$useAdmin['allowed']) {
                $blockedBy[] = 'missing_lhmailconv_use_admin';
                $reasons[] = 'Operator does not have `lhmailconv`/`use_admin` permission.';
            }
        } elseif ($action == 'edit') {
            $allowed = $canReply;
            if (!$hasWriteRight) {
                $blockedBy[] = 'read_only_department';
                $reasons[] = 'Operator has read only access to department #' . (int)$conv->dep_id . ' and cannot reply.';
            } elseif (!$canOpen) {
                $reasons[] = 'Operator has write access to this department, but opening the email is blocked.';
            }
            if ($isArchive) {
                $blockedBy[] = 'archived_mail';
                $reasons[] = 'Email conversation is archived, archived conversations cannot be replied to.';
            }
        } elseif ($action == 'download') {
            // `modules/lhmailconv/apimaildownload.php` - only read access, `lhmailconv`/`can_download` is checked by the controller.
            $allowed = $readAccess;
            $reasons = $readReasons;
        } else {
            $allowed = $canOpen;
        }

        $accountCheck = self::accountCheck($user);
        if ($accountCheck['allowed'] === false) {
            $allowed = false;
            $canSee = false;
            $canOpen = false;
            $canReply = false;
            if (!in_array('user_disabled', $blockedBy, true)) {
                array_unshift($reasons, 'Operator account is disabled (`lh_users`.`disabled` = 1).');
                array_unshift($blockedBy, 'user_disabled');
            }
        }

        $checks = array_merge(
            array(
                $accountCheck,
                $useAdmin,
                self::checkEntry(
                    'user.all_departments',
                    $allDepartments,
                    $allDepartments ? 'Operator has access to all departments (`lh_users`.`all_departments` = 1).' : 'Operator is limited to the assigned departments.',
                    '',
                    array('affects' => false)
                ),
                self::checkEntry(
                    'user.departments',
                    $inDepartment,
                    'Operator departments: [' . implode(', ', $userDepartments) . '], read only: [' . implode(', ', $readOnlyDepartments) . '], email department: #' . (int)$conv->dep_id . '.',
                    '',
                    array('affects' => false)
                ),
                self::checkEntry(
                    'object.assignee',
                    $isOwner,
                    $isOwner ? 'Email conversation is assigned to this operator.' : 'Email conversation is assigned to operator #' . (int)$conv->user_id . '.',
                    '',
                    array('affects' => false)
                ),
                self::checkEntry(
                    'object.status',
                    !$isClosed,
                    'Email status: ' . (int)$conv->status . ($isPending ? ' (pending)' : ($isClosed ? ' (closed)' : ' (active)')) . '.',
                    '',
                    array('affects' => false)
                ),
                $allowClosed,
                $allowRemote,
                $openAll,
                $openUnassigned,
            ),
            $listVisibility['checks']
        );

        return array(
            'allowed' => $allowed,
            'can_see' => $canSee,
            'can_open' => $canOpen,
            'can_reply' => $canReply,
            'list_visibility' => $listVisibility,
            'reasons' => $reasons,
            'blocked_by' => $blockedBy,
            'checks' => $checks,
            'read_access' => $readAccess,
            'write_access' => $hasWriteRight,
            'read_reasons' => $readReasons,
        );
    }
}
