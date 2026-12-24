<?php

$autoresponder = erLhAbstractModelAutoResponder::fetch($Params['user_parameters']['id']);

// Same permissions as in abstract/edit
$permissionError = false;

if (!($autoresponder instanceof erLhAbstractModelAutoResponder)) {
    $permissionError = 'permission';
} else {
    $object_trans = $autoresponder->getModuleTranslations();

    foreach (array('permission', 'permission_edit') as $permissionType) {
        if (isset($object_trans[$permissionType]) && !$currentUser->hasAccessTo($object_trans[$permissionType]['module'], $object_trans[$permissionType]['function'])) {
            $permissionError = 'permission';
        }
    }

    if ($permissionError === false && $autoresponder->checkPermission() === false) {
        $permissionError = 'departments';
    }
}

if ($permissionError !== false) {
    $tpl = erLhcoreClassTemplate::getInstance('lhkernel/validation_error.tpl.php');
    $tpl->set('errors', array(
        $permissionError === 'departments' ?
            erTranslationClassLhTranslation::getInstance()->getTranslation('kernel/nopermission','Please check that you have all departments assigned which are assigned in the object you are trying to edit.') :
            erTranslationClassLhTranslation::getInstance()->getTranslation('kernel/nopermission','You do not have permission to access this object.')
    ));
    $tpl->set('hideErrorButton', true);
    $Result['content'] = $tpl->fetch();
    $Result['pagelayout'] = 'popup';
    return $Result;
}

// Departments operator can copy auto responder to
$userDepartments = true;
if (!$currentUser->hasAccessTo('lhautoresponder','exploreautoresponder_all')) {
    $userDepartments = erLhcoreClassUserDep::parseUserDepartmetnsForFilter($currentUser->getUserID(), $currentUser->cache_version);
}

$departments = erLhcoreClassModelDepartament::getList(array_merge(array('limit' => false), $userDepartments !== true ? array('filterin' => array('id' => $userDepartments)) : array()));

$tpl = erLhcoreClassTemplate::getInstance('lhabstract/copyautoresponder.tpl.php');

if (isset($_POST['CopyAction'])) {

    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        die('Invalid CSRF Token');
        exit;
    }

    $definition = array(
        'CopyDepartments' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', null, FILTER_REQUIRE_ARRAY
        )
    );
    
    $form = new ezcInputForm( INPUT_POST, $definition );
    $Errors = array();
    
    if ( !$form->hasValidData( 'CopyDepartments' ) || empty($form->CopyDepartments))
    {
        $Errors[] =  erTranslationClassLhTranslation::getInstance()->getTranslation('chat/copyautoresponder','Please choose atleast one department!');
    } elseif (!empty(array_diff($form->CopyDepartments, array_keys($departments)))) {
        $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/cannedmsg','You cannot modify canned messages for the departments you are not assigned to!');
    } else {
        $copyTo = $form->CopyDepartments;
    }
    
  	if (count($Errors) == 0) {
  	    
  	    foreach ($copyTo as $depId) {
  	        if ($depId != $autoresponder->dep_id) {
  	            $autoresponderNew = clone $autoresponder;
  	            $autoresponderNew->dep_id = $depId;
  	            $autoresponderNew->id = null;
  	            $autoresponderNew->created_at = 0;
  	            $autoresponderNew->updated_at = 0;
  	            $autoresponderNew->muser_id = 0;
  	            $autoresponderNew->saveThis();
  	        }
  	    }
  	    
  		$tpl->set('message_saved',true);
  	} else {
  		$tpl->set('errors',$Errors);
  	}
}

$tpl->set('autoresponder',$autoresponder);
$tpl->set('departments',$departments);

$Result['content'] = $tpl->fetch();
$Result['pagelayout'] = 'popup';

?>