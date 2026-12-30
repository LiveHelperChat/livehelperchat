<?php

// Just extra security
header('X-Robots-Tag: noindex,nofollow');

// Autologin logs an operator in without a permission check, so it's allowed only on a back office site access
if (!erLhcoreClassUserUtils::validateLoginSiteAccess()) {
    $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error_autologin_user.tpl.php');
    $tpl->set('errors',array(erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Invalid back office URL')));
    $Result['content'] = $tpl->fetch();
    $Result['pagelayout'] = 'login';
    return;
}

// Refuse upfront if login is not allowed from this IP
if (!erLhcoreClassUserUtils::isLoginIpAllowed()) {
    $Result = erLhcoreClassUserUtils::getLoginIpDeniedResult();
    return;
}

$currentUser = erLhcoreClassUser::instance();
$instance = erLhcoreClassSystem::instance();

$data = erLhcoreClassModelChatConfig::fetch('autologin_data')->data;

$hash = $Params['user_parameters']['hash'];
$autologinConfiguration = false;

if (isset($data['autologin_options'])) {
    foreach ($data['autologin_options'] as $loginData) {
        if (erLhcoreClassUserUtils::isAutologinSecretValid($loginData['secret_hash'] ?? null) && is_string($hash) && hash_equals((string)$loginData['secret_hash'], $hash) && $loginData['ip'] != '' && erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(),explode(',',$loginData['ip']))) {
            $autologinConfiguration = $loginData;
            break;
        }
    }
}

if (is_array($autologinConfiguration)) {
    try {
         $userToLogin = erLhcoreClassModelUser::fetch($autologinConfiguration['user_id']);
    } catch (Exception $e) {
        die($e->getMessage());
    }

    if ($userToLogin instanceof erLhcoreClassModelUser) {

        if (($userToLogin = erLhcoreClassUserUtils::fetchAutologinUser($userToLogin)) === false) {
            $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error_autologin_user.tpl.php');
            $tpl->set('errors',array(erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Autologin is not allowed for this user')));
            $Result['content'] = $tpl->fetch();
            $Result['pagelayout'] = 'login';
            return $Result;
        }

        $userToLogin->force_logout = 0;
        $userToLogin->llogin = time();
        $userToLogin->updateThis(['update' => ['force_logout','llogin']]);

        erLhcoreClassUser::instance()->setLoggedUser($userToLogin->id);
        header('Location: ' .erLhcoreClassDesign::baseurldirect($autologinConfiguration['site_access']). '/' . ltrim((string)$autologinConfiguration['url'], '/') );
        exit;
    } else {
        $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error_autologin_user.tpl.php');
        $tpl->set('errors',array(erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Could not find a user')));
        $Result['content'] = $tpl->fetch();
        $Result['pagelayout'] = 'login';
        return $Result;
    }
} else {
    erLhcoreClassLog::write('Invalid autologin user hash from IP ' . erLhcoreClassIPDetect::getIP(),
        ezcLog::SUCCESS_AUDIT,
        array(
            'source' => 'lhc',
            'category' => 'autologin_failed',
            'line' => __LINE__,
            'file' => __FILE__,
            'object_id' => 0
        )
    );

    $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error_autologin_user.tpl.php');
    $tpl->set('errors',array(erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Invalid autologin hash')));
    $Result['content'] = $tpl->fetch();
    $Result['pagelayout'] = 'login';
    return $Result;
}

?>