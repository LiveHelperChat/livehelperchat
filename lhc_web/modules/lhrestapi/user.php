<?php

try
{
    erLhcoreClassRestAPIHandler::validateRequest();

    $requestBody = json_decode(file_get_contents('php://input'),true);

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $user = new erLhcoreClassModelUser();

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'createuser')) {
            throw new Exception('You do not have permission to create a user. `lhuser`, `createuser` is required.');
        }

    } elseif ($_SERVER['REQUEST_METHOD'] == 'GET' || $_SERVER['REQUEST_METHOD'] == 'PUT') {

        $user = erLhcoreClassModelUser::fetch((int)$Params['user_parameters']['id']);

        if (!($user instanceof erLhcoreClassModelUser)) {
            throw new Exception('User could not be found!');
        }

        if ( $_SERVER['REQUEST_METHOD'] == 'PUT' && !erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'edituser') && $user->id != erLhcoreClassRestAPIHandler::getUserId()) {
            throw new Exception('You do not have permission to edit a user. `lhuser`, `edituser` is required.');
        }

        // Same rule as in `modules/lhuser/edit.php`. Own account always passes as operator can work with the groups they belong to.
        if ($_SERVER['REQUEST_METHOD'] == 'PUT' && erLhcoreClassGroupRole::canEditUserGroups(erLhcoreClassRestAPIHandler::getUser(), $user) !== true) {
            throw new Exception('You do not have permission to edit this user. `lhuser`, `editusergroupall` is required or to have access to all of the user groups.');
        }

        if ($_SERVER['REQUEST_METHOD'] == 'GET' && !erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'userlist') && $user->id != erLhcoreClassRestAPIHandler::getUserId()) {
            throw new Exception('You do not have permission to list a users. `lhuser`, `userlist` is required.');
        }

        if ($_SERVER['REQUEST_METHOD'] == 'GET') {
            unset($user->password);
            erLhcoreClassRestAPIHandler::outputResponse(array
                (
                    'error' => false,
                    'result' => erLhcoreClassRestAPIUserValidator::formatAPI($user)
                )
            );
            exit;
        }

    } elseif ($_SERVER['REQUEST_METHOD'] == 'DELETE') {
        $user = erLhcoreClassModelUser::fetch((int)$Params['user_parameters']['id']);
        if (!($user instanceof erLhcoreClassModelUser)) {
            throw new Exception('User could not be found!');
        }

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'deleteuser')) {
            throw new Exception('You do not have permission to delete a user. `lhuser`, `deleteuser` is required.');
        }

        // Own and admin accounts are protected same as in `modules/lhuser/delete.php`
        if ($user->id == erLhcoreClassRestAPIHandler::getUserId()) {
            throw new Exception('You can not delete your own account!');
        }

        if ($user->id == 1) {
            throw new Exception('admin account never can be deleted!');
        }

        // Same groups rule as in `modules/lhuser/edit.php`
        if (erLhcoreClassGroupRole::canEditUserGroups(erLhcoreClassRestAPIHandler::getUser(), $user) !== true) {
            throw new Exception('You do not have permission to delete this user. `lhuser`, `editusergroupall` is required or to have access to all of the user groups.');
        }

        $user->removeThis();

        erLhcoreClassRestAPIHandler::outputResponse(array('error' => false, 'result' => true));
        exit;
    } else {
        // HEAD, PATCH etc. Without this, code below would continue with an undefined user
        throw new Exception('Request method is not supported! Supported methods are GET, POST, PUT, DELETE.');
    }

    $groups_can_edit = erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'editusergroupall') == true ? true : erLhcoreClassGroupRole::getGroupsAccessedByUser(erLhcoreClassRestAPIHandler::getUser() );
    $userParams = array('payload_data' => $requestBody, 'show_all_pending' => 1, 'global_departament' => array(), 'groups_can_read' => array(), 'groups_can_edit' => ($groups_can_edit === true ? true : $groups_can_edit['groups']));

    $userDisabled = $user->disabled;
    $passwordHashBefore = $user->password;
    $previousState = erLhcoreClassRestAPIUserValidator::getPreviousState($user);

    $Errors = erLhcoreClassRestAPIUserValidator::validateUser($user, $userParams);
    $Errors = array_merge($Errors, erLhcoreClassRestAPIUserValidator::validateChangesPermissions($user, $previousState, $requestBody));

    if (count($Errors) == 0)
    {

        $db = ezcDbInstance::get();

        $db->beginTransaction();

        $user->saveThis();

        if ($userDisabled != $user->disabled) {
            erLhcoreClassUserDep::changeDisableStatus($user->id, $user->disabled == 1);
        }

        if ($user->disabled == 0) {
            if (isset($user->departments_ids_array)) {
                if (count($user->departments_ids_array) > 0) {
                    erLhcoreClassUserDep::addUserDepartaments($user->departments_ids_array, $user->id, $user, $user->departments_ids_read_array);
                } else {
                    erLhcoreClassUserDep::addUserDepartaments(array(), $user->id, $user, $user->departments_ids_read_array);
                }
            }

            if (isset($user->user_groups_id)) {
                $user->setUserGroups();
            }

            if (isset($user->department_groups)) {
                erLhcoreClassModelDepartamentGroupUser::addUserDepartmentGroups($user, $user->department_groups);
            }
        }


        erLhcoreClassUserDep::setHideOnlineStatus($user);


        $user->refreshThis();

        $userPhotoErrors = erLhcoreClassRestAPIUserValidator::validateOperatorPhotoPayload($user, array('payload' => $requestBody));

        if ($userPhotoErrors !== false && count($userPhotoErrors) == 0) {
            $user->saveThis();
        }

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.user_created', array('userData' => & $user, 'password' => $user->password_front));

        $db->commit();

        // Password rotation has to rotate the REST API tokens as well
        if ($passwordHashBefore !== $user->password) {
            erLhcoreClassModelUserSession::revokeForUser($user->id);
        }

    }  else {
        throw new Exception(implode("\n",$Errors));
    }

    unset($user->password);
    erLhcoreClassRestAPIHandler::outputResponse(array
        (
            'error' => false,
            'result' => erLhcoreClassRestAPIUserValidator::formatAPI($user)
        )
    );

} catch (Exception $e) {
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}

exit();

