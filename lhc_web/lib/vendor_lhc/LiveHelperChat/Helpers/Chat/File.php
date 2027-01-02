<?php

namespace LiveHelperChat\Helpers\Chat;

class File
{
    public static function hasAccessToFile($file, $params = [])
    {
        if ($file instanceof \erLhcoreClassModelMailconvFile) {
            return self::hasAccessToMailFile($file, $params);
        }

        if (!($file instanceof \erLhcoreClassModelChatFile)) {
            return false;
        }

        $currentUser = isset($params['current_user']) ? $params['current_user'] : \erLhcoreClassUser::instance();
        $userDepartments = array_key_exists('user_departments', $params)
            ? $params['user_departments']
            : \erLhcoreClassUserDep::parseUserDepartmetnsForFilter($currentUser->getUserID(), $currentUser->cache_version);
        $writeAccess = !empty($params['write']);

        if ((int)$file->chat_id > 0) {
            $chat = \erLhcoreClassModelChat::fetch((int)$file->chat_id);
            if (!($chat instanceof \erLhcoreClassModelChat) && class_exists('erLhcoreClassChatArcive')) {
                $archiveData = \erLhcoreClassChatArcive::fetchChatById((int)$file->chat_id);
                if (isset($archiveData['chat']) && is_object($archiveData['chat'])) {
                    $chat = $archiveData['chat'];
                }
            }

            if (is_object($chat)) {
                if (!\erLhcoreClassChat::hasAccessToRead($chat)) {
                    return false;
                }
                if ($writeAccess && !\erLhcoreClassChat::hasAccessToWrite($chat)) {
                    return false;
                }
                return true;
            }

            return $userDepartments === true || (int)$file->user_id === (int)$currentUser->getUserID();
        }

        if ((int)$file->online_user_id > 0) {
            $onlineUser = \erLhcoreClassModelChatOnlineUser::fetch((int)$file->online_user_id);
            if ($onlineUser instanceof \erLhcoreClassModelChatOnlineUser) {
                return OnlineUser::hasAccessToOnlineVisitor($onlineUser, [
                    'user_departments' => $userDepartments,
                    'current_user' => $currentUser,
                    'write' => $writeAccess,
                ]);
            }

            return $userDepartments === true || (int)$file->user_id === (int)$currentUser->getUserID();
        }

        if ($writeAccess) {
            return $userDepartments === true
                || (int)$file->user_id === (int)$currentUser->getUserID()
                || $currentUser->hasAccessTo('lhfile', 'file_list');
        }

        return true;
    }

    /** Mail file belongs to a conversation, so operator has to have access to it */
    private static function hasAccessToMailFile($file, $params = [])
    {
        $currentUser = isset($params['current_user']) ? $params['current_user'] : \erLhcoreClassUser::instance();

        if (!$currentUser->isLogged()) {
            return false;
        }

        $message = $file->is_archive === false
            ? \erLhcoreClassModelMailconvMessage::fetch($file->message_id)
            : \LiveHelperChat\Models\mailConv\Archive\Message::fetch($file->message_id);
        $conv = $message instanceof \erLhcoreClassModelMailconvMessage ? $message->conversation : null;

        return $conv instanceof \erLhcoreClassModelMailconvConversation &&
            \erLhcoreClassChat::hasAccessToRead($conv) &&
            (empty($params['write']) || \erLhcoreClassChat::hasAccessToWrite($conv));
    }

    public static function appendDepartmentFilter(&$filter, $currentUser = null)
    {
        if ($currentUser === null) {
            $currentUser = \erLhcoreClassUser::instance();
        }

        $userDepartments = \erLhcoreClassUserDep::parseUserDepartmetnsForFilter($currentUser->getUserID(), $currentUser->cache_version);

        if ($userDepartments === true) {
            return;
        }

        $depIds = array_values(array_filter(array_map('intval', is_array($userDepartments) ? $userDepartments : array()), function ($id) {
            return $id > 0;
        }));
        $uid = (int)$currentUser->getUserID();

        $clauses = array(
            '(`lh_chat_file`.`chat_id` = 0 AND `lh_chat_file`.`online_user_id` = 0)',
            '`lh_chat_file`.`user_id` = ' . $uid,
        );

        if (!empty($depIds)) {
            $depList = implode(',', $depIds);
            if ($currentUser->hasAccessTo('lhchat', 'allowopenremotechat')) {
                $clauses[] = '`lh_chat_file`.`chat_id` IN (SELECT `id` FROM `lh_chat` WHERE `dep_id` IN (' . $depList . ') OR `user_id` = ' . $uid . ')';
            } else {
                $clauses[] = '`lh_chat_file`.`chat_id` IN (SELECT `id` FROM `lh_chat` WHERE (`dep_id` IN (' . $depList . ') AND (`user_id` = 0 OR `user_id` = ' . $uid . ')) OR `user_id` = ' . $uid . ')';
            }
            $clauses[] = '(`lh_chat_file`.`chat_id` = 0 AND `lh_chat_file`.`online_user_id` IN (SELECT `id` FROM `lh_chat_online_user` WHERE `dep_id` IN (' . $depList . ')))';
        } else {
            $clauses[] = '`lh_chat_file`.`chat_id` IN (SELECT `id` FROM `lh_chat` WHERE `user_id` = ' . $uid . ')';
        }

        $filter['customfilter'][] = '(' . implode(' OR ', $clauses) . ')';
    }
}
