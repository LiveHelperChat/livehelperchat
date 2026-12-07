<?php

erLhcoreClassRestAPIHandler::setHeaders();

$file = erLhcoreClassModelChatFile::fetch((int)$Params['user_parameters']['id']);

if (!\LiveHelperChat\Helpers\Chat\File::hasAccessToFile($file, array('current_user' => $currentUser))) {
    http_response_code(403);
    echo json_encode(['error' => true, 'msg' => 'No permission to access this file']);
    exit;
}

echo json_encode([
    'name' => $file->upload_name,
    'id' => $file->id,
    'new' => false,
    'url' => '//' . erLhcoreClassDesign::baseurl('file/downloadfile') . "/{$file->id}/{$file->security_hash}"
],\JSON_INVALID_UTF8_IGNORE);

exit;

?>