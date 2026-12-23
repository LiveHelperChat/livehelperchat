<?php

// Refuse upfront if login is not allowed from this IP
if (!erLhcoreClassUserUtils::isLoginIpAllowed()) {
    $Result = erLhcoreClassUserUtils::getLoginIpDeniedResult();
    return;
}

$tpl = erLhcoreClassTemplate::getInstance( 'lhuser/updatepassword.tpl.php');

$userId = (int)$Params['user_parameters']['user_id'];
$ts = (int)$Params['user_parameters']['ts'];
$hash = $Params['user_parameters']['hash'];

// Password update logs the user in without a permission check, so it's allowed only on a back office site access
if (!erLhcoreClassUserUtils::validateLoginSiteAccess()) {
    $tpl->set('errors', array(erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Invalid back office URL')));
} elseif ($ts > time()) {

    $secretHash = erConfigClassLhConfig::getInstance()->getSetting( 'site', 'secrethash' );
    $hashToVerify = hash_hmac('sha256', implode(',', array($userId,$ts)), $secretHash);

    if (is_string($hash) && hash_equals($hashToVerify, $hash)) {

        $user = erLhcoreClassModelUser::fetch($userId);

        if (isset($_POST['UpdatePassword'])) {

            $validRequest = true;
            if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
                if ($isExternalRequest) {
                    $tpl->set('errors', array(erTranslationClassLhTranslation::getInstance()->getTranslation('user/login', 'CSFR token is invalid, try to resubmit form')));
                    $validRequest = false;
                }
            }

            if (!($user instanceof erLhcoreClassModelUser)) {
                $tpl->set('errors', array(erTranslationClassLhTranslation::getInstance()->getTranslation('user/login', 'User could not be found!')));
                $validRequest = false;
            }

            if ($validRequest == true) {

                $Errors = erLhcoreClassUserValidator::validatePasswordChange($user, $Errors);

                if (count($Errors) == 0) {

                    $pendResetPassword = erLhcoreClassModelUserLogin::findOne(array('filter' => array(
                            'type' => erLhcoreClassModelUserLogin::TYPE_PASSWORD_RESET_REQUEST,
                            'status' => erLhcoreClassModelUserLogin::STATUS_PENDING,
                            'user_id' => $user->id)));

                    // Update password change request
                    if ($pendResetPassword instanceof erLhcoreClassModelUserLogin) {
                        $pendResetPassword->status = erLhcoreClassModelUserLogin::STATUS_COMPLETED;
                        $pendResetPassword->updateThis();

                        erLhcoreClassModelUserLogin::logUserAction(array(
                            'type' => erLhcoreClassModelUserLogin::TYPE_PASSWORD_UPDATED,
                            'user_id' => $user->id,
                            'msg' => erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Password changed')
                        ));
                    }

                    $user->force_logout = 0;
                    $user->llogin = time();

                    erLhcoreClassUser::getSession()->update($user);

                    // Password rotation has to rotate the REST API tokens as well
                    erLhcoreClassModelUserSession::revokeForUser($user->id);
                                        
                    // Login user instantly as during password change they verified their logins
                    if (erLhcoreClassUserUtils::fetchAutologinUser($user->id) !== false) {
                        erLhcoreClassUser::instance()->setLoggedUser($user->id);
                        erLhcoreClassUser::instance()->refreshSessionPasswordHash($user);
                    }

                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.2fa_intercept', array('current_user' => erLhcoreClassUser::instance()));
                    
                    $tpl->set('account_updated','done');

                }  else {
                    $tpl->set('errors',$Errors);
                }
            }
        }

    } else {
        $tpl->set('errors',array('Invalid hash!'));
    }
} else {
    $tpl->set('errors',array('Password update link has expired!'));
}

$tpl->set('hash',$hash);
$tpl->set('ts',$ts);
$tpl->set('userId',$userId);

$Result['content'] = $tpl->fetch();
$Result['path'] = array(array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('system/htmlcode','System configuration')),
    array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Update password')));

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.updatepassword', array('result' => & $Result));

$pagelayout = erConfigClassLhConfig::getInstance()->getOverrideValue('site','login_pagelayout');
if ($pagelayout != null)
    $Result['pagelayout'] = 'login';

?>