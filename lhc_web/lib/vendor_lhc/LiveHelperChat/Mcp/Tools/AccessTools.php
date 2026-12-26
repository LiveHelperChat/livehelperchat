<?php

namespace LiveHelperChat\Mcp\Tools;

use LiveHelperChat\Mcp\Access;
use LiveHelperChat\Mcp\Rules;
use Mcp\Server\Capability\Attribute\McpTool;
use Mcp\Server\Capability\Attribute\Schema;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;

/**
 * Tools answering "can this operator reach this URL / object?" and "why can he not open this chat?".
 *
 * All of these are read only: they fetch configuration and evaluate the very same conditions the
 * back office controllers apply, but never change anything.
 *
 * Output is deliberately limited to identifiers, flags and generic placeholders (`Department #12`).
 * No names, usernames, chat nicks or message content are ever returned - only the e-mail lookup tool
 * exposes an address, and only because it is the lookup key itself.
 */
class AccessTools
{
    /**
     * Finds Live Helper Chat departments by name (exact match first, then case-insensitive contains match) and returns matching department IDs and status flags. Use this whenever a user refers to a department by name so you can pass its numeric `dep_id` to statistics, access, or auto-assign tools.
     */
    #[McpTool(name: 'get_department_id_by_name', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getDepartmentIdByName(
        #[Schema(description: 'Department name or partial name to look up')]
        string $name
    ): array {
        $name = trim($name);

        if ($name === '') {
            throw new ToolCallException('`name` is required.');
        }

        $departments = \erLhcoreClassModelDepartament::getList(array(
            'limit' => 20,
            'filter' => array('name' => $name),
            'sort' => 'id ASC',
        ));
        $exactMatch = !empty($departments);

        if (!$exactMatch) {
            $departments = \erLhcoreClassModelDepartament::getList(array(
                'limit' => 20,
                'filterlike' => array('name' => $name),
                'sort' => 'id ASC',
            ));
        }

        $matches = array();
        foreach ($departments as $department) {
            $matches[] = array(
                'department_id' => (int)$department->id,
                'name' => (string)$department->name,
                'disabled' => $department->disabled == 1,
                'hidden' => $department->hidden == 1,
                'archive' => $department->archive == 1,
            );
        }

        return array(
            'query' => $name,
            'found' => !empty($matches),
            'exact_match' => $exactMatch,
            'department_ids' => array_column($matches, 'department_id'),
            'departments' => $matches,
        );
    }

    /**
     * Pass a Live Helper Chat back office URL (e.g. https://example.com/site_admin/chat/single/123) and get back the module, view name and the permissions (module + function + explain) required to access it. Mirrors the admin "Permissions explorer" URL lookup.
     */
    #[McpTool(name: 'get_url_permissions', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function getUrlPermissions(
        #[Schema(description: 'Full URL or path, e.g. /site_admin/chat/single/123')]
        string $url
    ): array {
        $url = trim($url);

        if ($url === '') {
            throw new ToolCallException('`url` is required.');
        }

        return Access::resolveUrl($url);
    }

    /**
     * Explains why a Live Helper Chat user can or cannot view/download/edit/delete a concrete back office object. Combines the permissions required by the URL (e.g. `lhdepartment/manageall`) with object level rules such as department assignment, user group scope, chat ownership, read only departments or file download policies. Returns every individual check with its own verdict. A disabled account (`lh_users`.`disabled` = 1) cannot log in, so it fails every check no matter what its roles say. Only identifiers and generic labels are returned.
     */
    #[McpTool(name: 'check_user_object_access', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function checkUserObjectAccess(
        #[Schema(description: 'Live Helper Chat user ID')]
        int $user_id,
        #[Schema(description: 'What the operator is trying to do: view, edit, delete or download. `download` applies only to chat_file, mail_file and mail (raw message). Defaults to `edit`.')]
        ?string $action = null,
        #[Schema(description: 'Back office URL which is being opened, e.g. /site_admin/department/edit/3')]
        ?string $url = null,
        #[Schema(description: 'Extra permission to check, e.g. `lhdepartment`')]
        ?string $permission_module = null,
        #[Schema(description: 'Extra permission to check, e.g. `manageall`')]
        ?string $permission_function = null,
        #[Schema(description: 'Object level rule to apply. Registered types: department, user, chat, mail, chat_file (file of a chat), mail_file (mail attachment), canned_msg_replace')]
        ?string $object_type = null,
        #[Schema(description: 'Object ID, e.g. the department ID')]
        ?int $object_id = null
    ): array {
        $user = \erLhcoreClassModelUser::fetch($user_id);
        if (!($user instanceof \erLhcoreClassModelUser)) {
            throw new ToolCallException('User with ID ' . $user_id . ' was not found.');
        }

        $action = $action !== null && trim($action) !== '' ? strtolower(trim($action)) : 'edit';
        $url = $url !== null ? trim($url) : '';
        $objectType = $object_type !== null ? trim($object_type) : '';
        $objectId = $object_id !== null ? (int)$object_id : 0;

        $accessArray = \erLhcoreClassRole::accessArrayByUserID($user_id);

        $result = array(
            'user_id' => $user_id,
            'action' => $action,
            'allowed' => null,
            'notes' => array(),
        );

        // --- 1. Can the operator reach the controller at all? ------------------
        $controllerChecks = array();

        if ($url !== '') {
            $urlData = Access::resolveUrl($url);
            $result['url'] = $urlData;

            if ($urlData['resolved'] !== true) {
                $result['notes'][] = 'URL could not be resolved: ' . $urlData['message'];
            } else {
                // A disabled account is rejected at login, so even a public view stays unreachable.
                $controllerChecks[] = Access::accountCheck($user);

                if (empty($urlData['permissions'])) {
                    $result['notes'][] = 'No permission is required to open `' . $url . '`, the view is public - a valid login session is still required.';
                } else {
                    foreach ($urlData['permissions'] as $permission) {
                        // `resolveUrl()` returns `module`/`function` explicitly, `permission` holds the plain function name.
                        $controllerChecks[] = Access::checkPermission(
                            $accessArray,
                            isset($permission['module']) ? $permission['module'] : (isset($urlData['module']) ? $urlData['module'] : ''),
                            isset($permission['function']) ? $permission['function'] : (isset($permission['permission']) ? $permission['permission'] : ''),
                            isset($permission['explain']) ? $permission['explain'] : ''
                        );
                    }
                }
            }
        }

        if ($permission_module !== null && $permission_function !== null) {
            if (empty($controllerChecks)) {
                $controllerChecks[] = Access::accountCheck($user);
            }
            $controllerChecks[] = Access::checkPermission($accessArray, $permission_module, $permission_function);
        }

        if (!empty($controllerChecks)) {
            $result['controller_access'] = array(
                'allowed' => Access::verdict($controllerChecks),
                'checks' => $controllerChecks,
            );
        }

        // --- 2. Object level rules --------------------------------------------
        if ($objectType !== '') {
            $rules = Rules::registry();

            if (isset($rules[$objectType])) {
                $objectChecks = call_user_func($rules[$objectType], $user_id, $objectId, $action, $accessArray, $user);

                $result['object_access'] = array(
                    'type' => $objectType,
                    'id' => $objectId,
                    'allowed' => Access::verdict($objectChecks),
                    'checks' => $objectChecks,
                );
            } else {
                $result['notes'][] = 'No rule registered for `object_type` = `' . $objectType . '`. Available types: ' . implode(', ', array_keys($rules)) . '.';
            }
        }

        // --- 3. Overall verdict -----------------------------------------------
        $verdicts = array();
        if (isset($result['controller_access'])) {
            $verdicts[] = $result['controller_access']['allowed'];
        }
        if (isset($result['object_access'])) {
            $verdicts[] = $result['object_access']['allowed'];
        }
        if (!empty($verdicts)) {
            $result['allowed'] = !in_array(false, $verdicts, true);
        } else {
            $result['notes'][] = 'Nothing to evaluate. Pass `url` and/or `object_type`.';
        }

        if ($user->disabled == 1) {
            $result['notes'][] = 'Operator account is disabled (`lh_users`.`disabled` = 1), it cannot log in, so every access check fails.';
        }

        return $result;
    }

    /**
     * Answers questions like "Why user with id X cannot see/open/reply to chat Y?". Fetches the chat, checks list visibility (`lhchat/list_all_chats`, `list_my_chats`, `list_pending_chats`), department assignment (individual and group based, read/write vs read only), `lhchat/use`, and walks the same conditions as erLhcoreClassChat::hasAccessToRead()/hasAccessToWrite(). Returns `can_see`, `can_open`, `can_reply`, blocking reasons and the full check trace. The chat is described by identifiers only - the visitor nick and the department name are never returned.
     */
    #[McpTool(name: 'explain_chat_access', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function explainChatAccess(
        #[Schema(description: 'Live Helper Chat user ID of the operator')]
        int $user_id,
        #[Schema(description: 'Chat ID (lh_chat.id)')]
        int $chat_id,
        #[Schema(description: '`see` to check list visibility, `view` to open the chat, `edit` to also reply in it. Defaults to `view`.')]
        ?string $action = null
    ): array {
        $user = \erLhcoreClassModelUser::fetch($user_id);
        if (!($user instanceof \erLhcoreClassModelUser)) {
            throw new ToolCallException('User with ID ' . $user_id . ' was not found.');
        }

        $chat = \erLhcoreClassModelChat::fetch($chat_id);
        if (!($chat instanceof \erLhcoreClassModelChat)) {
            throw new ToolCallException('Chat with ID ' . $chat_id . ' was not found.');
        }

        $action = $action !== null && trim($action) !== '' ? strtolower(trim($action)) : 'view';
        $accessArray = \erLhcoreClassRole::accessArrayByUserID($user_id);

        $access = Access::chatAccess($user_id, $chat, $action, $accessArray, $user);
        $departments = Access::userDepartments($user_id, $user);

        $department = \erLhcoreClassModelDepartament::fetch($chat->dep_id);

        $actionVerb = $action == 'edit' ? 'reply in' : ($action == 'see' ? 'see in list' : 'open');

        $result = array(
            'question' => 'Why user #' . $user_id . ' cannot ' . $actionVerb . ' chat #' . $chat_id . '?',
            'answer' => $access['allowed']
                ? 'User CAN ' . $actionVerb . ' this chat.'
                : 'User CANNOT ' . $actionVerb . ' this chat: ' . implode(' ', $access['reasons']),
            'allowed' => $access['allowed'],
            'can_see' => $access['can_see'],
            'can_open' => $access['can_open'],
            'can_reply' => $access['can_reply'],
            'action' => $action,
            'blocked_by' => $access['blocked_by'],
            'reasons' => $access['reasons'],
            'list_visibility' => array(
                'visible' => $access['list_visibility']['visible'],
                'blocked_by' => $access['list_visibility']['blocked_by'],
                'reasons' => $access['list_visibility']['reasons'],
            ),
            'checks' => $access['checks'],
            'user' => array(
                'id' => $user_id,
                'disabled' => $user->disabled == 1,
                'hide_online' => $user->hide_online == 1,
                'departments' => $departments,
            ),
            'chat' => array(
                'id' => (int)$chat->id,
                'status' => (int)$chat->status,
                'status_sub' => (int)$chat->status_sub,
                'dep_id' => (int)$chat->dep_id,
                'assignee_user_id' => (int)$chat->user_id,
                'ctime' => (int)$chat->time,
            ),
            'department' => $department instanceof \erLhcoreClassModelDepartament ? array(
                'id' => (int)$department->id,
                'label' => 'Department #' . (int)$department->id,
                'disabled' => $department->disabled == 1,
                'hidden' => $department->hidden == 1,
                'archive' => $department->archive == 1,
                'dep_offline' => $department->dep_offline == 1,
            ) : array(
                'id' => (int)$chat->dep_id,
                'label' => 'Department #' . (int)$chat->dep_id,
                'found' => false,
            ),
            'notes' => array(),
        );

        if ($user->disabled == 1) {
            $result['notes'][] = 'Operator account is disabled (`lh_users`.`disabled` = 1), it cannot log in, so every access check fails.';
        }

        if ($department instanceof \erLhcoreClassModelDepartament) {
            if ($department->disabled == 1 || $department->hidden == 1) {
                $result['notes'][] = 'Department is ' . ($department->disabled == 1 ? 'disabled' : 'hidden') . ', it is excluded from the widget and assignment, but existing chats can still be opened by operators assigned to it.';
            }
            if ($department->dep_offline == 1) {
                $result['notes'][] = 'Department is marked as offline.';
            }
        } else {
            $result['notes'][] = 'Chat department #' . $chat->dep_id . ' was not found.';
        }

        if (!$departments['all_departments'] && !empty($departments['read_only_department_ids'])) {
            $result['notes'][] = 'Operator has read only access to departments [' . implode(', ', $departments['read_only_department_ids']) . '].';
        }

        return $result;
    }

    /**
     * Answers questions like "Why user with id X cannot see/open/reply to email Y?". Fetches the mail conversation (active or archived), checks `lhmailconv/use_admin`, list visibility (`lhmailconv/list_all_mails`, `list_my_mails`, `list_pending_mails`), department assignment, `erLhcoreClassChat::hasAccessToRead()/hasAccessToWrite()`, and pending mail open permissions (`lhmailconv/open_all`, `lhmailconv/open_unassigned_mail`). Returns `can_see`, `can_open`, `can_reply`, blocking reasons and the full check trace. Only numeric identifiers and flags are returned - no email subject, sender address, body, or department name.
     */
    #[McpTool(name: 'explain_mail_access', annotations: new ToolAnnotations(readOnlyHint: true))]
    public function explainMailAccess(
        #[Schema(description: 'Live Helper Chat user ID of the operator')]
        int $user_id,
        #[Schema(description: 'Mail conversation ID (lhc_mailconv_conversation.id)')]
        int $mail_id,
        #[Schema(description: '`see` to check list visibility, `view` to open the email conversation, `edit` to also reply in it. Defaults to `view`.')]
        ?string $action = null
    ): array {
        $user = \erLhcoreClassModelUser::fetch($user_id);
        if (!($user instanceof \erLhcoreClassModelUser)) {
            throw new ToolCallException('User with ID ' . $user_id . ' was not found.');
        }

        $conv = \erLhcoreClassModelMailconvConversation::fetch($mail_id);
        $isArchive = false;

        if (!($conv instanceof \erLhcoreClassModelMailconvConversation)) {
            $mailData = \LiveHelperChat\mailConv\Archive\Archive::fetchMailById($mail_id);
            if (isset($mailData['mail']) && $mailData['mail'] instanceof \erLhcoreClassModelMailconvConversation) {
                $conv = $mailData['mail'];
                $isArchive = true;
            }
        }

        if (!($conv instanceof \erLhcoreClassModelMailconvConversation)) {
            throw new ToolCallException('Email conversation with ID ' . $mail_id . ' was not found.');
        }

        $action = $action !== null && trim($action) !== '' ? strtolower(trim($action)) : 'view';
        $accessArray = \erLhcoreClassRole::accessArrayByUserID($user_id);

        $access = Access::mailAccess($user_id, $conv, $action, $accessArray, $user, $isArchive);
        $departments = Access::userDepartments($user_id, $user);
        $department = \erLhcoreClassModelDepartament::fetch($conv->dep_id);

        $actionVerb = $action == 'edit' ? 'reply to' : ($action == 'see' ? 'see in list' : 'open');

        $result = array(
            'question' => 'Why user #' . $user_id . ' cannot ' . $actionVerb . ' email #' . $mail_id . '?',
            'answer' => $access['allowed']
                ? 'User CAN ' . $actionVerb . ' this email conversation.'
                : 'User CANNOT ' . $actionVerb . ' this email conversation: ' . implode(' ', $access['reasons']),
            'allowed' => $access['allowed'],
            'can_see' => $access['can_see'],
            'can_open' => $access['can_open'],
            'can_reply' => $access['can_reply'],
            'is_archive' => $isArchive,
            'action' => $action,
            'blocked_by' => $access['blocked_by'],
            'reasons' => $access['reasons'],
            'list_visibility' => array(
                'visible' => $access['list_visibility']['visible'],
                'blocked_by' => $access['list_visibility']['blocked_by'],
                'reasons' => $access['list_visibility']['reasons'],
            ),
            'checks' => $access['checks'],
            'user' => array(
                'id' => $user_id,
                'disabled' => $user->disabled == 1,
                'invisible_mode' => $user->invisible_mode == 1,
                'departments' => $departments,
            ),
            'mail' => array(
                'id' => (int)$conv->id,
                'status' => (int)$conv->status,
                'dep_id' => (int)$conv->dep_id,
                'mailbox_id' => (int)$conv->mailbox_id,
                'assignee_user_id' => (int)$conv->user_id,
                'ctime' => (int)$conv->ctime,
                'is_archive' => $isArchive,
            ),
            'department' => $department instanceof \erLhcoreClassModelDepartament ? array(
                'id' => (int)$department->id,
                'label' => 'Department #' . (int)$department->id,
                'disabled' => $department->disabled == 1,
                'hidden' => $department->hidden == 1,
                'archive' => $department->archive == 1,
            ) : array(
                'id' => (int)$conv->dep_id,
                'label' => 'Department #' . (int)$conv->dep_id,
                'found' => false,
            ),
            'notes' => array(),
        );

        if ($user->disabled == 1) {
            $result['notes'][] = 'Operator account is disabled (`lh_users`.`disabled` = 1), it cannot log in, so every access check fails.';
        }

        if ($isArchive) {
            $result['notes'][] = 'Email conversation was found in a mail archive table, not the active conversation table.';
        }

        if (!$departments['all_departments'] && !empty($departments['read_only_department_ids'])) {
            $result['notes'][] = 'Operator has read only access to departments [' . implode(', ', $departments['read_only_department_ids']) . '].';
        }

        return $result;
    }
}
