<?php

$currentUser = erLhcoreClassUser::instance();
$currentUser->getUserID();
$chat = erLhcoreClassChat::getSession()->load('erLhcoreClassModelChat', $Params['user_parameters']['chat_id']);

// Chat can be closed only by owner
if (erLhcoreClassChat::hasAccessToRead($chat)) {
    $tpl = erLhcoreClassTemplate::getInstance('lhfile/attatchfile.tpl.php');

    if (isset($_GET['doSearch'])) {
        $filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'chat', 'module_file' => 'filelist', 'format_filter' => true, 'use_override' => true, 'uparams' => $Params['user_parameters_unordered']));
        $filterParams['is_search'] = true;
    } else {
        $filterParams = erLhcoreClassSearchHandler::getParams(array('module' => 'chat', 'module_file' => 'filelist', 'format_filter' => true, 'uparams' => $Params['user_parameters_unordered']));
        $filterParams['is_search'] = false;
    }

    // I should see files only from users i can see.
    // @todo this is partially wrong because i won't be able to see files uploaded from visitors.
    $userFilterDefault = erLhcoreClassGroupUser::getConditionalUserFilter();

    if (!empty($userFilterDefault)) {
        $filterParams['filter']['filterin']['user_id'] = $userFilterDefault['filterin']['id'];
    }

    \LiveHelperChat\Helpers\Chat\File::appendDepartmentFilter($filterParams['filter'], $currentUser);

    $append = erLhcoreClassSearchHandler::getURLAppendFromInput($filterParams['input_form']);

    $pages = new lhPaginator();
    $pages->serverURL = erLhcoreClassDesign::baseurl('file/attatchfile') . '/' . $chat->id . $append;
    $pages->items_total = erLhcoreClassChat::getCount($filterParams['filter'], 'lh_chat_file');
    $pages->setItemsPerPage(20);
    $pages->paginate();

    $items = array();

    if ($pages->items_total > 0) {
        $items = erLhcoreClassChat::getList(array_merge(array('offset' => $pages->low, 'limit' => $pages->items_per_page, 'sort' => 'id DESC'), $filterParams['filter']), 'erLhcoreClassModelChatFile', 'lh_chat_file');
    }

    $tpl->set('items', $items);
    $tpl->set('pages', $pages);

    $filterParams['input_form']->form_action = erLhcoreClassDesign::baseurl('file/attatchfile') . '/' . $chat->id;
    $tpl->set('input', $filterParams['input_form']);

    $tpl->set('chat', $chat);
    $Result['content'] = $tpl->fetch();
    $Result['pagelayout'] = 'popup';

} else {
    exit;
}

?>