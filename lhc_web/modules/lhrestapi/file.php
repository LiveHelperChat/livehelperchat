<?php

try {
    erLhcoreClassRestAPIHandler::validateRequest();

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhfile', 'upload_new_file')) {
            throw new Exception('You do not have permission. `lhfile`, `upload_new_file` is required.');
        }

        $chatId = (isset($_POST['chat_id']) && is_numeric($_POST['chat_id'])) ? (int)$_POST['chat_id'] : 0;

        // A file can be uploaded only to a chat the caller is able to read
        if ($chatId > 0) {
            $chatToUpload = erLhcoreClassModelChat::fetch($chatId);

            if (!($chatToUpload instanceof erLhcoreClassModelChat) || !erLhcoreClassRestAPIHandler::hasAccessToRead($chatToUpload)) {
                throw new Exception('You do not have permission to upload a file to this chat.');
            }
        }

        $errors = array();
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.before_admin_uploadfile.file_store', array('errors' => & $errors));

        if (empty($errors)) {

            $fileData = erLhcoreClassModelChatConfig::fetch('file_configuration');
            $data = (array)$fileData->data;

            $path = 'var/storage/' . date('Y') . 'y/' . date('m') . '/' . date('d') . '/au/';

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.new.file_path', array('path' => & $path));

            $upload_handler = new erLhcoreClassFileUploadAdmin(array(
                'chat_id' => $chatId, 'remove_meta' => (isset($data['remove_meta']) ? $data['remove_meta'] : false), 
                'user_id' => erLhcoreClassRestAPIHandler::getUserId(), 'persistent' => (isset($_POST['persistent']) && $_POST['persistent'] == 'true'), 
                'file_name_replace' => (isset($_POST['name_replace']) ? $_POST['name_replace'] : ''), 
                'file_name_manual' => (isset($_POST['name_prepend']) ? $_POST['name_prepend'] : ''), 
                'upload_dir' => $path, 
                'download_via_php' => true, 
                'max_file_size' => $data['fs_max'] * 1024, 
                'accept_file_types_lhc' => '/\.(' . $data['ft_op'] . ')$/i'));

            if ($upload_handler->uploadedFile instanceof erLhcoreClassModelChatFile) {
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.file_new_admin.file_store', array('chat_file' => $upload_handler->uploadedFile));
            }

            $state = $upload_handler->uploadedFile->getState();
            $state['security_hash'] = $upload_handler->uploadedFile->security_hash;

            echo json_encode($upload_handler->uploadedFile);

        } else {
            throw new Exception(implode(PHP_EOL, $errors));
        }

    } elseif ($_SERVER['REQUEST_METHOD'] == 'PUT') {

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhfile', 'use_operator')) {
            throw new Exception('You do not have permission. `lhrestapi`, `use_operator` is required.');
        }

        $file = erLhcoreClassModelChatFile::fetch((int)$Params['user_parameters']['id']);

        if (!($file instanceof erLhcoreClassModelChatFile)) {
            throw new Exception('File could not be found!');
        }

        // A file can be edited only from a chat the caller is able to read
        if ($file->chat_id > 0) {
            $fileChat = erLhcoreClassModelChat::fetch($file->chat_id);

            if (!($fileChat instanceof erLhcoreClassModelChat) || !erLhcoreClassRestAPIHandler::hasAccessToRead($fileChat)) {
                throw new Exception('You do not have permission to edit this file.');
            }
        }

        $requestBody = json_decode(file_get_contents('php://input'),true);

        $whiteList = ['upload_name','persistent', 'chat_id', 'user_id', 'online_user_id'];

        foreach ($requestBody as $attr => $attrValue) {
            if (!in_array($attr, $whiteList, true)) {
                continue;
            }

            if ($attr === 'user_id' && (int)$attrValue !== erLhcoreClassRestAPIHandler::getUserId()) {
                throw new Exception('You do not have permission. A file can be assigned only to yourself.');
            }

            if ($attr === 'chat_id') {
                if (!is_numeric($attrValue)) {
                    throw new Exception('chat_id has to be a numeric value!');
                }

                if ((int)$attrValue > 0) {
                    $targetChat = erLhcoreClassModelChat::fetch((int)$attrValue);

                    if (!($targetChat instanceof erLhcoreClassModelChat) || !erLhcoreClassRestAPIHandler::hasAccessToRead($targetChat)) {
                        throw new Exception('You do not have permission to move the file to this chat.');
                    }
                }
            }

            $file->{$attr} = $attrValue;
            $file->updateThis();
        }

        $state = $file->getState();
        $state['security_hash'] = $file->security_hash;
        echo json_encode($file);

    } elseif ($_SERVER['REQUEST_METHOD'] == 'GET') {

        $file = erLhcoreClassModelChatFile::fetch((int)$Params['user_parameters']['id']);

        if (!($file instanceof erLhcoreClassModelChatFile)) {
            throw new Exception('File could not be found!');
        }

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhrestapi', 'file_download')) {
            throw new Exception('You do not have permission. `lhrestapi`, `file_download` is required.');
        }

        // A file can be downloaded only from a chat the caller is able to read
        if ($file->chat_id > 0) {
            $fileChat = erLhcoreClassModelChat::fetch($file->chat_id);

            if (!($fileChat instanceof erLhcoreClassModelChat) || !erLhcoreClassRestAPIHandler::hasAccessToRead($fileChat)) {
                throw new Exception('You do not have permission to download this file.');
            }
        }

        if ((isset($_GET['meta']) && $_GET['meta'] == 'true')) {
            $state = $file->getState();
            $state['security_hash'] = $file->security_hash;
            echo json_encode($file);
        } else {
            header('Content-type: '.$file->type);
            $safeExtension = preg_replace('/[^a-zA-Z0-9]/', '', (string)$file->extension);
            header('Content-Disposition: attachment; filename="'.$file->id.'-'.$file->chat_id.'.'.$safeExtension.'"');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: no-referrer');

            $response = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.download', array('chat_file' => $file));

            // There was no callbacks or file not found etc, we try to download from standard location
            if ($response === false && str_starts_with($file->file_path_server, 'var/')) {
                $expectedMime = \erLhcoreClassChatWebhookIncoming::getExtensionByMime($file->extension, true);
                if ($expectedMime === null || $expectedMime !== $file->type) {
                    if (in_array($file->extension,['jpg','jpeg','png'])) {
                        $denyImage = 'design/defaulttheme/images/general/denied.png';
                        header('Content-type: image/png; charset=binary');
                        echo file_get_contents($denyImage);
                        exit;
                    } else {
                        exit('Mime type does not match!');
                    }
                }
                echo file_get_contents($file->file_path_server);
            } else {
                echo $response['filedata'];
            }
        }

    } elseif ($_SERVER['REQUEST_METHOD'] == 'DELETE') {

        $file = erLhcoreClassModelChatFile::fetch((int)$Params['user_parameters']['id']);

        if (!($file instanceof erLhcoreClassModelChatFile)) {
            throw new Exception('File could not be found!');
        }

        if (!erLhcoreClassRestAPIHandler::hasAccessTo('lhfile', 'file_delete')) {
            throw new Exception('You do not have permission to delete a user. `lhfile`, `file_delete` is required.');
        }

        // A file can be deleted only from a chat the caller is able to read and modify
        if ($file->chat_id > 0) {
            $fileChat = erLhcoreClassModelChat::fetch($file->chat_id);

            if (!($fileChat instanceof erLhcoreClassModelChat) || !erLhcoreClassRestAPIHandler::hasAccessToRead($fileChat) || !erLhcoreClassRestAPIHandler::hasAccessToWrite($fileChat)) {
                throw new Exception('You do not have permission to delete this file.');
            }
        }

        $file->removeThis();

        erLhcoreClassRestAPIHandler::outputResponse(array('result' => true));
    }

} catch (Exception $e) {
    http_response_code(400);
    echo erLhcoreClassRestAPIHandler::outputResponse(array(
        'error' => true,
        'result' => $e->getMessage()
    ));
}

exit;

?>