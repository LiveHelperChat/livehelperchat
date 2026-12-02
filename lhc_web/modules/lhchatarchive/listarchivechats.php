<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhchatarchive/listarchivechats.tpl.php');

$archiveId = (int)$Params['user_parameters']['id'];

$archive = erLhcoreClassModelChatArchiveRange::fetch($archiveId);

if (!is_object($archive)) {
    erLhcoreClassModule::redirect('chatarchive/list');
    exit;
}

if (isset($_GET['doSearch'])) {
	$filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'chat','module_file' => 'chat_search','format_filter' => true, 'use_override' => true, 'uparams' => $Params['user_parameters_unordered']));
	$filterParams['is_search'] = true;
} else {
	$filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'chat','module_file' => 'chat_search','format_filter' => true, 'uparams' => $Params['user_parameters_unordered']));
	$filterParams['is_search'] = false;
}

$append = erLhcoreClassSearchHandler::getURLAppendFromInput($filterParams['input_form']);

// Set correct archive tables
$archive->setTables();

// Build identifiers from the table names derived from the loaded archive record, never the URL segment
$archiveTable = erLhcoreClassModelChatArchiveRange::$archiveTable;
$archiveChatSubjectTable = erLhcoreClassModelChatArchiveRange::$archiveChatSubjectTable;

// Chat id has to be replaced to table one
if (isset($filterParams['filter']['filter']['`lh_chat`.`id`'])) {
    $filterParams['filter']['filter']['`' . $archiveTable . '`.`id`'] = $filterParams['filter']['filter']['`lh_chat`.`id`'];
    unset($filterParams['filter']['filter']['`lh_chat`.`id`']);
}

$filterParams['filter']['sort'] = '`' . $archiveTable . '`.`id` DESC';

if (is_array($filterParams['input_form']->subject_id) && !empty($filterParams['input_form']->subject_id)) {
    erLhcoreClassChat::validateFilterIn($filterParams['input_form']->subject_id);
    $filterParams['filter']['innerjoin'][$archiveChatSubjectTable] = array('`' . $archiveChatSubjectTable . '`.`chat_id`','`' . $archiveTable . '`.`id`');
    $filterParams['filter']['filterin']['`' . $archiveChatSubjectTable . '`.`subject_id`'] = $filterParams['input_form']->subject_id;
}

/**
 * Departments filter
 * */
$limitation = erLhcoreClassChat::getDepartmentLimitation('`' . $archiveTable . '`', ['check_list_permissions' => true]);

$pages = new lhPaginator();
$pages->serverURL = erLhcoreClassDesign::baseurl('chatarchive/listarchivechats').'/'.$archive->id.$append;

if ($limitation !== false) {
    if ($limitation !== true) {
        $filterParams['filter']['customfilter'][] = $limitation;
    }
    $pages->items_total = erLhcoreClassModelChatArchive::getCount($filterParams['filter']);
} else {
    $pages->items_total = 0;
}

$pages->setItemsPerPage(20);
$pages->paginate();

$items = array();
if ($pages->items_total > 0) {
	try {
    	$items = erLhcoreClassModelChatArchive::getList(array_merge(array('offset' => $pages->low, 'limit' => $pages->items_per_page,'sort' => 'id ASC'),$filterParams['filter']));
	} catch (Exception $e) {
		print_r($e->getMessage());
	}
}

$filterParams['input_form']->form_action = erLhcoreClassDesign::baseurl('chatarchive/listarchivechats').'/'.$archive->id;
$tpl->set('input',$filterParams['input_form']);
$tpl->set('items',$items);
$tpl->set('archive',$archive);
$tpl->set('pages',$pages);

$Result['content'] = $tpl->fetch();


$Result['path'] = array(
		array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/departments','System configuration')),
		array('url' => erLhcoreClassDesign::baseurl('chatarchive/archive'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/archive','Chat archive')),
		array('url' => erLhcoreClassDesign::baseurl('chatarchive/list'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/list','Archives list')));
$Result['path'][] = array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chatarchive/list','Archived chats'));




?>