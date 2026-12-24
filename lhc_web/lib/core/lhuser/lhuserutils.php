<?php

class erLhcoreClassUserUtils
{
    /**
     * Validates redirect path taken from user input (e.g. login "r" parameter).
     * Ensures the value is a relative path inside the application and can not be used
     * as an open redirect (absolute URL, protocol relative URL, backslashes, path traversal).
     *
     * @param mixed $path
     * @return bool
     */
    public static function isValidRedirectPath($path)
    {
        if (!is_string($path) || $path === '') {
            return false;
        }

        // Browsers treat %2e%2e%2f as "../", decode a few times before validating
        for ($i = 0; $i < 3; $i++) {
            $decoded = rawurldecode($path);
            if ($decoded === $path) {
                break;
            }
            $path = $decoded;
        }

        // Control characters, whitespace and backslashes never belong to a valid internal path
        if (preg_match('/[\x00-\x20\x7F\\\\]/', $path)) {
            return false;
        }

        // Absolute URL (http://, javascript:, data:, ...) or protocol relative URL (//host)
        if (preg_match('#^[^/?\#]*:#', $path) || strpos($path, '//') === 0) {
            return false;
        }

        // Path traversal above the base URL
        $depth = 0;
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if (--$depth < 0) {
                    return false;
                }
            } else {
                $depth++;
            }
        }

        return true;
    }

    /**
     * Site accesses from which an operator (back office) login is allowed.
     * Same rules as user/login applies.
     *
     * @return array
     */
    public static function getLoginSiteAccess()
    {
        $adminSiteAccess = erConfigClassLhConfig::getInstance()->getSetting('site', 'default_admin_site_access', false);

        $possibleLoginSiteAccess = is_array($adminSiteAccess) ? $adminSiteAccess : array('site_admin');

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.login_site_access', array('loginSiteAccess' => & $possibleLoginSiteAccess));

        return $possibleLoginSiteAccess;
    }

    /**
     * Endpoints which log an operator in without a permission check (hash/token based links)
     * have to be served from a back office site access only, just like user/login does.
     *
     * @return bool
     */
    public static function validateLoginSiteAccess()
    {
        return in_array(erLhcoreClassSystem::instance()->SiteAccess, self::getLoginSiteAccess(), true);
    }

    /**
     * Checks whether login is allowed from the current IP.
     * Login related endpoints call it upfront, before any credentials are processed.
     *
     * @return bool
     */
    public static function isLoginIpAllowed()
    {
        $passwordData = (array)erLhcoreClassModelChatConfig::fetch('password_data')->data;

        if (!isset($passwordData['allow_login_from_ip']) || trim((string)$passwordData['allow_login_from_ip']) === '') {
            return true;
        }

        return erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(), explode(',', $passwordData['allow_login_from_ip']));
    }

    public static function getLoginIpDeniedMessage()
    {
        return erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','You can not login because of IP restrictions') . ' ' . erLhcoreClassIPDetect::getIP();
    }

    /**
     * Module result for login related pages opened from a refused IP
     *
     * @return array
     */
    public static function getLoginIpDeniedResult()
    {
        http_response_code(403);

        $tpl = erLhcoreClassTemplate::getInstance('lhkernel/validation_error.tpl.php');
        $tpl->set('errors', array(self::getLoginIpDeniedMessage()));
        $tpl->set('hideErrorButton', true);

        return array('content' => $tpl->fetch(), 'pagelayout' => 'login');
    }

    /**
     * Account is restricted to REST API usage while it has an active API key.
     *
     * @param erLhcoreClassModelUser $user
     * @return bool
     */
    public static function isApiKeyLoginOnly($user)
    {
        return $user->api_key_login_only == 1;
    }

    /**
     * Direct username/password login is not allowed for API key only accounts and
     * for accounts which are restricted to passwordless (passkey) login.
     *
     * @param erLhcoreClassModelUser $user
     * @return bool
     */
    public static function isPasswordLoginAllowed($user)
    {
        return !self::isApiKeyLoginOnly($user) && $user->passwordless_login != 1;
    }

    /**
     * Login without credentials (autologin, login as user, login by token, chat accept link)
     * is not allowed for this user. Used by fetchAutologinUser and erLhcoreClassUser::setLoggedUser
     *
     * @param erLhcoreClassModelUser $user
     * @return bool
     */
    public static function isAutologinAllowed($user)
    {
        return $user->disable_autologin != 1 && !self::isApiKeyLoginOnly($user);
    }

    /**
     * Resolves the user who is allowed to be logged in without credentials
     * (autologin, login as user, login by token, chat accept link).
     * Must be used by every endpoint which calls erLhcoreClassUser::setLoggedUser
     *
     * @param mixed $user user model or user ID (false/non numeric values are not resolved)
     * @return erLhcoreClassModelUser|false
     */
    public static function fetchAutologinUser($user)
    {
        if (!($user instanceof erLhcoreClassModelUser)) {
            $user = is_numeric($user) ? erLhcoreClassModelUser::fetch((int)$user) : false;
        }

        if (!($user instanceof erLhcoreClassModelUser) || self::isAutologinAllowed($user) == false || self::isLoginIpAllowed() == false) {
            return false;
        }

        return $user;
    }

    const AUTOLOGIN_SECRET_MIN_LENGTH = 32;
    const AUTOLOGIN_SECRET_MIN_LENGTH_RUNTIME = 10;

    /**
     * Autologin secret can be used. Install default and short secrets are refused.
     *
     * @param mixed $secret
     * @param bool $forSave stricter length requirement when secret is being saved
     * @return bool
     */
    public static function isAutologinSecretValid($secret, $forSave = false)
    {
        if (!is_string($secret) || $secret === '' || in_array(strtolower($secret), array('please_change_me', 'secret', 'changeme', 'change_me'), true)) {
            return false;
        }

        return strlen($secret) >= ($forSave === true ? self::AUTOLOGIN_SECRET_MIN_LENGTH : self::AUTOLOGIN_SECRET_MIN_LENGTH_RUNTIME);
    }

    /**
     * Signature of an autologin link. Every field is signed together with its name, so a value of one
     * field can not be presented as another one. Separate key is used, so it never matches a signature
     * of the comma separated format.
     *
     * @param array $data r - redirect path, u - user ID, l - username, n - nonce, t - expire time
     * @param string $secret
     * @return string
     */
    public static function getAutologinHash($data, $secret)
    {
        $fields = array();

        foreach (array('r', 'u', 'l', 'n', 't') as $field) {
            // Same values are ignored by user/autologin
            if (!empty($data[$field])) {
                $fields[$field] = (string)$data[$field];
            }
        }

        return hash_hmac('sha256', http_build_query($fields, '', '&', PHP_QUERY_RFC3986), hash_hmac('sha256', 'autologin_v2', $secret));
    }

    /**
     * Validates autologin link signature. Comma separated format is still accepted, because third party
     * applications generate links on their own.
     *
     * @param array $data fields of the link without the empty ones
     * @param string $secret
     * @param mixed $hash
     * @return bool
     */
    public static function isAutologinHashValid($data, $secret, $hash)
    {
        if (!is_string($hash) || $hash === '') {
            return false;
        }

        if (hash_equals(self::getAutologinHash($data, $secret), $hash)) {
            return true;
        }

        // Values which would shift fields in the comma separated format
        foreach (array('u', 'l', 'n', 't') as $field) {
            if (isset($data[$field]) && strpos((string)$data[$field], ',') !== false) {
                return false;
            }
        }

        if ((isset($data['u']) && !ctype_digit((string)$data['u'])) || (isset($data['t']) && !ctype_digit((string)$data['t']))) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', implode(',', $data), $secret), $hash);
    }

    /**
     * Username/password authentication for non interactive endpoints (XML API, REST API login).
     * Applies the same rules as user/login: IP restrictions, password login restrictions,
     * failed attempt logging and account disabling after too many failed attempts.
     * Extensions (e.g. 2FA) can refuse it by listening to `user.non_interactive_login`.
     *
     * @param mixed $username
     * @param mixed $password
     * @param string $source used in login log messages
     * @return bool
     */
    public static function authenticateNonInteractive($username, $password, $source)
    {
        $username = is_string($username) ? trim($username) : '';
        $password = is_string($password) ? $password : '';

        if ($username === '' || $password === '') {
            return false;
        }

        // Not allowed or blocked IP is refused before the password is checked
        if (self::isLoginIpAllowed() == false || erLhcoreClassModelUserLogin::getThrottleSecondsLeft() > 0) {
            return false;
        }

        $user = erLhcoreClassModelUser::findOne(array(
            'filterlor' => array(
                'username' => array($username),
                'email' => array($username)
            )
        ));

        if ($user instanceof erLhcoreClassModelUser) {

            $refuseReason = '';

            if (self::isPasswordLoginAllowed($user) == false) {
                $refuseReason = 'Password login not allowed';
            } else {
                $allowed = true;
                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('user.non_interactive_login', array('user' => $user, 'source' => $source, 'allowed' => & $allowed));
                if ($allowed !== true) {
                    $refuseReason = 'Refused by extension';
                }
            }

            if ($refuseReason !== '') {
                erLhcoreClassModelUserLogin::logUserAction(array(
                    'type' => erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT,
                    'user_id' => $user->id,
                    'msg' => erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Failed login.') . ' ' . $source . '. ' . $refuseReason
                ));
                return false;
            }
        }

        if (erLhcoreClassUser::instance()->authenticate($username, $password)) {
            return true;
        }

        erLhcoreClassModelUserLogin::logFailedLogin($user, erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Failed login.') . ' ' . $source);

        return false;
    }

    public static function updateStats($userlist)
    {
        $remap = array();
        
        if (!empty($userlist)) {
            $db = ezcDbInstance::get();
            $sql = "SELECT distinct user_id, active_chats, pending_chats, inactive_chats FROM lh_userdep WHERE user_id IN (" . implode(',', array_keys($userlist)) . ')';
            $stmt = $db->prepare($sql);
            $stmt->execute();

            $stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($stats as $stat) {
                $remap[$stat['user_id']] = array(
                    'ac' => $stat['active_chats'],
                    'pc' => $stat['pending_chats'],
                    'ic' => $stat['inactive_chats'],
                    'acrt' => erLhcoreClassModelChat::getCount(array(
                        'filter' => array(
                            'user_id' => $stat['user_id'],
                            'status' => 1
                        )
                    )) /*+ erLhcoreClassModelMailconvConversation::getCount(array(
                            'filter' => array(
                                'user_id' => $stat['user_id'],
                                'status' => 1
                            )
                        ))*/
                );
            }
        }
        
        return $remap;
    }
}

?>