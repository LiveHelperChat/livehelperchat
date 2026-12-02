<?php


$file = erLhcoreClassModelMailconvFile::fetch((int)$Params['user_parameters']['id']);
$conv = null;

// Handle if file is archived
if (!($file instanceof \erLhcoreClassModelMailconvFile)) {
    $mailData = \LiveHelperChat\mailConv\Archive\Archive::fetchMailById($Params['user_parameters']['id_conv']);
    if (isset($mailData['mail'])) {
        $file = \LiveHelperChat\Models\mailConv\Archive\File::fetch((int)$Params['user_parameters']['id']);
        if ($file instanceof \erLhcoreClassModelMailconvFile) {
            $mail = \LiveHelperChat\Models\mailConv\Archive\Message::fetch($file->message_id);
            if ($mail instanceof erLhcoreClassModelMailconvMessage) {
                $conv = $mail->conversation;
            }
        }
    }
} else {
    $mail = erLhcoreClassModelMailconvMessage::fetch($file->message_id);
    if ($mail instanceof erLhcoreClassModelMailconvMessage) {
        $conv = $mail->conversation;
    }
}

if (!($file instanceof \erLhcoreClassModelMailconvFile) || !($conv instanceof erLhcoreClassModelMailconvConversation) || !erLhcoreClassChat::hasAccessToRead($conv)) {
    $tpl = erLhcoreClassTemplate::getInstance('lhkernel/error_modal.tpl.php');
    $tpl->set('msg', erTranslationClassLhTranslation::getInstance()->getTranslation('chat/transferchat', 'No permission to access this chat.'));
    print $tpl->fetch();
    exit;
}

$tpl = erLhcoreClassTemplate::getInstance('lhmailconv/inlinedownloadmodal.tpl.php');
$tpl->set('params', $Params['user_parameters']);
$tpl->set('file_exists', file_exists($file->file_path_server));

echo $tpl->fetch();
exit;

?>