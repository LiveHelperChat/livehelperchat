<?php

try
{
    erLhcoreClassRestAPIHandler::validateRequest();

    $requestBody = json_decode(file_get_contents('php://input'),true);

    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'use')) {
        throw new Exception('You do not have permission. `lhchat`, `use` is required.');
    }

    // Attributes an operator may set through the API, for a new and for an existing chat. Everything
    // else (id, hash, ip, time, counters, last_msg_id, ...) is ignored, so a full chat object can be
    // posted back. `operation` and `operation_admin` are executed as JavaScript, never add them here.
    $editableAttributes = array(
        'nick', 'email', 'phone', 'city', 'country_code', 'country_name', 'lat', 'lon',
        'remarks', 'additional_data', 'chat_variables', 'product_id', 'unanswered_chat',
        'status_sub', 'status_sub_arg', 'status_sub_sub'
    );

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {

        // Refused before chat is created. Same permissions are required as to change an existing chat
        if (isset($requestBody['main_attr']) && is_array($requestBody['main_attr'])) {
            $mainAttr = $requestBody['main_attr'];

            if (isset($mainAttr['dep_id']) && !erLhcoreClassRestAPIHandler::hasAccessToWriteDepartment($mainAttr['dep_id'])) {
                throw new Exception('You do not have permission to create a chat in the selected department.');
            }

            if (!empty($mainAttr['user_id']) && (int)$mainAttr['user_id'] != erLhcoreClassRestAPIHandler::getUserId() && !erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'modifychatcore') && !erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'changeowner')) {
                throw new Exception('You do not have permission to assign the chat to another operator. `lhchat`, `modifychatcore` or `changeowner` is required.');
            }

            if (isset($mainAttr['status']) && !in_array((int)$mainAttr['status'], array(erLhcoreClassModelChat::STATUS_PENDING_CHAT, erLhcoreClassModelChat::STATUS_ACTIVE_CHAT, erLhcoreClassModelChat::STATUS_CLOSED_CHAT)) && !erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'canchangechatstatus')) {
                throw new Exception(erLhcoreClassRestAPIHandler::getChatStatusPermissionError((int)$mainAttr['status']));
            }

            // Visitor details do not require `modifychat`, the same ones are accepted in `fields`
            if (!empty($mainAttr['unanswered_chat']) && !erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'modifychatcore')) {
                throw new Exception('You do not have permission to change `unanswered_chat`. `lhchat`, `modifychatcore` is required.');
            }
        }

        $restAPI = array('ignore_captcha' => true, 'ignore_geo' => true, 'collect_all' => true);

        include "modules/lhwidgetrestapi/submitonline.php";

        if ($outputResponse['success'] === false) {
            $errors = $Errors;
            throw new Exception(implode("\n",$outputResponse['errors']));
        }

        if (isset($requestBody['main_attr']) && is_array($requestBody['main_attr'])) {
            $userData = erLhcoreClassRestAPIHandler::getUser();
            foreach ($requestBody['main_attr'] as $attr => $valueAttr) {
                if ($attr == 'status') {
                    erLhcoreClassChatHelper::changeStatus(array(
                        'user' => $userData,
                        'chat' => $chat,
                        'status' => (int)$valueAttr,
                        'allow_close_remote' => erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'allowcloseremote')
                    ));
                } elseif ($attr == 'dep_id' || $attr == 'user_id') {
                    // Same value as the one permissions were checked for
                    if ($valueAttr !== null) {
                        $chat->{$attr} = (int)$valueAttr;
                    }
                } elseif (in_array($attr, $editableAttributes, true)) {
                    $chat->{$attr} = $valueAttr;
                } else {
                    // Set only while chat is created, e.g chat is imported from a third party system
                    $creationValue = \LiveHelperChat\Validators\RestAPI\ChatValidator::validateChatCreationAttribute($attr, $valueAttr);
                    if ($creationValue !== null) {
                        $chat->{$attr} = $creationValue;
                    }
                }
            }

            $chat->updateThis();
        }


    } else if ($_SERVER['REQUEST_METHOD'] == 'PUT') {
        // Locked, chat is saved in full below. An unlocked copy wrote back stale status/owner
        // over a concurrent accept, close or transfer.
        $db = ezcDbInstance::get();
        $db->beginTransaction();
        $transactionStarted = true;

        $chat = erLhcoreClassModelChat::fetchAndLock((int)$Params['user_parameters']['id']);
        if (!($chat instanceof erLhcoreClassModelChat)) {
            throw new Exception('Chat could not be found!');
        }

        if (!erLhcoreClassRestAPIHandler::hasAccessToWrite($chat) || !erLhcoreClassRestAPIHandler::hasAccessToRead($chat)) {
            throw new Exception('You do not have permission. Please check that current user has permission to write to selected department.');
        }

        // Permissions required to change an attribute, same as in chat/modifychat
        $attributesPermissions = array(
            'nick' => array('modifychat'),
            'email' => array('modifychat', 'chat_see_email', 'chat_see_unhidden_email'),
            'phone' => array('modifychat', 'use_unhidden_phone'),
            'city' => array('modifychat'),
            'country_code' => array('modifychat'),
            'country_name' => array('modifychat'),
            'lat' => array('modifychat'),
            'lon' => array('modifychat'),
            'additional_data' => array('modifychat'),
            'chat_variables' => array('modifychat'),
            'unanswered_chat' => array('modifychatcore')
        );

        $restApiUser = erLhcoreClassRestAPIHandler::getUser();

        foreach ($requestBody as $attr => $value) {
            if ($attr == 'id') {
                continue;
            }

            if ($attr == 'status') {
                if (!erLhcoreClassRestAPIHandler::canChangeChatStatus($chat, (int)$value)) {
                    if ((int)$value == $chat->status) {
                        continue; // Full chat object was posted back
                    }
                    throw new Exception(erLhcoreClassRestAPIHandler::getChatStatusPermissionError((int)$value));
                }

                erLhcoreClassChatHelper::changeStatus(array(
                    'user' => $restApiUser,
                    'chat' => $chat,
                    'status' => (int)$value,
                    'allow_close_remote' => erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'allowcloseremote')
                ));
                continue;
            }

            if ($attr == 'dep_id') {
                $newDepartmentId = (int)$value;

                if ($newDepartmentId != (int)$chat->dep_id) {
                    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'modifychatcore')) {
                        throw new Exception('You do not have permission to change the chat department. `lhchat`, `modifychatcore` is required.');
                    }

                    $readOnlyDepartments = erLhcoreClassUserDep::getUserReadDepartments($restApiUser->id, $restApiUser->cache_version);

                    if (in_array($newDepartmentId, $readOnlyDepartments) ||
                        ($restApiUser->all_departments == 0 && !in_array($newDepartmentId, erLhcoreClassUserDep::getUserDepartaments($restApiUser->id, $restApiUser->cache_version)))) {
                        throw new Exception('You do not have permission to change the chat to the selected department.');
                    }

                    $chat->dep_id = $newDepartmentId;
                }

                continue;
            }

            if ($attr == 'user_id') {
                $newUserId = (int)$value;

                // Only unassigned chat can be taken without a permission to change an owner
                $takesUnassigned = (int)$chat->user_id == 0 && $newUserId == erLhcoreClassRestAPIHandler::getUserId();

                if ($newUserId != (int)$chat->user_id && !$takesUnassigned && !erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'modifychatcore') && !erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', 'changeowner')) {
                    throw new Exception('You do not have permission to change the chat owner. `lhchat`, `modifychatcore` or `changeowner` is required.');
                }

                $chat->user_id = $newUserId;
                continue;
            }

            if (in_array($attr, $editableAttributes, true)) {

                // Value was not changed or it is the masked one we have returned
                $sameValue = is_scalar($value) || $value === null ? (string)$value === (string)$chat->{$attr} : $value == $chat->{$attr};

                if ($sameValue || (in_array($attr, array('email', 'phone')) && $chat->{$attr} != '' && $value === erLhcoreClassRestAPIHandler::maskChatAttribute($attr, $chat->{$attr}))) {
                    continue;
                }

                foreach (isset($attributesPermissions[$attr]) ? $attributesPermissions[$attr] : array() as $permission) {
                    if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhchat', $permission)) {
                        throw new Exception('You do not have permission to change `' . $attr . '`. `lhchat`, `' . $permission . '` is required.');
                    }
                }

                $chat->{$attr} = $value;
            }
        }

        $chat->saveThis();

        $db->commit();
        $transactionStarted = false;

    } elseif ($_SERVER['REQUEST_METHOD'] == 'DELETE') {
        $chat = erLhcoreClassModelChat::fetch((int)$Params['user_parameters']['id']);
        if (!($chat instanceof erLhcoreClassModelChat)) {
            throw new Exception('Chat could not be found!');
        }

        if (
            erLhcoreClassRestAPIHandler::hasAccessToWrite($chat) && erLhcoreClassRestAPIHandler::hasAccessToRead($chat) &&
            (erLhcoreClassRestAPIHandler::hasAccessTo('lhchat','deleteglobalchat') || (erLhcoreClassRestAPIHandler::hasAccessTo('lhchat','deletechat') && $chat->user_id == erLhcoreClassRestAPIHandler::getUserId()))
        ) {
            $chat->removeThis();
        } else {
            throw new Exception('You do not have permission to delete this chat!');
        }

        erLhcoreClassRestAPIHandler::outputResponse(array('error' => false, 'result' => true));
        exit;
    } elseif ($_SERVER['REQUEST_METHOD'] == 'GET') {

        $chat = erLhcoreClassModelChat::fetch((int)$Params['user_parameters']['id']);

        if (!($chat instanceof erLhcoreClassModelChat)) {
            throw new Exception('Chat could not be found!');
        }

        if (isset($_GET['hash']) && !erLhcoreClassChat::safeHashEquals($chat->hash, $_GET['hash'])) {
            throw new Exception('Invalid hash');
        }

        if (isset($_GET['department_groups']) && $_GET['department_groups'] == 'true') {
            $chat->department_groups = array();
            foreach (erLhcoreClassModelDepartamentGroupMember::getList(array('filter' => array('dep_id' => $chat->dep_id))) as $depGroup) {
                $chat->department_groups[] = $depGroup->dep_group_id;
            }
        }

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('api.fetchchat', array('chat' => & $chat));

        $attributes = isset($_GET['attr']) ? explode(',',str_replace(' ','',$_GET['attr'])) : array();

        if (!erLhcoreClassRestAPIHandler::hasAccessToRead($chat)) {
            throw new Exception('You do not have permission. Please check that current user has permission to read to selected department.');
        }

        erLhcoreClassChat::prefillGetAttributesObject($chat, $attributes, array(), array('do_not_clean' => true));

        erLhcoreClassRestAPIHandler::outputResponse(array('error' => false, 'result' => $chat));
        exit;
    }

    erLhcoreClassRestAPIHandler::outputResponse(array
        (
            'error' => false,
            'result' => $chat
        )
    );

} catch (Exception $e) {
    if (isset($transactionStarted) && $transactionStarted === true) {
        $db->rollback();
    }
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'errors' => (isset($errors) ? $errors : array()),
        'result' => $e->getMessage()
    ));
}

exit();

