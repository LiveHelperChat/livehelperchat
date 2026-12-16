<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhuser/passwordrequirements.tpl.php');

$pswData = erLhcoreClassModelChatConfig::fetch('password_data');
$data = (array)$pswData->data;

if ( isset($_POST['StorePasswordSettings']) ) {
    $definition = array(
        'length' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'uppercase_required' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1)
        ),
        'lowercase_required' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1)
        ),
        'number_required' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1)
        ),
        'special_required' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1)
        ),
        'expires_in' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'max_attempts' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'disable_after' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'logout_after' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'generate_manually' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        ),
        'allow_login_from_ip' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'bypass_ip_user_id' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'ip_throttle_attempts' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'ip_throttle_window' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1, 'max_range' => 1440)
        ),
        'ip_throttle_block' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1, 'max_range' => 1440)
        ),
        'ip_throttle_whitelist' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        )
    );

    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('user/passwordrequirements');
        exit;
    }

    $Errors = array();

    $form = new ezcInputForm( INPUT_POST, $definition );
    $Errors = array();

    if ( $form->hasValidData( 'length' ) ) {
        $data['length'] = $form->length;
    } else {
        $data['length'] = 0;
    }

    if ( $form->hasValidData( 'disable_after' ) ) {
        $data['disable_after'] = $form->disable_after;
    } else {
        $data['disable_after'] = 0;
    }

    if ( $form->hasValidData( 'allow_login_from_ip' ) ) {
        $data['allow_login_from_ip'] = $form->allow_login_from_ip;
    } else {
        $data['allow_login_from_ip'] = '';
    }

    if ( $form->hasValidData( 'bypass_ip_user_id' ) ) {
        $data['bypass_ip_user_id'] = $form->bypass_ip_user_id;
    } else {
        $data['bypass_ip_user_id'] = '';
    }

    $data['ip_throttle_attempts'] = $form->hasValidData( 'ip_throttle_attempts' ) ? $form->ip_throttle_attempts : 0;
    $data['ip_throttle_window'] = $form->hasValidData( 'ip_throttle_window' ) ? $form->ip_throttle_window : erLhcoreClassModelUserLogin::THROTTLE_DEFAULT_WINDOW;
    $data['ip_throttle_block'] = $form->hasValidData( 'ip_throttle_block' ) ? $form->ip_throttle_block : erLhcoreClassModelUserLogin::THROTTLE_DEFAULT_BLOCK;
    $data['ip_throttle_whitelist'] = $form->hasValidData( 'ip_throttle_whitelist' ) ? trim($form->ip_throttle_whitelist) : '';

    if ( $form->hasValidData( 'generate_manually' ) && $form->generate_manually == true ) {
        $data['generate_manually'] = 1;
    } else {
        $data['generate_manually'] = 0;
    }
    
    if ( $form->hasValidData( 'logout_after' ) ) {
        $data['logout_after'] = $form->logout_after;
    } else {
        $data['logout_after'] = 0;
    }

    if ( $form->hasValidData( 'expires_in' ) ) {
        $data['expires_in'] = $form->expires_in;
    } else {
        $data['expires_in'] = 0;
    }

    if ( $form->hasValidData( 'uppercase_required' ) ) {
        $data['uppercase_required'] = $form->uppercase_required;
    } else {
        $data['uppercase_required'] = 0;
    }

    if ( $form->hasValidData( 'lowercase_required' ) ) {
        $data['lowercase_required'] = $form->lowercase_required;
    } else {
        $data['lowercase_required'] = 0;
    }

    if ($form->hasValidData( 'max_attempts' ) ) {
        $data['max_attempts'] = $form->max_attempts;
    } else {
        $data['max_attempts'] = 0;
    }

    if ( $form->hasValidData( 'number_required' )) {
        $data['number_required'] = $form->number_required;
    } else {
        $data['number_required'] = 0;
    }

    if ( $form->hasValidData( 'special_required' )) {
        $data['special_required'] = $form->special_required;
    } else {
        $data['special_required'] = 0;
    }

    $pswData->value = serialize($data);
    $pswData->saveThis();

    $CacheManager = erConfigClassLhCacheConfig::getInstance();
    $CacheManager->expireCache();

    $tpl->set('updated','done');
}

$tpl->set('password_data',$data);

$Result['content'] = $tpl->fetch();
$Result['path'] = array(array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('system/htmlcode','System configuration')), array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Password requirements')));

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.autologinconfig_path', array('result' => & $Result));

?>