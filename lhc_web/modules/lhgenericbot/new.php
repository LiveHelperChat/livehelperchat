<?php

$tpl = erLhcoreClassTemplate::getInstance( 'lhgenericbot/new.tpl.php');
$bot = new erLhcoreClassModelGenericBotBot();

if ( isset($_POST['Cancel_bot']) ) {
    erLhcoreClassModule::redirect('genericbot/list');
    exit;
}

if (isset($_POST['Save_bot']) || isset($_POST['Update_bot']))
{
    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('genericbot/list');
        exit;
    }

    $Errors = \LiveHelperChat\Helpers\Bot\Validator::validateBot($bot);

    if (count($Errors) == 0)
    {
        erLhcoreClassGenericBot::setAuditTrail($bot, $currentUser->getUserID());
        $bot->saveThis();

        $userPhotoErrors = \LiveHelperChat\Helpers\Bot\Validator::validateBotPhoto($bot);

        if ($userPhotoErrors !== false && count($userPhotoErrors) == 0) {
            $bot->saveThis();
        }

        if (isset($_POST['Update_bot'])) {
            erLhcoreClassModule::redirect('genericbot/edit','/' . $bot->id);
        } else {
            erLhcoreClassModule::redirect('genericbot/list');
        }

        exit ;

    } else {
        $tpl->set('errors',$Errors);
    }
}

$tpl->set('item',$bot);

$Result['content'] = $tpl->fetch();
$Result['path'] = array(
    array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/new','System configuration')),
    array('url' => erLhcoreClassDesign::baseurl('genericbot/list'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/new','Bot constructor')),
    array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('genericbot/new','New')),
)

?>