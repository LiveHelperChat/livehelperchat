<?php

namespace LiveHelperChat\Validators\RestAPI;

class ChatValidator
{
    /**
     * Attributes which are set while chat is created and can not be changed afterwards.
     * The same rules apply as for a chat started by a visitor.
     *
     * @return string|int|null null - attribute can not be set or its value is invalid
     */
    public static function validateChatCreationAttribute($attr, $value)
    {
        if (!is_scalar($value)) {
            return null;
        }

        switch ($attr) {
            case 'time':
                return is_numeric($value) && (int)$value > 0 ? (int)$value : null;

            case 'priority':
                return is_numeric($value) ? (int)$value : null;

            case 'device_type': // 0 - computer, 1 - smartphone, 2 - tablet
                return is_numeric($value) && in_array((int)$value, array(0, 1, 2), true) ? (int)$value : null;

            case 'referrer':
            case 'session_referrer':
                return \erLhcoreClassChatValidator::trackedUrl($value);

            case 'ip':
                return filter_var($value, FILTER_VALIDATE_IP) !== false ? (string)$value : null;

            case 'uagent':
                return \erLhcoreClassChatValidator::sanitizePlainText((string)$value, 250);

            case 'chat_locale':
                return preg_match('/^[a-z]{2,3}([-_][a-z0-9]{2,6})?$/iD', (string)$value) ? (string)$value : null;

            case 'user_tz_identifier':
                return \erLhcoreClassChatValidator::isValidTimezoneId2((string)$value) ? (string)$value : null;
        }

        return null;
    }
}
