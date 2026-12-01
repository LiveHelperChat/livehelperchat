<?php

$tpl = erLhcoreClassTemplate::getInstance('lhmailconv/optionsmasking.tpl.php');

$mcOptions = erLhcoreClassModelChatConfig::fetch('mailconv_options_masking');
$data = (array)$mcOptions->data;

if ( isset($_POST['StoreOptions']) ) {

    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('mailconv/optionsmasking');
        exit;
    }

    $definition = array(
        'min_length' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'max_length' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 0)
        ),
        'mask' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'mask_domain' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        )
    );

    $form = new ezcInputForm( INPUT_POST, $definition );

    if ( $form->hasValidData( 'min_length' ) ) {
        $data['min_length'] = $form->min_length;
    } else {
        $data['min_length'] = 3;
    }

    if ( $form->hasValidData( 'max_length' ) ) {
        $data['max_length'] = $form->max_length;
    } else {
        $data['max_length'] = 10;
    }

    if ( $form->hasValidData( 'mask' ) && $form->mask != '' ) {
        $data['mask'] = $form->mask;
    } else {
        $data['mask'] = '***';
    }

    if ( $form->hasValidData( 'mask_domain' ) && $form->mask_domain == true ) {
        $data['mask_domain'] = 1;
    } else {
        $data['mask_domain'] = 0;
    }

    $mcOptions->explain = '';
    $mcOptions->type = 0;
    $mcOptions->hidden = 1;
    $mcOptions->identifier = 'mailconv_options_masking';
    $mcOptions->value = serialize($data);
    $mcOptions->saveThis();

    $tpl->set('updated','done');
}

$tpl->set('masking_options',$data);

$Result['content'] = $tpl->fetch();

$Result['path'] = array(
    array(
        'url' => erLhcoreClassDesign::baseurl('system/configuration') . '#!#mailconv',
        'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('lhelasticsearch/module', 'System configuration')
    ),
    array(
        'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('mailconv/module', 'E-mail masking options')
    )
);

?>
