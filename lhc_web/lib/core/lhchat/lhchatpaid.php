<?php

/**
 * Paid chats workflow
 * */
class erLhcoreClassChatPaid {

    /**
     * Executes paid chat workflow
     * */
    public static function paidChatWorkflow($params)
    {
        $paidchatData = erLhcoreClassModelChatConfig::fetch('paidchat_data');
        $data = (array)$paidchatData->data;
        
        $mode = isset($params['mode']) ? $params['mode'] : 'chatwidgetchat';
        
        if (isset($data['paidchat_enabled']) && $data['paidchat_enabled'] == 1)
        {
            $secretHash = $data['paidchat_secret_hash'];

            // `phash` and `pvhash` can arrive from JSON payload, so they must be strings.
            // Never compare with `==`, JSON `true` would loosely match any non empty hash.
            $phash = isset($params['uparams']['phash']) && is_string($params['uparams']['phash']) ? $params['uparams']['phash'] : '';
            $pvhash = isset($params['uparams']['pvhash']) && is_string($params['uparams']['pvhash']) ? $params['uparams']['pvhash'] : '';
            $params['uparams']['phash'] = $phash;

            $hashVerify = sha1($secretHash . sha1($secretHash . $phash));

            if ($phash !== '' && $pvhash !== '' && erLhcoreClassChat::safeHashEquals($hashVerify, $pvhash)) {
                $chatExisting = erLhcoreClassModelChatPaid::findOne(array('filter' => array('hash' => $params['uparams']['phash'])));

                if ($chatExisting instanceof erLhcoreClassModelChatPaid) {
                    if ($chatExisting->chat_id > 0 && $chatExisting->chat instanceof erLhcoreClassModelChat) {
                        if ($chatExisting->chat->status == erLhcoreClassModelChat::STATUS_CLOSED_CHAT) {
                            if (isset($data['paidchat_read_denied']) && $data['paidchat_read_denied'] == 1) {
                                if (isset($params['output']) && $params['output'] == 'json') {
                                    return array('error' => true, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('paidchat/expiredchat','Chat was closed.'));
                                } else {
                                    erLhcoreClassModule::redirect('paidchat/expiredchat','/' .$chatExisting->id . '/(mode)/widget' . $params['append_mode'] . '/(pchat)/' . $chatExisting->id );
                                    exit;
                                }
                            } else {
                                if (isset($params['output']) && $params['output'] == 'json') {
                                    return array('continue' => true, 'id' => $chatExisting->chat->id, 'hash' => $chatExisting->chat->hash);
                                } else {
                                    erLhcoreClassModule::redirect('chat/'.$mode,'/' .$chatExisting->chat->id . '/' . $chatExisting->chat->hash . '/(mode)/widget' . $params['append_mode'] . '/(pchat)/' . $chatExisting->id );
                                }
                            }
                            exit;
                        } else {
                            if (isset($params['output']) && $params['output'] == 'json') {
                                return array('continue' => true, 'id' => $chatExisting->chat->id, 'hash' => $chatExisting->chat->hash);
                            } else {
                                erLhcoreClassModule::redirect('chat/'.$mode,'/' .$chatExisting->chat->id . '/' . $chatExisting->chat->hash . '/(mode)/widget' . $params['append_mode'] . '/(pchat)/' . $chatExisting->id );
                                exit;
                            }
                        }
                    } elseif ($chatExisting->chat_id > 0) {
                        if (isset($params['output']) && $params['output'] == 'json') {
                            return array('error' => true, 'message' => erTranslationClassLhTranslation::getInstance()->getTranslation('paidchat/expiredchat','Chat was closed.'));
                        } else {
                            erLhcoreClassModule::redirect('paidchat/removedpaidchat');
                            exit;
                        }
                    }
                } else {
                    return array('need_store' => true, 'hash' => $params['uparams']['phash']);
                }
            } else {
                if (isset($params['output']) && $params['output'] == 'json') {
                    return array('error' => true, 'message' => 'Invalid hash!');
                } else {
                    erLhcoreClassModule::redirect('paidchat/invalidhash','/' .$chatExisting->chat->id . '/' . $chatExisting->chat->hash );
                    exit;
                }
            }
        }
        
        return array('need_store' => false);
    }

    /**
     * Process paid chat workflow
     * */
    public static function processPaidChatWorkflow($params)
    {
        if ($params['paid_chat_params']['need_store'] == true) {
            $paidChat = new erLhcoreClassModelChatPaid();
            $paidChat->chat_id = $params['chat']->id;
            $paidChat->hash = $params['paid_chat_params']['hash'];
            $paidChat->saveThis();
        }
    }
}

?>