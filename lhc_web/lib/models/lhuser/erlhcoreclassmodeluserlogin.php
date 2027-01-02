<?php
#[\AllowDynamicProperties]
class erLhcoreClassModelUserLogin {

    use erLhcoreClassDBTrait;

    public static $dbTable = 'lh_users_login';

    public static $dbTableId = 'id';

    public static $dbSessionHandler = 'erLhcoreClassUser::getSession';

    public static $dbSortOrder = 'DESC';

    public function getState()
    {
        return array(
            'id' => $this->id,
            'user_id' => $this->user_id,
            'type' => $this->type,
            'ctime' => $this->ctime,
            'status' => $this->status,
            'msg' => $this->msg,
            'ip' => $this->ip
        );
    }

    public function __get($var)
    {
        switch ($var) {
            case 'ctime_front':
                $this->ctime_front = date('Ymd') == date('Ymd', $this->ctime) ? date(erLhcoreClassModule::$dateHourFormat, $this->ctime) : date(erLhcoreClassModule::$dateDateHourFormat, $this->ctime);
                return $this->ctime_front;
        }
    }

    public static function logUserAction($params){
        $userLogin = new erLhcoreClassModelUserLogin();
        $userLogin->ctime = time();
        $userLogin->user_id = $params['user_id'];
        $userLogin->type = $params['type'];
        $userLogin->msg = $params['msg'];
        $userLogin->ip = isset($params['ip']) ? $params['ip'] : erLhcoreClassIPDetect::getIP();
        $userLogin->saveThis();
    }

    public static function disableIfRequired($user) {
        $logList= self::getList(array('id' => 'desc', 'limit' => 15,'filterin' => array('type' => array(self::TYPE_LOGGED,self::TYPE_LOGIN_ATTEMPT)), 'filter' => array('user_id' => $user->id)));
        $attempts = 0;
        foreach ($logList as $log) {
            if ($log->type == self::TYPE_LOGIN_ATTEMPT) {
                $attempts++;
            } elseif ($log->type == self::TYPE_LOGGED) {
                break;
            }
        }

        if ($attempts > 0) {
            $passwordData = (array)erLhcoreClassModelChatConfig::fetch('password_data')->data;
            if (isset($passwordData['max_attempts']) && is_numeric($passwordData['max_attempts']) && $passwordData['max_attempts'] > 0 && $attempts >= $passwordData['max_attempts']) {
                self::logUserAction(array(
                    'user_id' => $user->id,
                    'type' => self::TYPE_BAN_TO_MANY_FAIL,
                    'msg' => erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Account disabled because of to many failed logins!'),
                ));
                $user->disabled = 1;
                $user->saveThis();
                erLhcoreClassUserDep::changeDisableStatus($user->id, true);
            }
        }
    }

    /**
     * Logs a failed password login. Unknown usernames are logged with user_id 0,
     * so IP throttling also covers username enumeration and password spraying.
     * The attempted username is not stored, because people sometimes type a password into it.
     *
     * Starts an IP block when the failure reaches the configured threshold.
     */
    public static function logFailedLogin($user, $msg)
    {
        $userId = ($user instanceof erLhcoreClassModelUser) ? (int)$user->id : 0;

        self::logUserAction(array(
            'type' => self::TYPE_LOGIN_ATTEMPT,
            'user_id' => $userId,
            'msg' => $userId > 0 ? $msg : $msg . ' ' . erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Unknown user.')
        ));

        if ($userId > 0) {
            self::disableIfRequired($user);
        }

        self::throttleIfRequired();
    }

    /**
     * IP throttling settings from Password requirements.
     * attempts - failed logins from one IP that start a block. 0 disables throttling.
     * window - minutes in which these failures are counted.
     * block - minutes the IP is blocked.
     * whitelist - IP ranges that are never throttled.
     */
    public static function getThrottleSettings()
    {
        $passwordData = (array)erLhcoreClassModelChatConfig::fetch('password_data')->data;

        $attempts = isset($passwordData['ip_throttle_attempts']) ? (int)$passwordData['ip_throttle_attempts'] : 0;
        $window = isset($passwordData['ip_throttle_window']) ? (int)$passwordData['ip_throttle_window'] : 0;
        $block = isset($passwordData['ip_throttle_block']) ? (int)$passwordData['ip_throttle_block'] : 0;

        return array(
            'attempts' => max(0, $attempts),
            'window' => $window > 0 ? $window : self::THROTTLE_DEFAULT_WINDOW,
            'block' => $block > 0 ? $block : self::THROTTLE_DEFAULT_BLOCK,
            'whitelist' => isset($passwordData['ip_throttle_whitelist']) ? trim((string)$passwordData['ip_throttle_whitelist']) : '',
        );
    }

    private static function isThrottleApplicable($ip, $settings)
    {
        if ($settings['attempts'] <= 0 || $ip === '') {
            return false;
        }

        if ($settings['whitelist'] != '' && erLhcoreClassIPDetect::isIgnored($ip, explode(',', $settings['whitelist']))) {
            return false;
        }

        return true;
    }

    /**
     * Returns how many seconds the IP stays blocked, or 0 if it can try to log in.
     * Call it before the password is checked, so a blocked IP learns nothing about the password.
     */
    public static function getThrottleSecondsLeft($ip = null)
    {
        $ip = $ip === null ? erLhcoreClassIPDetect::getIP() : (string)$ip;
        $settings = self::getThrottleSettings();

        if (!self::isThrottleApplicable($ip, $settings)) {
            return 0;
        }

        $block = self::findOne(array(
            'filter' => array('ip' => $ip, 'type' => self::TYPE_IP_THROTTLED),
            'filtergt' => array('ctime' => time() - ($settings['block'] * 60)),
            'sort' => 'ctime DESC'
        ));

        if ($block instanceof erLhcoreClassModelUserLogin) {
            return max(1, (int)$block->ctime + ($settings['block'] * 60) - time());
        }

        return 0;
    }

    /**
     * Message for a blocked IP. Same text for every account, so it reveals nothing about usernames or e-mails.
     * One block covers both login and password reset, so the text names neither.
     */
    public static function getThrottleMessage($secondsLeft)
    {
        return erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Too many attempts from your IP address. Try again in %minutes minute(s).', array('minutes' => (int)ceil($secondsLeft / 60)));
    }

    /**
     * Logs a password reset request. Every processed request counts, whether the e-mail exists or not,
     * so the result does not depend on the e-mail. The e-mail itself is not stored.
     *
     * Starts an IP block when the request reaches the configured threshold.
     */
    public static function logForgotPasswordRequest($userId)
    {
        $userId = is_numeric($userId) ? (int)$userId : 0;

        self::logUserAction(array(
            'type' => self::TYPE_FORGOT_PASSWORD_REQUEST,
            'user_id' => $userId,
            'msg' => erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Password reset requested.') . ($userId > 0 ? '' : ' ' . erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Unknown e-mail.'))
        ));

        self::throttleIfRequired(null, self::TYPE_FORGOT_PASSWORD_REQUEST);
    }

    /**
     * Blocks the IP if it reached the threshold inside the window.
     * $type is the action counted: failed logins or password reset requests. They are counted separately,
     * but the block they start is shared, so a blocked IP can do neither.
     * Actions from before the last block are not counted again, so the counter starts over once a block ends.
     */
    public static function throttleIfRequired($ip = null, $type = self::TYPE_LOGIN_ATTEMPT)
    {
        $ip = $ip === null ? erLhcoreClassIPDetect::getIP() : (string)$ip;
        $settings = self::getThrottleSettings();

        if (!self::isThrottleApplicable($ip, $settings)) {
            return false;
        }

        $countFrom = time() - ($settings['window'] * 60);

        $lastBlock = self::findOne(array(
            'filter' => array('ip' => $ip, 'type' => self::TYPE_IP_THROTTLED),
            'sort' => 'ctime DESC'
        ));

        if ($lastBlock instanceof erLhcoreClassModelUserLogin) {
            if ($lastBlock->ctime > time() - ($settings['block'] * 60)) {
                // Already blocked
                return true;
            }
            $countFrom = max($countFrom, (int)$lastBlock->ctime);
        }

        $failures = self::getCount(array(
            'filter' => array('ip' => $ip, 'type' => (int)$type),
            'filtergt' => array('ctime' => $countFrom)
        ));

        if ($failures >= $settings['attempts']) {
            $msgParams = array(
                'block' => $settings['block'],
                'failures' => $failures,
                'window' => $settings['window']
            );

            self::logUserAction(array(
                'ip' => $ip,
                'user_id' => 0,
                'type' => self::TYPE_IP_THROTTLED,
                'msg' => $type == self::TYPE_FORGOT_PASSWORD_REQUEST
                    ? erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','IP blocked for %block minute(s) after %failures password reset requests in %window minute(s).', $msgParams)
                    : erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','IP blocked for %block minute(s) after %failures failed logins in %window minute(s).', $msgParams)
            ));
            return true;
        }

        return false;
    }

    const THROTTLE_DEFAULT_WINDOW = 15;
    const THROTTLE_DEFAULT_BLOCK = 15;

    const TYPE_LOGIN_ATTEMPT = 0;
    const TYPE_LOGGED = 1;
    const TYPE_PASSWORD_RESET_REQUEST = 2;
    const TYPE_PASSWORD_UPDATED = 3;
    const TYPE_BAN_TO_MANY_FAIL = 4;
    const TYPE_IP_THROTTLED = 5;
    const TYPE_FORGOT_PASSWORD_REQUEST = 6;

    const STATUS_PENDING = 0;
    const STATUS_COMPLETED = 1;

    public $id = null;
    public $user_id = null;
    public $ip = '';
    public $type = self::TYPE_LOGIN_ATTEMPT;
    public $ctime = null;
    public $status = self::STATUS_PENDING;
    public $msg = '';
}

?>