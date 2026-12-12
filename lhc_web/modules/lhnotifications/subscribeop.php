<?php

erLhcoreClassRestAPIHandler::setHeaders();

if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
    http_response_code(403);
    echo json_encode(array('error' => true, 'msg' => 'Invalid CSRF token!'));
    exit;
}

$subscription = file_get_contents('php://input');

$isUnsub = isset($Params['user_parameters_unordered']['action']) && $Params['user_parameters_unordered']['action'] == 'unsub';

if (!$isUnsub) {
    try {
        erLhcoreClassNotifications::validateSubscriptionPayload($subscription, false);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(array('error' => true, 'msg' => $e->getMessage()));
        exit;
    }
}

$db = ezcDbInstance::get();

try {
    $db->beginTransaction();

    $subscriberHash = md5($subscription);

    $notificationSubscriber = \LiveHelperChat\Models\Notifications\OperatorSubscriber::findOne(array('filter' => array('subscriber_hash' => $subscriberHash)));

    if ($isUnsub) {
        if ($notificationSubscriber instanceof \LiveHelperChat\Models\Notifications\OperatorSubscriber) {
            $notificationSubscriber->removeThis();
        }
        $db->commit();
        exit;
    }

    if (!($notificationSubscriber instanceof \LiveHelperChat\Models\Notifications\OperatorSubscriber)) {
        $notificationSubscriber = new \LiveHelperChat\Models\Notifications\OperatorSubscriber();
        $notificationSubscriber->subscriber_hash = $subscriberHash;
        $notificationSubscriber->ctime = time();
    }

    // Finish saving subscription
    $detect = new Mobile_Detect;
    $notificationSubscriber->user_id = $currentUser->getUserID();
    $notificationSubscriber->uagent = mb_substr((string)$detect->getUserAgent(), 0, 250);
    $notificationSubscriber->device_type = ($detect->isMobile() ? ($detect->isTablet() ? 2 : 1) : 0);
    $notificationSubscriber->ip = erLhcoreClassIPDetect::getIP();
    $notificationSubscriber->utime = time();
    $notificationSubscriber->params = $subscription;
    $notificationSubscriber->saveThis();

    $db->commit();

} catch (Exception $e) {
    $db->rollback();
    throw $e;
}

exit;
?>