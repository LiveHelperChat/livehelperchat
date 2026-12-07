<?php 
header('content-type: application/json; charset=utf-8');

if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
	echo json_encode(array('error' => 'true', 'result' => 'Invalid CSRF Token' ));
	exit;
}

$definition = array(
		'data' => new ezcInputFormDefinitionElement(
				ezcInputFormDefinitionElement::REQUIRED, 'unsafe_raw'
		)
);

$form = new ezcInputForm( INPUT_POST, $definition );

$onlineUser = erLhcoreClassModelChatOnlineUser::fetch($Params['user_parameters']['online_user_id']);

if (!($onlineUser instanceof erLhcoreClassModelChatOnlineUser)) {
    echo json_encode(array('error' => 'true', 'result' => 'Visitor was not found'));
    exit;
}

if (!\LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($onlineUser, array('current_user' => $currentUser, 'write' => true))) {
    echo json_encode(array('error' => 'true', 'result' => 'No permission to access this visitor'));
    exit;
}

if ($form->hasValidData('data')) {
	$onlineUser->notes = $form->data;
	$onlineUser->saveThis();
}

echo json_encode(array());
exit;
?>