<?php

namespace LiveHelperChat\Helpers\User;

class Status
{
    /**
     * Disables all users matching the filter, moves their departments to the disabled tables
     * and forces a logout.
     *
     * @param array $filter
     * @param int $excludeUserId user who should never be disabled, e.g. the one performing the action
     *
     * @return int number of disabled users
     */
    public static function disableUsers($filter, $excludeUserId = 0)
    {
        $db = \ezcDbInstance::get();
        $disabled = 0;

        foreach (\erLhcoreClassModelUser::getUserList(array_merge($filter, array('limit' => false))) as $user) {
            if ($user->id == $excludeUserId) {
                continue;
            }

            $db->beginTransaction();
            try {
                $stmt = $db->prepare('UPDATE `lh_users` SET `disabled` = 1, `force_logout` = 1 WHERE `id` = :id');
                $stmt->bindValue(':id', $user->id, \PDO::PARAM_INT);
                $stmt->execute();

                \erLhcoreClassUserDep::changeDisableStatus($user->id, true);

                $db->commit();
            } catch (\Exception $e) {
                $db->rollback();
                throw $e;
            }

            $disabled++;
        }

        return $disabled;
    }
}
