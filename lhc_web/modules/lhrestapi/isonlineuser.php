<?php

erLhcoreClassRestAPIHandler::setHeaders();

try {
    erLhcoreClassRestAPIHandler::validateRequest();

    $user = erLhcoreClassModelUser::fetch((int)$Params['user_parameters']['user_id']);

    if (!($user instanceof erLhcoreClassModelUser)) {
        throw new Exception('User could not be found!');
    }

    $apiUser = erLhcoreClassRestAPIHandler::getUser();

    // Own status can always be checked
    if ($user->id != $apiUser->id && !erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'userlistonlineall')) {

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhuser', 'userlistonline')) {
            throw new Exception('You do not have permission. `lhuser`, `userlistonline` or `lhuser`, `userlistonlineall` is required.');
        }

        // `userlistonline` allows to see only operators from the same departments
        $sharesDepartment = false;

        if ($apiUser->all_departments == 1 || $user->all_departments == 1) {
            $sharesDepartment = true;
        } else {
            $apiUserDepartments = array_diff(erLhcoreClassUserDep::getUserDepartaments($apiUser->id, $apiUser->cache_version), array(0, -1));
            $userDepartments = array_diff(erLhcoreClassUserDep::getUserDepartaments($user->id, $user->cache_version), array(0, -1));
            $sharesDepartment = !empty(array_intersect($apiUserDepartments, $userDepartments));
        }

        if ($sharesDepartment === false) {
            throw new Exception('You do not have permission to check this operator status. Operator does not belong to any of your departments. `lhuser`, `userlistonlineall` is required.');
        }
    }

    erLhcoreClassRestAPIHandler::outputResponse(array(
        'isonline' => erLhcoreClassChat::isOnlineUser((int)$user->id, array(
            'online_timeout' => (int)erLhcoreClassModelChatConfig::fetch('sync_sound_settings')->data['online_timeout']
        ))
    ));

} catch (Exception $e) {
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}

exit();
