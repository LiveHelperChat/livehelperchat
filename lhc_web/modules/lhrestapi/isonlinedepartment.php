<?php

erLhcoreClassRestAPIHandler::setHeaders();

try {
    erLhcoreClassRestAPIHandler::validateRequest();

    $department = erLhcoreClassModelDepartament::fetch((int)$Params['user_parameters']['department_id']);

    if (!($department instanceof erLhcoreClassModelDepartament)) {
        throw new Exception('Department could not be found!');
    }

    $apiUser = erLhcoreClassRestAPIHandler::getUser();

    // Operator has to have access to all departments, to see all departments or to be a member of requested department
    if (
        $apiUser->all_departments == 0 &&
        !erLhcoreClassRestAPIHandler::hasAccessTo('lhdepartment', 'see_all') &&
        !in_array($department->id, erLhcoreClassUserDep::getUserDepartaments($apiUser->id, $apiUser->cache_version))
    ) {
        throw new Exception('You do not have permission to check this department status. `lhdepartment`, `see_all` is required or you have to be a member of the department.');
    }

    erLhcoreClassRestAPIHandler::outputResponse(array(
        'isonline' => erLhcoreClassChat::isOnline(
            (int)$department->id,
            true,
            array (
                'online_timeout' => (int)erLhcoreClassModelChatConfig::fetch('sync_sound_settings')->data['online_timeout'],
                'exclude_bot' => (isset($_GET['exclude_bot']) && $_GET['exclude_bot'] == 'true'),
                'ignore_user_status' => (isset($_GET['ignore_user_status']) && $_GET['ignore_user_status'] == 'true'),
                'include_users' => (isset($_GET['include_users']) && $_GET['include_users'] == 'true'),
                'exclude_online_hours' => (isset($_GET['exclude_online_hours']) && $_GET['exclude_online_hours'] == 'true')
            )
        )
    ));

} catch (Exception $e) {
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}

exit();
