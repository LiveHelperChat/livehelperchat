<?php

namespace LiveHelperChat\Helpers\Chat;

class OnlineUser
{
    public static function hasAccessToOnlineVisitor($visitor, $params = [])
    {
        if (!($visitor instanceof \erLhcoreClassModelChatOnlineUser)) {
            return false;
        }

        $currentUser = isset($params['current_user']) ? $params['current_user'] : \erLhcoreClassUser::instance();
        $userDepartments = array_key_exists('user_departments', $params)
            ? $params['user_departments']
            : \erLhcoreClassUserDep::parseUserDepartmetnsForFilter($currentUser->getUserID(), $currentUser->cache_version);

        $writeAccess = !empty($params['write']);
        $startChat = !empty($params['start_chat']);

        $userReadDepartments = array_key_exists('user_read_departments', $params)
            ? $params['user_read_departments']
            : ($writeAccess ? \erLhcoreClassUserDep::getUserReadDepartments($currentUser->getUserID(), $currentUser->cache_version) : array());

        $userReadDepartmentIds = array_map('intval', is_array($userReadDepartments) ? $userReadDepartments : array());
        $visitorDepId = (int)$visitor->dep_id;

        if ($userDepartments !== true) {
            $allowedDepartmentIds = array_map('intval', is_array($userDepartments) ? $userDepartments : array());

            if ($visitorDepId > 0) {
                if (!in_array($visitorDepId, $allowedDepartmentIds, true)) {
                    return false;
                }
                if ($writeAccess && in_array($visitorDepId, $userReadDepartmentIds, true)) {
                    return false;
                }
            } else {
                if (!$currentUser->hasAccessTo('lhchat', 'sees_all_online_visitors')) {
                    return false;
                }
                if ($writeAccess) {
                    $writableDepartments = array_diff(
                        array_filter($allowedDepartmentIds, function ($depId) {
                            return $depId > 0;
                        }),
                        $userReadDepartmentIds
                    );
                    if (empty($writableDepartments)) {
                        return false;
                    }
                }
            }
        } elseif ($writeAccess && $visitorDepId > 0 && in_array($visitorDepId, $userReadDepartmentIds, true)) {
            return false;
        }

        $chatPast = array_key_exists('chat', $params)
            ? $params['chat']
            : ((int)$visitor->chat_id > 0 ? \erLhcoreClassModelChat::fetch((int)$visitor->chat_id) : false);

        if ($chatPast instanceof \erLhcoreClassModelChat) {
            $isActiveOrPending = in_array($chatPast->status, array(
                \erLhcoreClassModelChat::STATUS_ACTIVE_CHAT,
                \erLhcoreClassModelChat::STATUS_PENDING_CHAT
            )) && !in_array($chatPast->status_sub, array(
                \erLhcoreClassModelChat::STATUS_SUB_SURVEY_COMPLETED,
                \erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW,
                \erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT,
                \erLhcoreClassModelChat::STATUS_SUB_CONTACT_FORM
            ));

            $isOpenBotChat = $chatPast->status == \erLhcoreClassModelChat::STATUS_BOT_CHAT && !in_array($chatPast->status_sub, array(
                \erLhcoreClassModelChat::STATUS_SUB_SURVEY_COMPLETED,
                \erLhcoreClassModelChat::STATUS_SUB_SURVEY_SHOW,
                \erLhcoreClassModelChat::STATUS_SUB_USER_CLOSED_CHAT,
                \erLhcoreClassModelChat::STATUS_SUB_CONTACT_FORM
            ));

            if ($isActiveOrPending || $isOpenBotChat) {
                if ($userDepartments !== true && (int)$chatPast->dep_id > 0 && !in_array((int)$chatPast->dep_id, array_map('intval', is_array($userDepartments) ? $userDepartments : array()), true)) {
                    return false;
                }

                if ($isActiveOrPending && $startChat) {
                    if (!\erLhcoreClassChat::hasAccessToRead($chatPast) || !\erLhcoreClassChat::hasAccessToWrite($chatPast)) {
                        return false;
                    }

                    if ((int)$chatPast->user_id > 0 && (int)$chatPast->user_id != (int)$currentUser->getUserID() && !$currentUser->hasAccessTo('lhchat', 'writeremotechat')) {
                        return false;
                    }
                } elseif ($writeAccess && (int)$chatPast->dep_id > 0 && in_array((int)$chatPast->dep_id, $userReadDepartmentIds, true)) {
                    return false;
                }
            }
        }

        return true;
    }
}