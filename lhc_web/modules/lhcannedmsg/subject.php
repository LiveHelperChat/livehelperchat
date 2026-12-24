<?php

$tpl = erLhcoreClassTemplate::getInstance('lhcannedmsg/subject.tpl.php');
$canned = erLhcoreClassModelCannedMsg::fetch($Params['user_parameters']['canned_id']);

if ($canned instanceof erLhcoreClassModelCannedMsg)
{
    // Everyone who can open message can see its subjects, but only operators who can edit message can change them
    if ($canned->checkPermission() === false || ((ezcInputForm::hasPostData() || !isset($_GET['getsubjects'])) && !$currentUser->hasAccessTo('lhchat','administratecannedmsg'))) {
        $error = erTranslationClassLhTranslation::getInstance()->getTranslation('kernel/nopermission','You do not have permission to access this object.');

        if (ezcInputForm::hasPostData()) {
            header('Content-type: application/json');
            echo json_encode(array('error' => true, 'message' => $error));
            exit;
        }

        $tpl = erLhcoreClassTemplate::getInstance('lhkernel/validation_error.tpl.php');
        $tpl->set('errors', array($error));
        $tpl->set('hideErrorButton', true);
        echo isset($_GET['getsubjects']) ? $tpl->fetch() : '<div class="modal-dialog"><div class="modal-content"><div class="modal-body">' . $tpl->fetch() . '</div></div></div>';
        exit;
    }

    if (ezcInputForm::hasPostData()) {

        if (!isset($_SERVER['HTTP_X_CSRFTOKEN']) || !$currentUser->validateCSFRToken($_SERVER['HTTP_X_CSRFTOKEN'])) {
            header('Content-type: application/json');
            echo json_encode(array('error' => true, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/subject','Invalid CSRF token')));
            exit;
        }

        $db = ezcDbInstance::get();
        $db->beginTransaction();
        $response = array();
        if (is_numeric($Params['user_parameters_unordered']['subject'])) {
            if ($Params['user_parameters_unordered']['status'] == 'true') {
                $subjectChat = erLhcoreClassModelCannedMsgSubject::findOne(array('filter' => array('canned_id' => $canned->id, 'subject_id' => $Params['user_parameters_unordered']['subject'])));

                if (!($subjectChat instanceof erLhcoreClassModelCannedMsgSubject)) {
                    $subjectChat = new erLhcoreClassModelCannedMsgSubject();
                }

                $subjectChat->canned_id = $canned->id;
                $subjectChat->subject_id = $Params['user_parameters_unordered']['subject'];
                $subjectChat->saveThis();

                $response = array('error' => false, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/subject','Subject selected!'));

            } else {
                $subjectChat = erLhcoreClassModelCannedMsgSubject::findOne(array('filter' => array('canned_id' => $canned->id, 'subject_id' => $Params['user_parameters_unordered']['subject'])));

                if ($subjectChat instanceof erLhcoreClassModelCannedMsgSubject) {
                    $subjectChat->removeThis();
                }

                $response = array('error' => false, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/subject','Subject unselected!'));
            }
        } else {
            $response = array('error' => false, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/subject','Please choose a subject'));
        }

        $db->commit();
        header('Content-type: application/json');
        echo json_encode($response);
        exit;
    }

    if (isset($_GET['getsubjects'])) {
        $tpl = erLhcoreClassTemplate::getInstance('lhcannedmsg/getsubjects.tpl.php');
        $tpl->set('canned', erLhcoreClassModelCannedMsg::fetch($Params['user_parameters']['canned_id']));
        echo $tpl->fetch();
        exit;
    }

    $tpl->set('canned', $canned);
    echo $tpl->fetch();
    exit;
} else {
    $tpl->setFile( 'lhchat/errors/adminchatnopermission.tpl.php');
    $tpl->set('show_close_button',true);
    $tpl->set('auto_close_dialog',true);
    $tpl->set('chat_id',(int)$Params['user_parameters']['chat_id']);
    echo $tpl->fetch();
    exit;
}

exit;

?>