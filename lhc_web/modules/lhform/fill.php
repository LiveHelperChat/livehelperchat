<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhform/fill.tpl.php');

try {
	// Form can be opened by alias. Form which has alias can not be opened by ID.
	$form = erLhAbstractModelForm::fetchByArgument($Params['user_parameters']['form_id']);
} catch (Exception $e) {
	erLhcoreClassModule::redirect();
	exit;
}

if (!($form instanceof erLhAbstractModelForm) || $form->active == 0) {
	erLhcoreClassModule::redirect();
	exit;
}

// Private forms can be filled only by logged operators with fill_private permission
if ($form->form_type == erLhAbstractModelForm::FORM_TYPE_INTERNAL) {
    $currentUser = erLhcoreClassUser::instance();

    if ($currentUser->isLogged() === false) {
        erLhcoreClassModule::redirect('user/login');
        exit;
    }

    if ($currentUser->hasAccessTo('lhform', 'fill_private') === false) {
        erLhcoreClassModule::redirect();
        exit;
    }
}

// Agent evaluation can be edited by passing existing collected record id as an unordered parameter
$collectedId = 0;

if (isset($Params['user_parameters_unordered']['collected_id']) && is_numeric($Params['user_parameters_unordered']['collected_id'])) {
    $collectedId = (int)$Params['user_parameters_unordered']['collected_id'];
} elseif (isset($_POST['collected_id']) && is_numeric($_POST['collected_id'])) {
    $collectedId = (int)$_POST['collected_id'];
}

if ($collectedId > 0 && (int)$form->agent_evaluation === 1) {
    $currentUser = erLhcoreClassUser::instance();

    if ($currentUser->isLogged() === true && $currentUser->hasAccessTo('lhform', 'fill_private') === true) {
        $collectedEdit = erLhAbstractModelFormCollected::fetch($collectedId);

        if ($collectedEdit instanceof erLhAbstractModelFormCollected && $collectedEdit->form_id == $form->id) {
            erLhcoreClassFormRenderer::setCollectedInformation($collectedEdit->content_array);
            erLhcoreClassFormRenderer::setCollectedObject($collectedEdit);
            $tpl->set('collected_id', $collectedEdit->id);
        }
    }
}

if (isset($_GET['chat_id']) && is_numeric($_GET['chat_id']) && ((($chat = erLhcoreClassModelChat::fetch($_GET['chat_id'])) instanceof erLhcoreClassModelChat && isset($_GET['hash']) && erLhcoreClassChat::safeHashEquals($chat->hash, $_GET['hash']) && $chat->status !== erLhcoreClassModelChat::STATUS_CLOSED_CHAT) || ($form->form_type == erLhAbstractModelForm::FORM_TYPE_INTERNAL && erLhcoreClassUser::instance()->hasAccessTo('lhform', 'fill_private')))) {
    $replace_array = array(
            '{hash}' => (isset($_GET['hash']) ? preg_replace('/[^a-zA-Z0-9]/', '', (string)$_GET['hash']) : ''),
            '{chat_id}' => (int)$_GET['chat_id'],
    );
    $tpl->set('replace_array',$replace_array);    
    $tpl->setArray(array(
        'hash' => (isset($_GET['hash']) ? $_GET['hash'] : ''),
        'chat_id' => $_GET['chat_id'],
    ));
} if (isset($_POST['chat_id']) && is_numeric($_POST['chat_id']) && ((($chat = erLhcoreClassModelChat::fetch($_POST['chat_id'])) instanceof erLhcoreClassModelChat && isset($_POST['hash']) && erLhcoreClassChat::safeHashEquals($chat->hash, $_POST['hash']) && $chat->status !== erLhcoreClassModelChat::STATUS_CLOSED_CHAT) || ($form->form_type == erLhAbstractModelForm::FORM_TYPE_INTERNAL && erLhcoreClassUser::instance()->hasAccessTo('lhform', 'fill_private')))) {
    $replace_array = array(
            '{hash}' => (isset($_POST['hash']) ? preg_replace('/[^a-zA-Z0-9]/', '', (string)$_POST['hash']) : ''),
            '{chat_id}' => (int)$_POST['chat_id'],
    );
    $tpl->set('replace_array',$replace_array);
    $tpl->setArray(array(
        'hash' => (isset($_POST['hash']) ? $_POST['hash'] : ''),
        'chat_id' => $_POST['chat_id'],
    ));
}

if (isset($form->configuration_array['one_fillment_per_chat']) && $form->configuration_array['one_fillment_per_chat'] == true && isset($chat) && $chat instanceof erLhcoreClassModelChat) {
    $existingCollected = erLhAbstractModelFormCollected::findOne(array(
        'filter' => array('form_id' => $form->id, 'chat_id' => $chat->id),
        'sort' => 'id DESC'
    ));

    if ($existingCollected instanceof erLhAbstractModelFormCollected) {
        erLhcoreClassFormRenderer::setCollectedInformation($existingCollected->content_array);
        erLhcoreClassFormRenderer::setCollectedObject($existingCollected);
    }
}

$tpl->set('content',$form->content_rendered);

if (erLhcoreClassFormRenderer::isCollected()) {
   erLhcoreClassFormRenderer::storeCollectedInformation($form, erLhcoreClassFormRenderer::getCollectedInfo(), erLhcoreClassFormRenderer::getCustomFields());
}   

$tpl->set('form',$form);

if (isset($_GET['name']) && is_array($_GET['name']) && !empty($_GET['name'])) {
    $attributes = array();
    foreach ($_GET['name'] as $index => $value) {
        $attributes[] = array(
            'show' => (((isset($_GET['sh'][$index]) && ($_GET['sh'][$index] == 'on' || $_GET['sh'][$index] == 'off')) ? $_GET['sh'][$index] : 'b')),
            'value' => $_GET['value'][$index],
            'index' => $index,
            'name' => $value,
            'class' => 'form-control form-control-sm',
            'type' => isset($_GET['type'][$index]) ? $_GET['type'][$index] : 'hidden',
            'identifier' => ('additional_' . $index),
            'placeholder' => (isset($_GET['placeholder'][$index]) ? $_GET['placeholder'][$index] : ''),
            'width' => (isset($_GET['size'][$index]) ? $_GET['size'][$index] : 6),
            'encrypted' => (isset($_GET['encattr'][$index]) && $_GET['encattr'][$index] === 't'),
            'required' => (isset($_GET['req'][$index]) && $_GET['req'][$index] === 't'),
            'label' => $value,
        );
    }
    $tpl->set('custom_fields',$attributes);
} elseif (isset($_POST['custom_fields']) && is_string($_POST['custom_fields'])) {
    $tpl->set('custom_fields',json_decode($_POST['custom_fields']));
}

if (isset($_GET['jsvar']) && is_array($_GET['jsvar']) && !empty($_GET['jsvar'])) {
    $tpl->set('jsVars',$_GET['jsvar']);
} elseif (isset($_POST['jsvar'])) {
    $tpl->set('jsVars',$_POST['jsvar']);
}

$Result['content'] = $tpl->fetch();

$Result['pagelayout'] = $form->pagelayout != '' ? $form->pagelayout : 'form';

$Result['path'] = array(array('title' => (string)$form));

// Rendered inside the main back office layout, add a path back to the collected records list
if ($Result['pagelayout'] == 'main' && erLhcoreClassUser::instance()->hasAccessTo('lhform', 'view_fm')) {
    $object_trans = $form->getModuleTranslations();
    $Result['path'] = array(
        array('url' => erLhcoreClassDesign::baseurl('abstract/list') . '/Form', 'title' => $object_trans['name']),
        array('url' => erLhcoreClassDesign::baseurl('form/collected') . '/' . $form->id, 'title' => (string)$form),
        array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('form/collected', 'Fill'))
    );
}

$Result['hide_close_window'] = true;