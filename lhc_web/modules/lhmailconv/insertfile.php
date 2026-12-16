<?php

$file = erLhcoreClassModelChatFile::fetch((int)$Params['user_parameters']['id']);

if (!\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($file, array('current_user' => $currentUser))) {
    http_response_code(403);
    echo erLhcoreClassChat::safe_json_encode(['error' => true, 'result' => '']);
    exit;
}

echo erLhcoreClassChat::safe_json_encode(['result' => str_replace(erLhcoreClassBBCode::getHost() , '',erLhcoreClassBBCode::make_clickable('[file=' . $file->id . '_' . $file->security_hash . ($Params['user_parameters_unordered']['mode'] == 'link' ? ' linkdirect' : '_rawimg') . ']'))]);

exit;

?>