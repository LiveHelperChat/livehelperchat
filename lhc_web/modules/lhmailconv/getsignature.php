<?php

header('Content-Type: application/json');

$response = [
    'error' => true,
    'msg' => '',
    'signature' => ''
];

try {
    
    if (!isset($_POST['mailbox_email']) || empty($_POST['mailbox_email'])) {
        $response['msg'] = erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvrt', 'Mailbox email is required');
        echo json_encode($response);
        exit;
    }
    
    $mailboxEmail = trim($_POST['mailbox_email']);
    
    // Fetch the mailbox by email
    $mailbox = erLhcoreClassModelMailconvMailbox::findOne([
        'filter' => [
            'mail' => $mailboxEmail,
            'active' => 1
        ]
    ]);
    
    if (!$mailbox) {
        $response['msg'] = erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvrt', 'Mailbox not found or inactive');
        echo json_encode($response);
        exit;
    }
    
    // Get the signature
    $signature = $mailbox->signature;
    
    if (empty($signature)) {
        $response['msg'] = erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvrt', 'No signature found for this mailbox');
        echo json_encode($response);
        exit;
    }
        
    $conv = new erLhcoreClassModelMailconvConversation();

    // Chat department has priority over mailbox department
    $depId = isset($_POST['dep_id']) && is_numeric($_POST['dep_id']) ? (int)$_POST['dep_id'] : 0;
    $conv->dep_id = $depId > 0 ? $depId : (int)$mailbox->dep_id;

    // Use department alias nick if it is filled
    $operatorAlias = ['{operator}' => $currentUser->getUserData()->name_support];
    if ($conv->dep_id > 0) {
        \LiveHelperChat\Models\Departments\UserDepAlias::getAlias(array('scope' => 'canned_replace', 'replace_array' => & $operatorAlias, 'chat' => $conv, 'user' => $currentUser->getUserData()));
    }

    $signature = str_replace([
            '{operator}',
            '{department}',
            '{operator_chat_name}'
        ],[
        $currentUser->getUserData()->name_official,
        '',
        $operatorAlias['{operator}']
        ],$signature);

    $signature = erLhcoreClassGenericBotWorkflow::translateMessage($signature, array('chat' => $conv));

    // Success
    $response['error'] = false;
    $response['signature'] = $signature;
    $response['msg'] = erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvrt', 'Signature fetched successfully');
    
} catch (Exception $e) {
    $response['msg'] = erTranslationClassLhTranslation::getInstance()->getTranslation('module/mailconvrt', 'An error occurred') . ': ' . $e->getMessage();
}

echo json_encode($response);
exit;

?>
