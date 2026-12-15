<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhuser/autologinconfig.tpl.php');

$autologinData = erLhcoreClassModelChatConfig::fetch('autologin_data');
$data = (array)$autologinData->data;

if ( isset($_POST['StoreAutologinSettings']) ) {
    $definition = array(
        'secret_hash' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'enabled' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        ),
        'clear_secret_hash' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        ),
        'URL' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string',
            null,
            FILTER_REQUIRE_ARRAY
        ),
        'UserID' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int',
            null,
            FILTER_REQUIRE_ARRAY
        ),
        'SecretHash' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string',
            null,
            FILTER_REQUIRE_ARRAY
        ),
        'IP' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string',
            null,
            FILTER_REQUIRE_ARRAY
        ),
        'siteAccess' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string',
            null,
            FILTER_REQUIRE_ARRAY
        )
    );
    
    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('user/autologinconfig');
        exit;
    }
    
    $Errors = array();
    
    $form = new ezcInputForm( INPUT_POST, $definition );
    $Errors = array();
    
    try {    
        $newData = $data;
        $translation = erTranslationClassLhTranslation::getInstance();

        // Secrets are not rendered back to the form.
        // Empty field keeps the stored secret, new value replaces it, clear checkbox removes it.
        if ($form->hasValidData( 'clear_secret_hash' ) && $form->clear_secret_hash == true) {
            $newData['secret_hash'] = '';
        } elseif ($form->hasValidData( 'secret_hash' ) && is_string($form->secret_hash) && $form->secret_hash !== '') {
            if (!erLhcoreClassUserUtils::isAutologinSecretValid($form->secret_hash, true)) {
                throw new Exception($translation->getTranslation('user/autologinconfig','Please enter secret hash. It has to be at least') . ' ' . erLhcoreClassUserUtils::AUTOLOGIN_SECRET_MIN_LENGTH . ' ' . $translation->getTranslation('user/autologinconfig','characters long and can not be a default value.'));
            }
            $newData['secret_hash'] = $form->secret_hash;
        }

        if ( $form->hasValidData( 'enabled' ) && $form->enabled == true ) {
            $newData['enabled'] = 1;
        } else {
            $newData['enabled'] = 0;
        }

        // Kept secret was validated when it was saved, so runtime rules apply to it
        if ($newData['enabled'] == 1 && !erLhcoreClassUserUtils::isAutologinSecretValid($newData['secret_hash'] ?? null)) {
            throw new Exception($translation->getTranslation('user/autologinconfig','Please enter secret hash. It has to be at least') . ' ' . erLhcoreClassUserUtils::AUTOLOGIN_SECRET_MIN_LENGTH . ' ' . $translation->getTranslation('user/autologinconfig','characters long and can not be a default value.'));
        }

        $previousOptions = isset($newData['autologin_options']) && is_array($newData['autologin_options']) ? $newData['autologin_options'] : array();

        $newData['autologin_options'] = array();
        if ( $form->hasValidData( 'UserID' ) && !empty($form->UserID)) {
            foreach ($form->UserID as $key => $userId) {

                // Empty row
                if (empty($userId)) {
                    continue;
                }

                $secretHash = isset($form->SecretHash[$key]) && is_string($form->SecretHash[$key]) ? $form->SecretHash[$key] : '';

                if ($secretHash === '' && isset($previousOptions[$key]) && (int)$previousOptions[$key]['user_id'] === (int)$userId && erLhcoreClassUserUtils::isAutologinSecretValid($previousOptions[$key]['secret_hash'] ?? null)) {
                    // Keep stored secret for the same row and user
                    $secretHash = $previousOptions[$key]['secret_hash'];
                } elseif (!erLhcoreClassUserUtils::isAutologinSecretValid($secretHash, true)) {
                    throw new Exception($translation->getTranslation('user/autologinconfig','User based secret hash has to be at least') . ' ' . erLhcoreClassUserUtils::AUTOLOGIN_SECRET_MIN_LENGTH . ' ' . $translation->getTranslation('user/autologinconfig','characters long and can not be a default value.'));
                }

                $newData['autologin_options'][] = array(
                    'user_id' => (int)$userId,
                    'url' => isset($form->URL[$key]) ? $form->URL[$key] : '',
                    'ip' => isset($form->IP[$key]) ? $form->IP[$key] : '',
                    'secret_hash' => $secretHash,
                    'site_access' => isset($form->siteAccess[$key]) ? $form->siteAccess[$key] : ''
                );
            }
        }

        $autologinData->value = serialize($newData);
        $autologinData->saveThis();

        $data = $newData;
        
        $CacheManager = erConfigClassLhCacheConfig::getInstance();
        $CacheManager->expireCache();
        
        $tpl->set('updated','done');
        
    } catch (Exception $e) {
        $tpl->set('errors',array($e->getMessage()));
    }
}

$tpl->set('autologin_data',$data);

$Result['content'] = $tpl->fetch();
$Result['path'] = array(array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('system/htmlcode','System configuration')),
array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('users/autologin','Auto login settings')));

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.autologinconfig_path', array('result' => & $Result));

?>