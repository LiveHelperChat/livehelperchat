<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhgenericbot/listtranslations.tpl.php');

if (isset($_GET['doSearch'])) {
    $filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'genericbot','module_file' => 'list_translations', 'format_filter' => true, 'use_override' => true, 'uparams' => $Params['user_parameters_unordered']));
    $filterParams['is_search'] = true;
} else {
    $filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'genericbot','module_file' => 'list_translations', 'format_filter' => true, 'uparams' => $Params['user_parameters_unordered']));
    $filterParams['is_search'] = false;
}

erLhcoreClassChatStatistic::formatUserFilter($filterParams);

$append = erLhcoreClassSearchHandler::getURLAppendFromInput($filterParams['input_form']);

if (isset($_GET['quick_action'])) {

    $currentUser = erLhcoreClassUser::instance();

    $tpl = erLhcoreClassTemplate::getInstance('lhgenericbot/parts/quick_actions.tpl.php');
    $tpl->set('action_url', erLhcoreClassDesign::baseurl('genericbot/listtranslations') . $append);
    $tpl->set('update_records', erLhcoreClassModelGenericBotTrGroup::getCount($filterParams['filter']));

    if (ezcInputForm::hasPostData()) {

        $errors = array();

        if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/list','Invalid CSRF token');
        }

        if (empty($errors)) {
            $autoTranslateAction = isset($_POST['auto_translate']) && in_array($_POST['auto_translate'], array('check', 'uncheck'), true) ? $_POST['auto_translate'] : '';
            $detectLanguageAction = isset($_POST['detect_language']) && in_array($_POST['detect_language'], array('check', 'uncheck'), true) ? $_POST['detect_language'] : '';

            if ($autoTranslateAction !== '' || $detectLanguageAction !== '') {
                $groups = erLhcoreClassModelGenericBotTrGroup::getList(array_merge($filterParams['filter'], array('limit' => false)));

                foreach ($groups as $group) {
                    if ($autoTranslateAction !== '') {
                        $group->use_translation_service = $autoTranslateAction === 'check' ? 1 : 0;
                    }

                    if ($detectLanguageAction !== '') {
                        $configuration = $group->configuration_array;
                        if (!is_array($configuration)) {
                            $configuration = array();
                        }
                        $configuration['detect_chat_language'] = ($detectLanguageAction === 'check');
                        $group->configuration = json_encode($configuration);
                        $group->configuration_array = $configuration;
                    }

                    erLhcoreClassGenericBot::setAuditTrail($group, $currentUser->getUserID());
                    $group->saveThis();
                }
            }

            $tpl->set('updated', true);
        } else {
            $tpl->set('errors', $errors);
        }
    }

    echo $tpl->fetch();
    exit;
}

$pages = new lhPaginator();
$pages->items_total = erLhcoreClassModelGenericBotTrGroup::getCount($filterParams['filter']);
$pages->translationContext = 'chat/pendingchats';
$pages->serverURL = erLhcoreClassDesign::baseurl('genericbot/listtranslations').$append;
$pages->paginate();
$tpl->set('pages',$pages);

if ($pages->items_total > 0) {
    $items = erLhcoreClassModelGenericBotTrGroup::getList(array_merge($filterParams['filter'],array('limit' => $pages->items_per_page,'offset' => $pages->low)));
    $tpl->set('items',$items);
}

$filterParams['input_form']->form_action = erLhcoreClassDesign::baseurl('genericbot/listtranslations');
$tpl->set('input',$filterParams['input_form']);
$tpl->set('inputAppend',$append);

$Result['content'] = $tpl->fetch();

$Result['path'] = array(
    array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/new','System configuration')),
    array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/pendingchats','Bot individualization'))
);

?>
