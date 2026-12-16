<?php

if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
	echo erLhcoreClassChat::safe_json_encode(array('error' => 'true', 'result' => 'Invalid CSFR Token' ));
	exit;
}

$archive = new erLhcoreClassModelChatArchiveRange();

$definition = array(
		'id' => new ezcInputFormDefinitionElement(
				ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1)
		)
);

$form = new ezcInputForm( INPUT_POST, $definition );
$Errors = array();

if ( !$form->hasValidData( 'id' ) ) {
	echo erLhcoreClassChat::safe_json_encode(array('error' => 'true', 'result' => 'Invalid archive ID' ));
	exit;
} else {
	$archiveChat = erLhcoreClassModelChatArchiveRange::fetch($form->id);

	if (!is_object($archiveChat)) {
		echo erLhcoreClassChat::safe_json_encode(array('error' => 'true', 'result' => 'Archive not found!' ));
		exit;
	}

	$status = $archiveChat->process();

	$tpl = erLhcoreClassTemplate::getInstance( 'lhchatarchive/archivechats.tpl.php');
	$tpl->set('status', $status);
	$tpl->set('archive', $archiveChat);
	$status['result'] = $tpl->fetch();

	echo erLhcoreClassChat::safe_json_encode($status);
}

exit;

?>