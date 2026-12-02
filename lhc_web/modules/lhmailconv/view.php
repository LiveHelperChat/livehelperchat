<?php

$tpl = erLhcoreClassTemplate::getInstance('lhmailconv/view.tpl.php');

$item =  erLhcoreClassModelMailconvConversation::fetch($Params['user_parameters']['id']);

if ($item instanceof \erLhcoreClassModelMailconvConversation && erLhcoreClassChat::hasAccessToRead($item)) {
    $tpl->setArray(array(
        'item' => $item
    ));
} else {
    $tpl->setFile('lhchat/errors/adminchatnopermission.tpl.php');
}

$Result['content'] = $tpl->fetch();

?>