<?php

$tpl = erLhcoreClassTemplate::getInstance('lhdepartment/edit.tpl.php');

$Departament = erLhcoreClassDepartament::getSession()->load( 'erLhcoreClassModelDepartament', (int)$Params['user_parameters']['departament_id'] );

$DepartamentCustomWorkHours = erLhcoreClassModelDepartamentCustomWorkHours::getList(array('filter' => array('dep_id' => $Departament->id),'sort' => 'date_from ASC'));

$userDepartments = true;

/**
 * Append user departments filter
* */
if ($currentUser->hasAccessTo('lhdepartment','manageall') !== true)
{
    $userDepartments = erLhcoreClassUserDep::parseUserDepartmetnsForFilter($currentUser->getUserID(), $currentUser->cache_version);
    if ($userDepartments !== true) {
    	if (!in_array($Departament->id, $userDepartments)) {
    		erLhcoreClassModule::redirect('department/departments');
    		exit;
    	}
    }
}

if ($Params['user_parameters_unordered']['action'] == 'operators') {
    $tpl = erLhcoreClassTemplate::getInstance( 'lhdepartment/operators.tpl.php');
    $tpl->set('department', $Departament);
    $tpl->set('group_op', isset($_GET['group']) && $_GET['group'] === 'true' ? true : (isset($_GET['group']) ? false : null));
    $tpl->set('only_online', isset($_GET['only_online']) && $_GET['only_online'] === 'true' ? true : (isset($_GET['only_online']) ? false : null));
    $tpl->set('only_logged', isset($_GET['only_logged']) && $_GET['only_logged'] === 'true' ? true : (isset($_GET['only_logged']) ? false : null));
    $tpl->set('only_offline', isset($_GET['only_offline']) && $_GET['only_offline'] === 'true' ? true : (isset($_GET['only_offline']) ? false : null));
    echo $tpl->fetch();
    exit;
}

if ($Params['user_parameters_unordered']['action'] == 'onlinehours') {
    $tpl = erLhcoreClassTemplate::getInstance( 'lhdepartment/onlinehours.tpl.php');

    $config = erLhcoreClassModelChatConfig::fetch('ignore_user_status');

    if (ezcInputForm::hasPostData()) {

        if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
            erLhcoreClassModule::redirect();
            exit;
        }

        if ($currentUser->hasAccessTo('lhchat','administrateconfig')) {
            $newValue =  isset($_POST[$config->identifier.'ValueParam']) ? (int)$_POST[$config->identifier.'ValueParam'] : 0;

            if ($newValue != $config->value){
                $config->value = $newValue;
                $config->saveThis();

                // Cleanup cache to recompile templates etc.
                $CacheManager = erConfigClassLhCacheConfig::getInstance();
                $CacheManager->expireCache();
            }
        }

        $Departament->ignore_op_status = isset($_POST['ignore_user_status_dep']) && $_POST['ignore_user_status_dep'] == 1 ? 1 : 0;
        erLhcoreClassAbstract::setAuditTrail($Departament, $currentUser->getUserID());
        $Departament->updateThis(['update' => ['ignore_op_status', 'created_at', 'updated_at', 'muser_id']]);

        $tpl->set('updated', true);
    }

    $tpl->set('department', $Departament);
    $tpl->set('attribute', 'ignore_user_status');
    $tpl->set('boolValue', true);
    echo $tpl->fetch();
    exit;
}

if ( isset($_POST['Cancel_departament']) ) {
    erLhcoreClassModule::redirect('department/departments');
    exit;
}

if ( isset($_POST['Delete_departament']) ) {

	if ($Departament->id == 1 || !isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token']) || !$currentUser->hasAccessTo('lhdepartment','delete') || !$Departament->can_delete) {
		erLhcoreClassModule::redirect('department/departments');
		exit;
	}

	$Departament->removeThis();
    erLhcoreClassModule::redirect('department/departments');
    exit;
}


if (isset($_POST['Update_departament']) || isset($_POST['Save_departament'])  )
{
	if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
		erLhcoreClassModule::redirect('department/departments');
		exit;
	}

    $previousState = $Departament->getState();

	$Errors = \LiveHelperChat\Validators\DepartmentValidator::validateDepartment($Departament);
	
    if (count($Errors) == 0)
    {    	
        erLhcoreClassAbstract::setAuditTrail($Departament, $currentUser->getUserID());
        erLhcoreClassDepartament::getSession()->update($Departament);

        $DepartamentCustomWorkHours = \LiveHelperChat\Validators\DepartmentValidator::validateDepartmentCustomWorkHours($Departament, $DepartamentCustomWorkHours);
        
        \LiveHelperChat\Validators\DepartmentValidator::validateDepartmentProducts($Departament);
        
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('department.modified',array('department' => $Departament));

        $currentState = $Departament->getState();

        erLhcoreClassLog::logObjectChange(array(
            'object' => $Departament,
            'check_log' => true,
            'msg' => array(
                'prev' => $previousState,
                'curr' => $currentState,
                'user_id' => $currentUser->getUserID()
            )
        ));

        if (isset($_POST['Save_departament'])) {
            erLhcoreClassModule::redirect('department/departments');
            exit;
        } else {
            $tpl->set('updated',true);
        }

    }  else {
        $tpl->set('errors',$Errors);
    }
}

$tpl->set('departament',$Departament);
$tpl->set('currentUser',$currentUser);
$tpl->set('limitDepartments',$userDepartments !== true ? array('filterin' => array('id' => $userDepartments)) : array());
$tpl->set('departamentCustomWorkHours', json_encode(\LiveHelperChat\Validators\DepartmentValidator::getDepartamentCustomWorkHoursData($DepartamentCustomWorkHours), JSON_HEX_APOS));

$Result['content'] = $tpl->fetch();
$Result['additional_footer_js'] = '<script src="'.erLhcoreClassDesign::designJS('js/lhc.customdepartmentperiodgenerator.js').'"></script>';

$Result['path'] = array(
array('url' => erLhcoreClassDesign::baseurl('system/configuration'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','System configuration')),
array('url' => erLhcoreClassDesign::baseurl('department/index'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/departments','Departments')),
array('url' => erLhcoreClassDesign::baseurl('department/departments'),'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/departments','Departments list')),
array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('department/edit','Edit a department').' - '.$Departament->name));

?>