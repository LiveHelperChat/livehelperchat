<?php

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('abstract.edit_'.strtolower($Params['user_parameters']['identifier']).'_general', array());

$tpl = erLhcoreClassTemplate::getInstance('lhabstract/edit.tpl.php');

$objectClass = 'erLhAbstractModel'.$Params['user_parameters']['identifier'];
$extension = '';
$tpl->set('extension',$extension);

if (!class_exists($objectClass)) {
    if (!empty($Params['user_parameters_unordered']['extension'])) {
        $objectClass = '\LiveHelperChatExtension\\' . $Params['user_parameters_unordered']['extension'] . '\LiveHelperChat\Models\LHCAbstract\\'.$Params['user_parameters']['identifier'];
        if (class_exists($objectClass)) {
            $extension = '/(extension)/' . $Params['user_parameters_unordered']['extension'];
            $tpl->set('extension',$extension);
        }
    } else {
        $objectClass = '\LiveHelperChat\Models\LHCAbstract\\'.$Params['user_parameters']['identifier'];
    }
}

if (method_exists($objectClass, 'fetch')) {
    $ObjectData = call_user_func($objectClass.'::fetch', (int)$Params['user_parameters']['object_id']);
} else {
    $ObjectData = erLhcoreClassAbstract::getSession()->load($objectClass, (int)$Params['user_parameters']['object_id'] );
}

if (isset($_POST['CancelAction']) || !is_object($ObjectData)) {
    erLhcoreClassModule::redirect('abstract/list','/'.$Params['user_parameters']['identifier'] . $extension);
    exit;
}

$object_trans = $ObjectData->getModuleTranslations();

$permissionError = false;

if (isset($object_trans['permission']) && !$currentUser->hasAccessTo($object_trans['permission']['module'],$object_trans['permission']['function'])) {
	$permissionError = 'permission';
}

if (isset($object_trans['permission_edit']) && !$currentUser->hasAccessTo($object_trans['permission_edit']['module'],$object_trans['permission_edit']['function'])) {
	$permissionError = 'permission';
}

if ($permissionError === false && method_exists($ObjectData,'checkPermission') && $ObjectData->checkPermission() === false) {
	$permissionError = 'departments';
}

if ($permissionError !== false) {

	$tplPermission = erLhcoreClassTemplate::getInstance('lhkernel/validation_error.tpl.php');

	$tplPermission->set('errors', array(
		$permissionError === 'departments' ?
			erTranslationClassLhTranslation::getInstance()->getTranslation('kernel/nopermission','Please check that you have all departments assigned which are assigned in the object you are trying to edit.') :
			erTranslationClassLhTranslation::getInstance()->getTranslation('kernel/nopermission','You do not have permission to access this object.')
	));

	$tplPermission->set('hideErrorButton',true);

	$Result['content'] = $tplPermission->fetch() . '<a class="btn btn-secondary btn-sm" href="javascript:window.history.back()">' . erTranslationClassLhTranslation::getInstance()->getTranslation('kernel/nopermission','Go back') . '</a>';

	if (isset($object_trans['path'])) {
		if (isset($object_trans['path']['url'])) {
			$Result['path'][] = $object_trans['path'];
		} else {
			$Result['path'] = $object_trans['path'];
		}
		$Result['path'][] = array('title' => $object_trans['name']);
	} else {
		$Result['path'] = array(array('title' => $object_trans['name']));
	}

	return $Result;
}

if (
    !empty($Params['user_parameters_unordered']['action']) && 
    $currentUser->validateCSFRToken($Params['user_parameters_unordered']['csfr']) &&
    method_exists($ObjectData,'customAction')
    ) {
    $ObjectData->customAction($Params['user_parameters_unordered']['action']);
    erLhcoreClassModule::redirect('abstract/edit','/'.$Params['user_parameters']['identifier'] . '/' .$ObjectData->id);
    exit;
}


if (isset($_POST['SaveClient']) || isset($_POST['UpdateClient']))
{
	if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
		erLhcoreClassModule::redirect();
		exit;
	}

	$previousState = $ObjectData->getState();

    $Errors = erLhcoreClassAbstract::validateInput($ObjectData);
    if (count($Errors) == 0)
    {
        erLhcoreClassAbstract::setAuditTrail($ObjectData, $currentUser->getUserID());

        if ( method_exists($ObjectData,'updateThis') ) {
            $ObjectData->updateThis();
        } else {
            erLhcoreClassAbstract::getSession()->update($ObjectData);
        }

        $cache = CSCacheAPC::getMem();
        $cache->increaseCacheVersion('site_attributes_version');

        $currentState = $ObjectData->getState();

        erLhcoreClassLog::logObjectChange(array(
            'object' => $ObjectData,
            'check_log' => true,
            'msg' => array(
                'prev' => $previousState,
                'curr' => $currentState,
                'user_id' => $currentUser->getUserID()
            )
        ));

        if (isset($_POST['SaveClient'])){
	        erLhcoreClassModule::redirect('abstract/list','/'.$Params['user_parameters']['identifier'] . $extension);
	        exit;
        }

		$tpl->set('updated',true);

    }  else {
        $tpl->set('errors',$Errors);
    }
}


$tpl->set('object',$ObjectData);
$tpl->set('identifier',$Params['user_parameters']['identifier']);

if (method_exists($ObjectData,'customForm')) {
	$tpl->set('custom_form',$ObjectData->customForm());
}

$tpl->set('object_trans',$object_trans);

$Result['content'] = $tpl->fetch();


if (method_exists($ObjectData,'dependCss')) {
	$Result['additional_header_css'] = $ObjectData->dependCss();
}

if (method_exists($ObjectData,'dependJs')) {
	$Result['additional_header_js'] = $ObjectData->dependJs();
}

if (method_exists($ObjectData,'dependFooterJs')) {
	$Result['additional_footer_js'] = $ObjectData->dependFooterJs();
}

$Result['additional_footer_js'] = ($Result['additional_footer_js'] ?? '') . erLhcoreClassRenderHelper::getBindingsScript($Result['content']);

if (isset($object_trans['path'])){
    if (isset($object_trans['path']['url'])) {
        $Result['path'][] = $object_trans['path'];
    } else {
        $Result['path'] = $object_trans['path'];
    }
	$Result['path'][] = array('url' => erLhcoreClassDesign::baseurl('abstract/list').'/'.$Params['user_parameters']['identifier'] . $extension, 'title' => $object_trans['name']);
	$Result['path'][] = array('title' =>erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Edit'));
} else {
	$Result['path'] = array(array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('system/htmlcode','System configuration')),
			array('url' => erLhcoreClassDesign::baseurl('abstract/list').'/'.$Params['user_parameters']['identifier'] . $extension, 'title' => $object_trans['name']),
			array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Edit'))
	);
}

erLhcoreClassChatEventDispatcher::getInstance()->dispatch('abstract.edit_'.strtolower($Params['user_parameters']['identifier']).'_path', array('result' => & $Result));