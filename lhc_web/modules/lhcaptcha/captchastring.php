<?php
erLhcoreClassRestAPIHandler::setHeaders();

header('P3P:CP="IDC DSP COR ADM DEVi TAIi PSA PSD IVAi IVDi CONi HIS OUR IND CNT"');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT' );
header('Last-Modified: ' . gmdate( 'D, d M Y H:i:s',time()+60*60*8 ) . ' GMT' );
header('Cache-Control: no-store, no-cache, must-revalidate' );
header('Cache-Control: post-check=0, pre-check=0', false );
header('Pragma: no-cache' );

$validDomains = (string)erLhcoreClassModelChatConfig::fetch('valid_domains')->current_value;
if (trim($validDomains) !== '' && !erLhcoreClassChatValidator::isAllowedWidgetOrigin(erLhcoreClassChatValidator::getWidgetOrigin(), $validDomains)) {
	echo json_encode(array('result' => 'false'));
	exit;
}

$hash =  hash('sha256',erLhcoreClassIPDetect::getFingerprint() . $Params['user_parameters']['timets'] . erConfigClassLhConfig::getInstance()->getSetting( 'site', 'secrethash' ));

if ( !is_numeric($Params['user_parameters']['timets']) || (time()-$Params['user_parameters']['timets']) > 600 || (time()-($Params['user_parameters']['timets'] - 600)) < 0) {
	echo json_encode(array('result' => 'false'));
	exit;
}

if (erLhcoreClassModelChatConfig::fetch('session_captcha')->current_value == 1) {
	// Start session if required only
	$currentUser = erLhcoreClassUser::instance();
	
	$_SESSION[erLhcoreClassIPDetect::getIP()][$Params['user_parameters']['captcha_name']] = $hash;
}

echo json_encode(array('result' => $hash, 'ip' => erLhcoreClassIPDetect::getIP()));

exit;