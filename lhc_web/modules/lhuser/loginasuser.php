<?php

// Login as user logs an operator in without a permission check, so it's allowed only on a back office site access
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

$user = erLhcoreClassModelUser::fetch((int)$Params['user_parameters']['id']);

$hash = $Params['user_parameters_unordered']['hash'];
$ts = $Params['user_parameters_unordered']['ts'];

if ($user instanceof erLhcoreClassModelUser && is_string($hash) && hash_equals(sha1($user->id . '_' . $user->password . '_' . erConfigClassLhConfig::getInstance()->getSetting('site','secrethash') . '_' . $ts), $hash) && $ts > time() - 120) {

    if (erLhcoreClassUserUtils::fetchAutologinUser($user) === false) {
        $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error_autologin_user.tpl.php');
        $tpl->set('errors',array(erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Login as user is not allowed for this user')));
        $Result['content'] = $tpl->fetch();
        $Result['pagelayout'] = 'login';
        return;
    }

    if (empty($Params['user_parameters_unordered']['showlogin'])) {

        // Reset force logout option
        $user->force_logout = 0;
        $user->llogin = time();
        $user->updateThis(['update' => ['force_logout','llogin']]);

        erLhcoreClassUser::instance()->setLoggedUser($user->id);

        // change status instnatly of offline. To avoid any conflicts
        $db = ezcDbInstance::get();

        try {
            $db->beginTransaction();

            $user->hide_online = 1;

            erLhcoreClassUser::getSession()->update($user, ['session_id']);

            erLhcoreClassUserDep::setHideOnlineStatus($user);

            erLhcoreClassChat::updateActiveChats($user->id);

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.operator_status_changed', array('user' => & $user, 'reason' => 'user_action'));

            $db->commit();
        }  catch (Exception $e) {
            $db->rollback();
        }

        erLhcoreClassModule::redirect();
        exit;
    } else {
        $tpl = erLhcoreClassTemplate::getInstance('lhuser/loginas.tpl.php');
        $tpl->set('login_as_link', '/' . $user->id . '/(hash)/' . $hash . '/(ts)/' . $ts);
        $Result['content'] = $tpl->fetch();
        $Result['pagelayout'] = 'login';
    }

} else {
    $tpl = erLhcoreClassTemplate::getInstance( 'lhkernel/validation_error_autologin_user.tpl.php');
    $tpl->set('errors',array(erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Invalid hash or user')));
    $Result['content'] = $tpl->fetch();
    $Result['pagelayout'] = 'login';
}

?>