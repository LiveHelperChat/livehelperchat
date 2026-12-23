<?php

header('X-Frame-Options: DENY');

$tpl = erLhcoreClassTemplate::getInstance( 'lhuser/forgotpassword.tpl.php');

$possibleLoginSiteAccess = array();

$configInstance = erConfigClassLhConfig::getInstance();

$adminSiteAccess = $configInstance->getSetting('site', 'default_admin_site_access', false);

if (is_array($adminSiteAccess)) {
    $possibleLoginSiteAccess = $adminSiteAccess;
} else {
    $possibleLoginSiteAccess[] = 'site_admin';
}

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.login_site_access', array('loginSiteAccess' => & $possibleLoginSiteAccess));

$instance = erLhcoreClassSystem::instance();

if (!in_array($instance->SiteAccess, $possibleLoginSiteAccess)) {
    $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error.tpl.php');
    $tpl->set('errors', [erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Invalid back office URL')]);
    $tpl->set('hideErrorButton',true);
    $Result['pagelayout'] = 'login';
    $Result['content'] = $tpl->fetch();
    return;
}

// Refuse upfront if login is not allowed from this IP
if (!erLhcoreClassUserUtils::isLoginIpAllowed()) {
    $Result = erLhcoreClassUserUtils::getLoginIpDeniedResult();
    return;
}

$currentUser = erLhcoreClassUser::instance();

if (isset($_POST['Forgotpassword'])) {

	$definition = array(
        'Email' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::REQUIRED, 'validate_email'
        )
    );

    $form = new ezcInputForm( INPUT_POST, $definition );

    $Errors = array();
    
    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('user/forgotpassword');
        exit;
    }
    
    // A blocked IP gets no further. Checked before the e-mail lookup, so the answer is the same for any e-mail.
    $throttleSecondsLeft = erLhcoreClassModelUserLogin::getThrottleSecondsLeft();

    if ($throttleSecondsLeft > 0) {
        header('Retry-After: ' . $throttleSecondsLeft);
        $Errors[] = erLhcoreClassModelUserLogin::getThrottleMessage($throttleSecondsLeft);
    } elseif ( !$form->hasValidData( 'Email' ) )
    {
        $Errors[] =  erTranslationClassLhTranslation::getInstance()->getTranslation('user/forgotpassword','Invalid e-mail address!');
    }

    if ($throttleSecondsLeft == 0) {
        $captchaValidation = \LiveHelperChat\Validators\CaptchaValidator::validateAuthCaptcha($_POST, 'forgot_password_action');
        if ($captchaValidation['valid'] !== true) {
            $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Captcha validation failed');
        }
    }

	if (count($Errors) == 0) {

		$userID = erLhcoreClassModelUser::fetchUserByEmail($form->Email);

		// Counts toward the IP throttle whether the e-mail exists or not
		erLhcoreClassModelUserLogin::logForgotPasswordRequest($userID);

		if ($userID !== false) {

            $host = erConfigClassLhConfig::getInstance()->getSetting( 'site', 'site_address', false);

            if (!empty($host)) {
                $host = erLhcoreClassSystem::getHost();
            }

			$adminEmail = erConfigClassLhConfig::getInstance()->getSetting( 'site', 'site_admin_email' );

			$UserData = erLhcoreClassUser::getSession()->load( 'erLhcoreClassModelUser', $userID );

			erLhcoreClassModelForgotPassword::deleteExpiredHashes();

			$hash = erLhcoreClassModelForgotPassword::randomPassword(40);

			if (erLhcoreClassModelForgotPassword::setRemindHash($UserData->id,$hash)) {

			$mail = new PHPMailer();
			$mail->CharSet = "UTF-8";
			$mail->From = $adminEmail;

			$mail->FromName = erConfigClassLhConfig::getInstance()->getSetting( 'site', 'title' );
			$mail->Subject = erTranslationClassLhTranslation::getInstance()->getTranslation('user/forgotpassword','Password remind');

			// HTML body
			$body  = erTranslationClassLhTranslation::getInstance()->getTranslation('user/forgotpassword','Click this link and You will be able to change a password').' </br><a href="' . $host . erLhcoreClassDesign::baseurl('user/remindpassword').'/'.$hash.'">Restore password</a>';

			// Plain text body
			$text_body  = erTranslationClassLhTranslation::getInstance()->getTranslation('user/forgotpassword','Click this link and You will be able to change a password').' - ' . $host . erLhcoreClassDesign::baseurl('user/remindpassword').'/'.$hash;

			$mail->Body    = $body;
			$mail->AltBody = $text_body;
			$mail->AddAddress( $UserData->email, $UserData->username);

			erLhcoreClassChatMail::setupSMTP($mail);

			$mail->Send();
			$mail->ClearAddresses();

			} // end setRemindHash check

			$tpl = erLhcoreClassTemplate::getInstance( 'lhuser/forgotpasswordsent.tpl.php');

		} else {
            // Constant-time response: random delay between 2 and 3 seconds to match the time taken when a user is found and an e-mail is sent
            usleep(random_int(2000000, 3000000));
            $tpl = erLhcoreClassTemplate::getInstance( 'lhuser/forgotpasswordsent.tpl.php');
		}

    }  else {
        $tpl->set('errors',$Errors);
    }
}

$Result['content'] = $tpl->fetch();
$Result['pagelayout'] = 'login';

?>
