<?php
#[\AllowDynamicProperties]
class erLhcoreClassModelChatOnlineUser
{
    use erLhcoreClassDBTrait;

    public static $dbTable = 'lh_chat_online_user';

    public static $dbTableId = 'id';

    public static $dbSessionHandler = 'erLhcoreClassChat::getSession';

    public static $dbSortOrder = 'DESC';

    public function getState()
    {
        return array(
            'id' => $this->id,
            'ip' => $this->ip,
            'vid' => $this->vid,
            'current_page' => $this->current_page,
            'invitation_seen_count' => $this->invitation_seen_count,
            'page_title' => $this->page_title,
            'chat_id' => $this->chat_id, // For future
            'chat_time' => $this->chat_time,
            'last_visit_prev' => $this->last_visit_prev,
            'last_visit' => $this->last_visit,
            'first_visit' => $this->first_visit,
            'user_agent' => $this->user_agent,
            'user_country_name' => $this->user_country_name,
            'user_country_code' => $this->user_country_code,
            'operator_message' => $this->operator_message,
            'operator_user_id' => $this->operator_user_id,
            'operator_user_proactive' => $this->operator_user_proactive,
            'message_seen' => $this->message_seen,
            'message_seen_ts' => $this->message_seen_ts,
            'pages_count' => $this->pages_count,
            'tt_pages_count' => $this->tt_pages_count,
            'lat' => $this->lat,
            'lon' => $this->lon,
            'city' => $this->city,
            'identifier' => $this->identifier,
            'time_on_site' => $this->time_on_site,
            'tt_time_on_site' => $this->tt_time_on_site,
            'referrer' => $this->referrer,
            'invitation_id' => $this->invitation_id,
            'total_visits' => $this->total_visits,
            'invitation_count' => $this->invitation_count,
            'requires_email' => $this->requires_email,
            'requires_username' => $this->requires_username,
            'requires_phone' => $this->requires_phone,
            'dep_id' => $this->dep_id,
            'conversion_id' => $this->conversion_id,
            'reopen_chat' => $this->reopen_chat,
            'operation' => $this->operation,
            'operation_chat' => $this->operation_chat,
            'screenshot_id' => $this->screenshot_id,
            'online_attr' => $this->online_attr,
            'online_attr_system' => $this->online_attr_system,
            'visitor_tz' => $this->visitor_tz,
            'last_check_time' => $this->last_check_time,
            'user_active' => $this->user_active,
            'notes' => $this->notes,
            'device_type' => $this->device_type,
        );
    }

    public function beforeRemove()
    {
        $db = ezcDbInstance::get();

        $q = $db->createDeleteQuery();

        // Delete user footprint
        $q->deleteFrom('lh_chat_online_user_footprint')->where($q->expr->eq('chat_id', 0), $q->expr->eq('online_user_id', $this->id));
        $stmt = $q->prepare();
        $stmt->execute();

        $q = $db->createDeleteQuery();

        // Delete realted events
        $q->deleteFrom('lh_abstract_proactive_chat_event')->where( $q->expr->eq('vid_id', $this->id));
        $stmt = $q->prepare();
        $stmt->execute();

        $q = $db->createDeleteQuery();

        // Delete realted one time invitations
        $q->deleteFrom('lh_abstract_proactive_chat_invitation_one_time')->where( $q->expr->eq('vid_id', $this->id));
        $stmt = $q->prepare();
        $stmt->execute();
    }

    public function afterSave($params = array())
    {
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.online_user.after_save',array(
            'online_user' => & $this
        ));
    }

    public function afterUpdate($params = array())
    {
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.online_user.after_update',array(
            'online_user' => & $this
        ));
    }

    public function afterRemove() {
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.online_user.after_remove',array(
            'online_user' => & $this
        ));
    }

    public function __get($var)
    {
        switch ($var) {

            case 'nick':
                $this->nick = 'V' . $this->id;
                if (isset($this->online_attr_system_array['username']) && $this->online_attr_system_array['username'] != ''){
                    $this->nick = $this->online_attr_system_array['username'];
                    $this->has_nick = true;
                } elseif (isset($this->online_attr_array['username']) && $this->online_attr_array['username'] != ''){
                    $this->nick = $this->online_attr_array['username'];
                    $this->has_nick = true;
                } elseif ($this->chat instanceof erLhcoreClassModelChat && $this->chat->nick !== 'Visitor') {
                    $this->nick = $this->chat->nick;
                    $this->has_nick = true;
                }
                return $this->nick;
                break;

            case 'department_name':
                return $this->department_name = (string)$this->department;
                break;

            case 'department':
                $this->department = false;
                if ($this->dep_id > 0) {
                    try {
                        $this->department = erLhcoreClassModelDepartament::fetch($this->dep_id,true);
                    } catch (Exception $e) {

                    }
                }
                return $this->department;
                break;

            case 'last_visit_front':
                return $this->last_visit_front = date(erLhcoreClassModule::$dateDateHourFormat, $this->last_visit);
                break;

            case 'first_visit_front':
                return $this->first_visit_front = date(erLhcoreClassModule::$dateDateHourFormat, $this->first_visit);
                break;

            case 'invitation':
                $this->invitation = false;

                if ($this->invitation_id > 0) {
                    try {
                        $this->invitation = erLhAbstractModelProactiveChatInvitation::fetch($this->invitation_id);
                    } catch (Exception $e) {
                        $this->invitation = false;
                    }
                }

                return $this->invitation;
                break;

            case 'previous_chat':
                if ($this->chat_id > 0) {
                    $filter = ['sort' => 'id DESC','filterlt' => ['id' => $this->chat_id], 'filter' => ['online_user_id' => $this->id]];
                } else {
                    $filter = ['sort' => 'id DESC','offset' => 1, 'filter' => ['online_user_id' => $this->id]];
                }
                $this->previous_chat = erLhcoreClassModelChat::findOne($filter);
                return $this->previous_chat;
                break;

            case 'has_message_from_operator':

                $hasInvitation = ($this->message_seen == 0 && $this->operator_message != '');

                // Invitation has expire time and it has expired
                if ($hasInvitation == true && isset($this->online_attr_system_array['lhcinv_exp']) && $this->online_attr_system_array['lhcinv_exp'] < time()) {
                    $hasInvitation = false;
                    $onlineAttrSystem = $this->online_attr_system_array;
                    unset($onlineAttrSystem['lhcinv_exp']);

                    if ($this->invitation !== false && isset($this->invitation->design_data_array['do_not_show_session']) && $this->invitation->design_data_array['do_not_show_session'] == true) {
                        if (!isset($onlineAttrSystem['session_inv'])) {
                            $onlineAttrSystem['session_inv'] = [];
                        }
                        if (!in_array($this->invitation_id,$onlineAttrSystem['session_inv'])) {
                            $onlineAttrSystem['session_inv'][] = $this->invitation_id;
                        }
                    }

                    $this->online_attr_system_array = $onlineAttrSystem;
                    $this->online_attr_system = json_encode($onlineAttrSystem);
                    $this->message_seen = 1;
                    $this->message_seen_ts = time();
                    $this->operator_message = '';
                    $this->invitation_id = 0;
                    $this->invitation_seen_count = 0;
                    $this->updateThis(['update' => ['invitation_seen_count','invitation_id','online_attr_system','message_seen','message_seen_ts','operator_message']]);
                }

                return $hasInvitation;

            case 'notes_intro':
                return $this->notes_intro = $this->notes != '' ? '[ ' . mb_substr($this->notes, 0, 50) . ' ]' . '<br/>' : '';
                break;

            case 'chat':
                $this->chat = false;
                if ($this->chat_id > 0) {
                    try {
                        $this->chat = erLhcoreClassModelChat::fetch($this->chat_id);
                    } catch (Exception $e) {
                        //
                    }
                }
                return $this->chat;
                break;

            case 'operator_message_front':
                $this->operator_message_front = $this->processOperatorMessage($this->operator_message);
                return $this->operator_message_front;
                break;

            case 'can_view_chat':
                $this->can_view_chat = false;
                $currentUser = erLhcoreClassUser::instance();

                if ($this->operator_user_id == $currentUser->getUserID()) {
                    $this->can_view_chat = true; // Faster way
                } else if ($this->chat instanceof erLhcoreClassModelChat) {
                    $this->can_view_chat = erLhcoreClassChat::hasAccessToRead($this->chat);
                }

                return $this->can_view_chat;
                break;

            case 'operator_user':
                $this->operator_user = false;
                if ($this->operator_user_id > 0) {
                    try {
                        $this->operator_user = erLhcoreClassModelUser::fetch($this->operator_user_id);
                        // Operator is disabled, update attributes
                        if ($this->operator_user instanceof erLhcoreClassModelUser && $this->operator_user->disabled == 1) {
                            $this->operator_user = false;
                            $this->operator_user_id = 0;
                            $this->updateThis(['update' => ['operator_user_id']]);
                        }
                    } catch (Exception $e) {

                    }
                }
                return $this->operator_user;
                break;

            case 'operator_user_send':
                $this->operator_user_send = $this->operator_user !== false;
                return $this->operator_user_send;
                break;

            case 'operator_user_string':
                $this->operator_user_string = (string)$this->operator_user;
                return $this->operator_user_string;
                break;

            case 'time_on_site_front':
                $this->time_on_site_front = gmdate(erLhcoreClassModule::$dateHourFormat, $this->time_on_site);
                return $this->time_on_site_front;
                break;

            case 'tt_time_on_site_front':

                $this->tt_time_on_site_front = null;

                $diff = $this->tt_time_on_site;
                $days = floor($diff / (3600 * 24));
                $hours = floor(($diff - ($days * 3600 * 24)) / 3600);
                $minits = floor(($diff - ($hours * 3600) - ($days * 3600 * 24)) / 60);
                $seconds = ($diff - ($hours * 3600) - ($minits * 60) - ($days * 3600 * 24));

                if ($days > 0) {
                    $this->tt_time_on_site_front = $days . ' d.';
                } elseif ($hours > 0) {
                    $this->tt_time_on_site_front = $hours . ' h.';
                } elseif ($minits > 0) {
                    $this->tt_time_on_site_front = $minits . ' m.';
                } elseif ($seconds >= 0) {
                    $this->tt_time_on_site_front = $seconds . ' s.';
                }

                return $this->tt_time_on_site_front;
                break;

            case 'last_visit_seconds_ago':
                $this->last_visit_seconds_ago = time() - $this->last_visit;
                return $this->last_visit_seconds_ago;
                break;

            case 'last_check_time_ago':
                $this->last_check_time_ago = time() - $this->last_check_time;
                return $this->last_check_time_ago;
                break;

            case 'visitor_tz_time':
                $this->visitor_tz_time = '-';
                if ($this->visitor_tz != '') {
                    try {
                        $date = new DateTime('NOW', new DateTimeZone($this->visitor_tz));
                    } catch (Exception $e) {
                        $date = new DateTime('NOW', new DateTimeZone('UTC'));
                    }
                    $this->visitor_tz_time = $date->format(erLhcoreClassModule::$dateHourFormat);
                }
                return $this->visitor_tz_time;
                break;

            case 'lastactivity_ago':
                $this->lastactivity_ago = '';

                if ($this->last_visit > 0) {

                    $periods = array("s.", "m.", "h.", "d.", "w.", "mo.", "y.", "dec.");
                    $lengths = array("60", "60", "24", "7", "4.35", "12", "10");

                    $difference = time() - $this->last_visit;

                    for ($j = 0; $difference >= $lengths[$j] && $j < count($lengths) - 1; $j++) {
                        $difference /= $lengths[$j];
                    }

                    $difference = round($difference);

                    $this->lastactivity_ago = "$difference $periods[$j]";
                };

                return $this->lastactivity_ago;
                break;

            case 'screenshot':
                $this->screenshot = false;
                if ($this->screenshot_id > 0) {
                    try {
                        $this->screenshot = erLhcoreClassModelChatFile::fetch($this->screenshot_id);
                    } catch (Exception $e) {

                    }
                }

                return $this->screenshot;
                break;

            case 'chat_variables_array':
            case 'online_attr_system_array':
                $this->{$var} = array();
                if ($this->online_attr_system != '') {
                    $this->{$var} = json_decode($this->online_attr_system, true);
                }
                return $this->{$var};
                break;

            case 'additional_data_array':
            case 'online_attr_array':
                $this->{$var} = array();
                if ($this->online_attr != '') {
                    $this->{$var} = json_decode($this->online_attr, true);
                }
                return $this->{$var};
                break;

            case 'current_page_params':
                $this->current_page_params = parse_url($this->current_page);
                return $this->current_page_params;

            case 'online_status':
                $this->online_status = 2; // Offline

                if (erLhcoreClassChat::$trackTimeout == 0) {
                    erLhcoreClassChat::$trackTimeout = 15;
                }

                if (erLhcoreClassChat::$trackActivity == true) {
                    if ($this->last_check_time_ago < (erLhcoreClassChat::$trackTimeout + 10) && $this->user_active == 1) { //User still on site, it does not matter that they have closed widget.
                        $this->online_status = 0; // Online
                    } elseif ($this->last_check_time_ago < (erLhcoreClassChat::$trackTimeout + 10) && $this->user_active == 0) {
                        $this->online_status = 1; // Away
                    }
                } else {
                    if ($this->last_check_time_ago < (erLhcoreClassChat::$trackTimeout + 10)) { //User still on site, it does not matter that they have closed widget.
                        $this->online_status = 0; // Online
                    } elseif ($this->last_check_time_ago < (erLhcoreClassChat::$trackTimeout + 300)) {
                        $this->online_status = 1; // Away
                    }
                }

                return $this->online_status;
                break;

            default:
                break;
        }
    }

    public function processOperatorMessage($message)
    {
        if ($message === '' || $message === null) {
            return '';
        }

        $replaceArray = array();

        if (is_array($this->chat_variables_array)) {
            foreach ($this->chat_variables_array as $keyItem => $addItem) {
                if (is_scalar($addItem) || is_null($addItem)) {
                    $replaceArray['{lhc.var.' . $keyItem . '}'] = (string)$addItem;
                }

                // If variable holds JSON (string or array) also expose its keys as {lhc.var.variable.key}
                // Do it only if message actually references this variable and value looks like JSON
                if (strpos($message, '{lhc.var.' . $keyItem . '.') !== false) {

                    $addItemJson = false;
                    if (is_array($addItem)) {
                        $addItemJson = $addItem;
                    } elseif (is_string($addItem) && $addItem !== '' && ($addItem[0] === '{' || $addItem[0] === '[')) {
                        $addItemJson = json_decode($addItem, true);
                    }

                    if (is_array($addItemJson)) {
                        foreach ($addItemJson as $subKey => $subValue) {
                            if (is_scalar($subValue) || is_null($subValue)) {
                                $replaceArray['{lhc.var.' . $keyItem . '.' . $subKey . '}'] = (string)$subValue;
                            }
                        }
                    }
                }
            }
        }

        if (is_array($this->online_attr_array)) {
            foreach ($this->online_attr_array as $keyItem => $addItem) {
                if (is_array($addItem) && array_key_exists('value', $addItem) && (is_scalar($addItem['value']) || is_null($addItem['value']))) {
                    if (isset($addItem['identifier'])) {
                        $replaceArray['{lhc.add.' . $addItem['identifier'] . '}'] = (string)$addItem['value'];
                    } else if (isset($addItem['key'])) {
                        $replaceArray['{lhc.add.' . $addItem['key'] . '}'] = (string)$addItem['value'];
                    }
                }
            }
        }

        $replaceCustomArgs = [];

        $matchesMessage = [];
        preg_match_all('/\{[A-Za-z0-9\_]+\}/is', $message, $matchesMessage);
        if (isset($matchesMessage[0]) && !empty($matchesMessage[0])) {
            foreach ($matchesMessage[0] as $replaceItem) {
                if (key_exists($replaceItem, $replaceArray) == false) {
                    $replaceCustomArgs[] = $replaceItem;
                }
            }
        }

        $replaceCustomArgs = array_unique($replaceCustomArgs);

        if (!empty($replaceCustomArgs)) {
            $identifiers = [];
            $identifiersMap = [];
            $identifiersApplied = [];
            foreach ($replaceCustomArgs as $replaceArg) {
                $identifier = str_replace(['{','}'], '', $replaceArg);
                $identifiers[] = $identifier;
                $identifiersMap[strtolower($identifier)][] = $replaceArg;
            }

            $replaceRules = erLhcoreClassModelCannedMsgReplace::getList(array(
                    'sort' => 'repetitiveness DESC', // Default translation will be the last one if more than one same identifier is found
                    'limit' => false,
                    'filterin' => array('identifier' => $identifiers))
            );

            foreach ($replaceRules as $replaceRule) {
                $identifierLower = strtolower($replaceRule->identifier);
                if ($replaceRule->is_active && !in_array($identifierLower, $identifiersApplied)) {
                    $replacedValue = $replaceRule->getValueReplace(['chat' => $this]);
                    if (isset($identifiersMap[$identifierLower])) {
                        foreach ($identifiersMap[$identifierLower] as $matchedPlaceholder) {
                            $replaceArray[$matchedPlaceholder] = $replacedValue;
                        }
                    } else {
                        $replaceArray['{' . $replaceRule->identifier . '}'] = $replacedValue;
                    }
                    $identifiersApplied[] = $identifierLower;
                }
            }
        }

        if (!empty($replaceArray)) {
            $message = str_replace(array_keys($replaceArray), array_values($replaceArray), $message);
        }

        $message = preg_replace('/{lhc.add.(.*)}/', '', $message);

        return $message;
    }

    private static function validateRequestUrl($url)
    {
        $urlParts = parse_url($url);

        if (!is_array($urlParts) || !isset($urlParts['scheme']) || !in_array(strtolower($urlParts['scheme']), ['http','https'])) {
            throw new \Exception('Only HTTP/HTTPS are supported!');
        }

        $host = $urlParts['host'] ?? '';
        $port = isset($urlParts['port']) ? (int)$urlParts['port'] : (strtolower($urlParts['scheme']) === 'https' ? 443 : 80);

        if ($host === '' || strtolower($host) === 'localhost') {
            throw new \Exception('Blocked: private destination');
        }

        // Literal IPs are validated as-is; hostnames are resolved once
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $resolvedIp = $host;
        } else {
            $resolvedIp = gethostbyname($host);

            if ($resolvedIp === $host || filter_var($resolvedIp, FILTER_VALIDATE_IP) === false) {
                throw new \Exception('Blocked: unresolvable host');
            }
        }

        if (filter_var($resolvedIp, FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new \Exception('Blocked: private/reserved IP');
        }

        return [
            'host' => $host,
            'port' => $port,
            'ip' => $resolvedIp,
        ];
    }

    public static function executeRequest($url, $headers = [], $paramsExecution = [])
    {
        $urlParts = parse_url($url);

        if (!is_array($urlParts) || !isset($urlParts['scheme']) || !in_array(strtolower($urlParts['scheme']), ['http','https'])) {
            throw new \Exception('Only HTTP/HTTPS are supported!');
        }

        $denyLocal = isset($paramsExecution['deny_local']) && $paramsExecution['deny_local'] === true;

        // Resolve hostname and reject private/loopback destinations
        if ($denyLocal === true) {
            $validated = self::validateRequestUrl($url);
        }

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, isset($paramsExecution['timeout']) ? $paramsExecution['timeout'] : 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, isset($paramsExecution['connect_timeout']) ? $paramsExecution['connect_timeout'] : 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'curl/7.29.0');

        if ($denyLocal === true) {
            // Pin DNS to the validated IP to prevent DNS rebinding / multi-record bypass
            curl_setopt($ch, CURLOPT_RESOLVE, [$validated['host'] . ':' . $validated['port'] . ':' . $validated['ip']]);
        }

        // Disable automatic follow to prevent SSRF via redirects
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
        
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $content = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // Manually handle redirects with SSRF validation
        $maxRedirects = 5;
        $redirectCount = 0;
        while (in_array($statusCode, [301, 302, 303, 307, 308]) && $redirectCount < $maxRedirects) {
            $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            
            if (empty($redirectUrl)) {
                break;
            }

            // Re-validate redirect URL to prevent SSRF
            if ($denyLocal === true) {
                $redirectValidated = self::validateRequestUrl($redirectUrl);

                // Pin DNS of the redirect host to the validated IP as well
                curl_setopt($ch, CURLOPT_RESOLVE, [$redirectValidated['host'] . ':' . $redirectValidated['port'] . ':' . $redirectValidated['ip']]);
            }

            // Clear headers on redirect to avoid conflicts (e.g., with S3 presigned URLs)
            curl_setopt($ch, CURLOPT_HTTPHEADER, []);
            curl_setopt($ch, CURLOPT_URL, $redirectUrl);
            $content = curl_exec($ch);
            $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $redirectCount++;
        }

        return $content;
    }

    public static function getUserData($service, $ip, $params = array())
    {

        if ($service == 'mod_geoip2') {

            if (isset($_SERVER[$params['country_code']]) && isset($_SERVER[$params['country_name']])) {
                $normalizedObject = new stdClass();
                $normalizedObject->country_code = strtolower($_SERVER[$params['country_code']]);
                $normalizedObject->country_name = strtolower($_SERVER[$params['country_name']]);
                $normalizedObject->city = isset($_SERVER[$params['mod_geo_ip_city_name']]) ? $_SERVER[$params['mod_geo_ip_city_name']] : '';
                $normalizedObject->city .= isset($params['mod_geo_ip_region_name']) && isset($_SERVER[$params['mod_geo_ip_region_name']]) ? ' || ' . $_SERVER[$params['mod_geo_ip_region_name']] : '';
                $normalizedObject->lat = isset($_SERVER[$params['mod_geo_ip_latitude']]) ? substr($_SERVER[$params['mod_geo_ip_latitude']],0,10) : '0';
                $normalizedObject->lon = isset($_SERVER[$params['mod_geo_ip_longitude']]) ? substr($_SERVER[$params['mod_geo_ip_longitude']],0,10) : '0';

                return $normalizedObject;
            } else {
                return false;
            }
        } elseif ($service == 'php_geoip') {

            if (function_exists('geoip_record_by_name')) {
                $data = @geoip_record_by_name($ip);

                if ($data !== null) {
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = isset($data['country_code']) ? strtolower($data['country_code']) : '';
                    $normalizedObject->country_name = isset($data['country_name']) ? strtolower($data['country_name']) : '';
                    $normalizedObject->city = isset($data['city']) ? strtolower($data['city']) : '';
                    $normalizedObject->city .= isset($data['region']) ? ' || ' . strtolower($data['region']) : '';
                    $normalizedObject->lat = isset($data['latitude']) ? substr(strtolower($data['latitude']),0,10) : '';
                    $normalizedObject->lon = isset($data['longitude']) ? substr(strtolower($data['longitude']),0,10) : '';
                    return $normalizedObject;
                } else {
                    return false;
                }

            } else {
                return false;
            }

        } elseif ($service == 'max_mind') {

            if ($params['detection_type'] == 'country') {
                try {
                    $reader = new GeoIp2\Database\Reader('var/external/geoip/GeoLite2-Country.mmdb');
                    $countryData = $reader->country($ip);
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = isset($countryData->raw['country']) ? strtolower($countryData->raw['country']['iso_code']) : '';
                    $normalizedObject->country_name = isset($countryData->raw['country']) ? $countryData->raw['country']['names']['en'] : '';
                    $normalizedObject->city = '';
                    $normalizedObject->lat = '';
                    $normalizedObject->lon = '';
                    return $normalizedObject;
                } catch (Exception $e) {
                    return false;
                }
            } elseif ($params['detection_type'] == 'city') {
                try {
                    $reader = new GeoIp2\Database\Reader((isset($params['city_file']) && $params['city_file'] != '') ? $params['city_file'] : 'var/external/geoip/GeoLite2-City.mmdb');
                    $countryData = $reader->city($ip);
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = isset($countryData->raw['country']) ? strtolower($countryData->raw['country']['iso_code']) : '';
                    $normalizedObject->country_name = isset($countryData->raw['country']) ? $countryData->raw['country']['names']['en'] : '';
                    $normalizedObject->lat = isset($countryData->raw['location']['latitude']) ? substr($countryData->raw['location']['latitude'],0,10) : '0';
                    $normalizedObject->lon = isset($countryData->raw['location']['longitude']) ? substr($countryData->raw['location']['longitude'],0,10) : '0';

                    try {
                        $normalizedObject->city = $countryData->city->name != '' ? $countryData->city->name : (isset($countryData->raw['location']['time_zone']) ? $countryData->raw['location']['time_zone'] : '');
                        if ($countryData->mostSpecificSubdivision->name != '') {
                            $normalizedObject->city .= ' || ' . $countryData->mostSpecificSubdivision->name;
                        }
                    } catch (Exception $e) {
                        // Just in case of city error
                    }

                    return $normalizedObject;
                } catch (Exception $e) {
                    return false;
                }
            }

            return false;

        } elseif ($service == 'freegeoip') {
            $response = self::executeRequest('http://api.ipstack.com/' . $ip . '?access_key=' . $params['freegeoip_key']);
            if (!empty($response)) {
                $responseData = json_decode($response);
                if (is_object($responseData)) {

                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = strtolower($responseData->country_code);
                    $normalizedObject->country_name = $responseData->country_name;
                    $normalizedObject->lat = substr($responseData->latitude,0,10);
                    $normalizedObject->lon = substr($responseData->longitude,0,10);
                    $normalizedObject->city = $responseData->city . ($responseData->region_name != '' ? ' || ' . $responseData->region_name : '');

                    return $normalizedObject;
                }
            }

            return false;

        } elseif ($service == 'ipinfodbcom') {
            $response = self::executeRequest("http://api.ipinfodb.com/v3/ip-city/?key={$params['api_key']}&ip={$ip}&format=json");

            if (!empty($response)) {
                $responseData = json_decode($response);
                if (is_object($responseData)) {
                    if ($responseData->statusCode == 'OK') {
                        $normalizedObject = new stdClass();
                        $normalizedObject->country_code = strtolower($responseData->countryCode);
                        $normalizedObject->country_name = $responseData->countryName;
                        $normalizedObject->lat = substr($responseData->latitude,0,10);
                        $normalizedObject->lon = substr($responseData->longitude,0,10);
                        $normalizedObject->city = $responseData->cityName . ($responseData->regionName != '' ? ' || ' . $responseData->regionName : '');
                        return $normalizedObject;
                    }
                }
            }

            return false;
        } elseif ($service == 'locatorhq') {

            $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;

            $response = self::executeRequest("http://api.locatorhq.com/?user={$params['username']}&key={$params['api_key']}&ip={$ip}&format=json");

            if (!empty($response)) {
                $responseData = json_decode($response);
                if (is_object($responseData)) {

                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = strtolower($responseData->countryCode);
                    $normalizedObject->country_name = $responseData->countryName;
                    $normalizedObject->lat = substr($responseData->latitude,0,10);
                    $normalizedObject->lon = substr($responseData->longitude,0,10);
                    $normalizedObject->city = $responseData->city . ($responseData->region != '' ? ' || ' . $responseData->region : '');

                    return $normalizedObject;
                }
                return false;
            }
        } elseif ($service == 'ipapi') {

            $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;

            $response = self::executeRequest("http://ip-api.com/json/{$ip}");

            if (!empty($response)) {
                $responseData = json_decode($response,true);
                if (is_array($responseData)) {

                    if (isset($responseData['status']) && $responseData['status'] == 'success') {

                        $normalizedObject = new stdClass();
                        $normalizedObject->country_code = strtolower($responseData['countryCode']);
                        $normalizedObject->country_name = $responseData['country'];
                        $normalizedObject->lat = substr($responseData['lat'],0,10);
                        $normalizedObject->lon = substr($responseData['lon'],0,10);
                        $normalizedObject->city = $responseData['city'] . ($responseData['region'] != '' ? ' || ' . $responseData['region'] : '') . ($responseData['org'] != '' ? ' || ' . $responseData['org'] : '');

                        return $normalizedObject;
                    }

                }
                return false;
            }
        } elseif ($service == 'abstractapi') {
            $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;

            $response = self::executeRequest("https://ipgeolocation.abstractapi.com/v1/?api_key={$params['abstractapi_key']}&ip_address={$ip}");

            if (!empty($response)) {
                $responseData = json_decode($response,true);
                if (is_array($responseData)) {
                    if (isset($responseData['country_code']) && $responseData['country_code'] != '') {
                        $normalizedObject = new stdClass();
                        $normalizedObject->country_code = strtolower($responseData['country_code']);
                        $normalizedObject->country_name = $responseData['country'];
                        $normalizedObject->lat = substr($responseData['latitude'],0,10);
                        $normalizedObject->lon = substr($responseData['longitude'],0,10);
                        $normalizedObject->city = $responseData['city'] . ($responseData['region'] != '' ? ' || ' . $responseData['region'] : '') . (isset($responseData['connection']['autonomous_system_organization']) && $responseData['connection']['autonomous_system_organization'] != '' ? ' || ' . $responseData['connection']['autonomous_system_organization'] : '');
                        return $normalizedObject;
                    }
                }
                return false;
            }
        } elseif ($service == 'internetdata') {

            // API key is optional, it works without one
            $headers = array();

            if (isset($params['internetdata_key']) && $params['internetdata_key'] != '') {
                $headers[] = 'Authorization: Bearer ' . $params['internetdata_key'];
            }

            $response = self::executeRequest('https://api.internetdata.io/' . rawurlencode($ip), $headers);

            if (!empty($response)) {
                $responseData = json_decode($response,true);
                if (is_array($responseData)) {
                    if (isset($responseData['location']['country']) && $responseData['location']['country'] != '') {
                        $normalizedObject = new stdClass();
                        $normalizedObject->country_code = strtolower($responseData['location']['country']);
                        $normalizedObject->country_name = isset($responseData['location']['country_name']) ? $responseData['location']['country_name'] : '';

                        // City, region and coordinates are answered with a paid API key only
                        $city = isset($responseData['location']['city']) ? $responseData['location']['city'] : '';
                        $region = isset($responseData['location']['region']) ? $responseData['location']['region'] : '';
                        $normalizedObject->lat = isset($responseData['location']['latitude']) ? substr((string)$responseData['location']['latitude'],0,10) : '';
                        $normalizedObject->lon = isset($responseData['location']['longitude']) ? substr((string)$responseData['location']['longitude'],0,10) : '';
                        $normalizedObject->city = $city . ($region != '' ? ' || ' . $region : '');

                        return $normalizedObject;
                    }
                }
                return false;
            }
        }

        return false;
    }

    public static function detectLocation(erLhcoreClassModelChatOnlineUser & $instance)
    {
        $geoData = erLhcoreClassModelChatConfig::fetch('geo_data');
        $geo_data = (array)$geoData->data;

        if (isset($geo_data['geo_detection_enabled']) && $geo_data['geo_detection_enabled'] == 1) {

            $params = array();

            if ($geo_data['geo_service_identifier'] == 'mod_geoip2') {
                $params['country_code'] = $geo_data['mod_geo_ip_country_code'];
                $params['country_name'] = $geo_data['mod_geo_ip_country_name'];
                $params['mod_geo_ip_city_name'] = $geo_data['mod_geo_ip_city_name'];
                $params['mod_geo_ip_latitude'] = $geo_data['mod_geo_ip_latitude'];
                $params['mod_geo_ip_longitude'] = $geo_data['mod_geo_ip_longitude'];
            } elseif ($geo_data['geo_service_identifier'] == 'locatorhq') {
                $params['username'] = $geo_data['locatorhqusername'];
                $params['api_key'] = $geo_data['locatorhq_api_key'];
            } elseif ($geo_data['geo_service_identifier'] == 'ipinfodbcom') {
                $params['api_key'] = $geo_data['ipinfodbcom_api_key'];
            } elseif ($geo_data['geo_service_identifier'] == 'max_mind') {
                $params['detection_type'] = $geo_data['max_mind_detection_type'];
                $params['city_file'] = isset($geo_data['max_mind_city_location']) ? $geo_data['max_mind_city_location'] : '';
            } elseif ($geo_data['geo_service_identifier'] == 'freegeoip') {
                $params['freegeoip_key'] = $geo_data['freegeoip_key'];
            } elseif ($geo_data['geo_service_identifier'] == 'ipapi') {
                $params['api_key'] = $geo_data['ipapi_key'];
            }  elseif ($geo_data['geo_service_identifier'] == 'abstractapi') {
                $params['abstractapi_key'] = $geo_data['abstractapi_key'];
            } elseif ($geo_data['geo_service_identifier'] == 'internetdata') {
                $params['internetdata_key'] = isset($geo_data['internetdata_key']) ? $geo_data['internetdata_key'] : '';
            }

            $location = self::getUserData($geo_data['geo_service_identifier'], $instance->ip, $params);

            if ($location !== false) {
                $instance->user_country_code = (string)$location->country_code;
                $instance->user_country_name = (string)$location->country_name;
                $instance->lat = (string)$location->lat;
                $instance->lon = (string)$location->lon;
                $instance->city = (string)$location->city;
            }
        }

        $hideIp = erLhcoreClassModelChatConfig::fetch('do_no_track_ip');
        if ($hideIp->value == 1) {
            $instance->ip = preg_replace(
                [
                    '/(\.\d+){2}$/',
                    '/(:[\da-f]*){2,4}$/'
                ],
                [
                    '.XXX.XXX',
                    ':XXXX:XXXX:XXXX:XXXX'
                ],
                $instance->ip
            );
        }
    }

    public static function cleanAllRecords()
    {
        $db = ezcDbInstance::get();

        $stmt = $db->prepare('DELETE FROM lh_chat_online_user');
        $stmt->execute();

        $stmt = $db->prepare('DELETE FROM lh_abstract_proactive_chat_event');
        $stmt->execute();

        $stmt = $db->prepare('DELETE FROM lh_chat_online_user_footprint WHERE chat_id = 0');
        $stmt->execute();
    }

    public static function isBot($userAgent)
    {
        $crawlers = 'Google|Googlebot|AdsBot-Google|Mediapartners-Google|APIs-Google|Storebot-Google|Google-InspectionTool|'
            . 'msnbot|bingbot|BingPreview|AdIdxBot|Yahoo|Slurp|DuckDuckBot|Baiduspider|Yandex(Bot|Images|MobileBot)|Sogou|Exabot|'
            . 'facebot|facebookexternalhit|meta-externalagent|meta-externalads|meta-externalfetcher|meta-webindexer|ia_archiver|Applebot|PetalBot|Bytespider|CCBot|SemrushBot|AhrefsBot|MJ12bot|DotBot|'
            . 'LinkedInBot|Pinterestbot|Amazonbot|OAI-SearchBot|GPTBot|ChatGPT-User|PerplexityBot|ClaudeBot|cohere-ai|anthropic-ai';
        $isCrawler = (preg_match("/$crawlers/i", $userAgent) > 0);

        return $isCrawler;
    }

    public static function fetchByVid($vid, $useCache = false)
    {
        static $items = [];

        if (isset($items[$vid]) && $useCache === true) {
            return $items[$vid];
        }

        $items[$vid] = self::findOne(array('filter' => array('vid' => $vid)));

        return $items[$vid];
    }
    
    public static function getDynamicInvitation($paramsHandle = array())
    {    
        return erLhAbstractModelProactiveChatInvitation::processProActiveInvitationDynamic($paramsHandle['online_user'], array('tag' => isset($paramsHandle['tag']) ? $paramsHandle['tag'] : ''));
    }

    public static function getInjectHTMLInvitation($paramsHandle = array())
    {
        return erLhAbstractModelProactiveChatInvitation::processInjectHTMLInvitation($paramsHandle['online_user'], array('tag' => isset($paramsHandle['tag']) ? $paramsHandle['tag'] : ''));
    }

    public static function getReferer(){
        if (isset($_SERVER['HTTP_REFERER']) && !empty($_SERVER['HTTP_REFERER'])) {
            return erLhcoreClassChatValidator::sanitizeUrl(str_replace(['https://','http://'],'//',$_SERVER['HTTP_REFERER']));
        } elseif (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] != '') {
            return erLhcoreClassChatValidator::sanitizeUrl(str_replace(['https://','http://'],'//',$_SERVER['HTTP_ORIGIN']));
        }
        return '';
    }

    public static function handleRequest($paramsHandle = array())
    {
        if (isset($_SERVER['HTTP_USER_AGENT']) && !self::isBot($_SERVER['HTTP_USER_AGENT'])) {
            $newVisitor = false;
            $returningVisitor = false;
            $detectLocation = false;

            if (isset($paramsHandle['vid']) && !empty($paramsHandle['vid'])) {
                $items = erLhcoreClassModelChatOnlineUser::getList(array('filter' => array('vid' => $paramsHandle['vid'])));
                if (!empty($items)) {
                    $item = array_shift($items);

                    if ($item->message_seen == 1 && (
                            $item->message_seen_ts < (time() - ((int)$paramsHandle['message_seen_timeout'] * 3600)) ||
                            (isset($item->online_attr_system_array['lhcnxt_ivt']) && $item->message_seen_ts < (time() - $item->online_attr_system_array['lhcnxt_ivt']))
                        )) {
                        $item->message_seen = 0;
                        $item->message_seen_ts = 0;
                        $item->operator_message = '';
                        $item->operator_user_id = 0;
                        $item->invitation_id = 0;
                        $item->invitation_seen_count = 0;
                    }

                    // Visit duration less than 30m. Same as google analytics
                    // See: https://support.google.com/analytics/answer/2731565?hl=en
                    if ((time() - $item->last_visit) <= 30 * 60) {
                        $item->time_on_site += time() - $item->last_visit;
                        $item->tt_time_on_site += time() - $item->last_visit;
                    } else {

                        if ((time() - (2 * 24 * 3600)) > $item->last_visit) {
                            $detectLocation = true;
                        }

                        $item->time_on_site = 0;
                        $item->total_visits++;
                        $item->last_visit_prev = $item->last_visit;
                        $item->last_visit = time();
                        $item->pages_count = 0;

                        if ($item->invitation_id > 0) {
                            $item->operator_message = '';
                        }
                        
                        $item->invitation_id = 0;
                        $item->invitation_seen_count = 0;

                        // Reset chat_id only if chat is not active or pending
                        if ($item->chat_id > 0) {
                            if ($item->chat === false || !in_array($item->chat->status, array(erLhcoreClassModelChat::STATUS_ACTIVE_CHAT, erLhcoreClassModelChat::STATUS_PENDING_CHAT))) {
                                $item->chat_id = 0;
                            }
                        }

                        $onlineAttrSystem = $item->online_attr_system_array;

                        if (isset($onlineAttrSystem['qinv'])) {
                            unset($onlineAttrSystem['qinv']);
                            $item->online_attr_system = json_encode($onlineAttrSystem);
                            $item->online_attr_system_array = $onlineAttrSystem;
                        }

                        if (isset($onlineAttrSystem['session_inv'])) {
                            unset($onlineAttrSystem['session_inv']);
                            $item->online_attr_system = json_encode($onlineAttrSystem);
                            $item->online_attr_system_array = $onlineAttrSystem;
                        }
                        
                        $returningVisitor = true;

                        if (isset($onlineAttrSystem['lhc_ir'])) {
                            erLhcoreClassChatMail::informVisitorReturned($item);
                        }
                    }

                    $item->identifier = (isset($paramsHandle['identifier']) && !empty($paramsHandle['identifier'])) ? $paramsHandle['identifier'] : $item->identifier;

                    if (isset($paramsHandle['department']) && is_array($paramsHandle['department']) && count($paramsHandle['department']) == 1) {
                        $item->dep_id = array_shift($paramsHandle['department']);
                    } elseif (isset($paramsHandle['department']) && is_numeric($paramsHandle['department'])) {
                        $item->dep_id = (int)$paramsHandle['department'];
                    }

                } else {
                    $item = new erLhcoreClassModelChatOnlineUser();
                    $item->ip = isset($paramsHandle['ip']) ? $paramsHandle['ip'] : erLhcoreClassIPDetect::getIP();
                    $item->vid = mb_substr($paramsHandle['vid'],0,50);
                    $item->identifier = (isset($paramsHandle['identifier']) && !empty($paramsHandle['identifier'])) ? $paramsHandle['identifier'] : '';
                    $item->referrer = erLhcoreClassChatValidator::sanitizeUrl(isset($_GET['r']) ? rawurldecode($_GET['r']) : '');
                    $item->total_visits = 1;
                    $item->last_visit_prev = time();

                    if (isset($paramsHandle['department']) && is_array($paramsHandle['department']) && count($paramsHandle['department']) == 1) {
                        $item->dep_id = array_shift($paramsHandle['department']);
                    } elseif (isset($paramsHandle['department']) && is_numeric($paramsHandle['department'])) {
                        $item->dep_id = (int)$paramsHandle['department'];
                    }

                    if (isset($paramsHandle['tz']) && is_numeric($paramsHandle['tz'])) {
                        $timezone_name = timezone_name_from_abbr(null, (int)$paramsHandle['tz'] * 3600, true);
                        if ($timezone_name !== false) {
                            $item->visitor_tz = $timezone_name;
                        }
                    } elseif (isset($paramsHandle['tz']) && erLhcoreClassChatValidator::isValidTimezoneId2($paramsHandle['tz'])){
                        $item->visitor_tz = $paramsHandle['tz'];
                    }

                    self::detectLocation($item);

                    // Cleanup database then new user comes
                    erLhcoreClassChatCleanup::cleanupOnlineUsers();

                    $item->store_chat = true;

                    $newVisitor = true;
                }
            } else {
                erLhcoreClassChatCleanup::cleanupOnlineUsers();
                return false;
            }

            if (strlen($item->vid) <= 20) {
                $item->vid = bin2hex(random_bytes(16));
            }

            $ip = isset($paramsHandle['ip']) ? $paramsHandle['ip'] : erLhcoreClassIPDetect::getIP();
            
            if ($item->ip != $ip || $detectLocation == true) {
                $item->ip = $ip;
                self::detectLocation($item);
                $item->store_chat = true;
            }
            
            if (isset($_POST['onattr']) && !empty($_POST['onattr']) && $item->online_attr != $_POST['onattr']) {
                if (isset($paramsHandle['rest_api']) && $paramsHandle['rest_api'] === true) {
                    $item->online_attr = $_POST['onattr'];
                    $item->store_chat = true;
                } else {
                    $decodedOnAttr = json_decode($_POST['onattr'], true);
                    if (is_array($decodedOnAttr)) {
                        if (isset($decodedOnAttr['username']) && !erLhcoreClassChatValidator::isVisitorNickAllowed((int)$item->dep_id)) {
                            unset($decodedOnAttr['username']);
                        }
                        $encodedOnAttr = json_encode($decodedOnAttr);
                        if ($item->online_attr != $encodedOnAttr) {
                            $item->online_attr = $encodedOnAttr;
                            $item->store_chat = true;
                        }
                    }
                }
            }
            	
            if (isset($paramsHandle['pages_count']) && $paramsHandle['pages_count'] == true) {
                $item->pages_count++;
                $item->tt_pages_count++;
                $item->store_chat = true;

                if (!isset($onlineAttr)) {
                    $onlineAttr = array();
                }

                $visitorNickAllowed = (isset($paramsHandle['rest_api']) && $paramsHandle['rest_api'] === true) || erLhcoreClassChatValidator::isVisitorNickAllowed((int)$item->dep_id);

                if (isset($_GET['onattr']) && is_array($_GET['onattr']) && !(empty($_GET['onattr']))) {
                    $onlineAttr = $_GET['onattr'];
                    if ($visitorNickAllowed === false && isset($onlineAttr['username'])) {
                        unset($onlineAttr['username']);
                    }
                }

                if ($item->has_message_from_operator == true) {
                    $item->invitation_seen_count++;
                }

                if (isset($_GET['jsvar']) && is_array($_GET['jsvar']) && !(empty($_GET['jsvar']))) {
                    foreach (erLhAbstractModelChatVariable::getList(array('customfilter' => array('dep_id = 0 OR dep_id = ' . (int)$item->dep_id))) as $jsVar) {
                        if (isset($_GET['jsvar'][$jsVar->id]) && !empty($_GET['jsvar'][$jsVar->id])) {

                            $val = $_GET['jsvar'][$jsVar->id];
                            if ($jsVar->type == 0) {
                                $val = (string)$val;
                            } elseif ($jsVar->type == 1) {
                                $val = (int)$val;
                            } elseif ($jsVar->type == 2) {
                                $val = (float)$val;
                            }
                            $onlineAttr[$jsVar->var_identifier] =  array('h' => false, 'identifier' => $jsVar->var_identifier, 'key' => $jsVar->var_name, 'value' => $val);
                        }
                    }
                }

                /*
                 * Parse standard passed arguments
                 * */
                if (isset($_GET['name']) && is_array($_GET['name']) && ! empty ( $_GET['name'] )) {
                    $valuesArray = array ();

                    if (isset($_GET['value']) && is_array($_GET['value']) && ! empty ( $_GET['value'] )) {
                       $valuesArray = $_GET['value'];
                    }

                    foreach ( $_GET['name'] as $key => $name_item ) {

                        $valueStore = isset($valuesArray[$key]) ? trim($valuesArray[$key]) : '';

                        if (isset($_GET['encattr'][$key]) && $_GET['encattr'][$key] == 't' && $valueStore != '') {
                            try {
                                $chat = new stdClass();
                                $chat->dep_id = $item->dep_id;
                                $valueStore = erLhcoreClassChatValidator::decryptAdditionalField($valueStore, $chat);
                            } catch (Exception $e) {
                                $valueStore = $e->getMessage();
                            }
                        }

                        $onlineAttr[$name_item] = array (
                            'key' => $name_item,
                            'value' => $valueStore,
                            'h' => (isset($_GET['type'][$key]) && $_GET['type'][$key] == 'hidden' ? true : false),
                        );
                    }
                }

                if (isset($_GET['prefill']) && is_array($_GET['prefill'])) {
                    foreach ($_GET['prefill'] as $key => $value) {
                        if ($key === 'username' && $visitorNickAllowed === false) {
                            continue;
                        }
                        $onlineAttr[$key] = $value;
                    }
                }

                if (isset($paramsHandle['tag']) && $paramsHandle['tag'] != '') {
                    $onlineAttr['tag'] = array('h' => false, 'identifier' => 'tag', 'key' => 'Tags', 'value' => implode(',',array_unique(explode(',',$paramsHandle['tag']))));
                }

                if ($newVisitor === true) {
                    $location = erLhcoreClassChatValidator::sanitizeUrl(isset($_POST['l']) ? (string)$_POST['l'] : (isset($_GET['l']) ? rawurldecode($_GET['l']) : ''));
                    $onlineAttr['init'] = 'NEW_VID: ' . $item->vid . (!empty($onlineAttr) ? ' | ' . json_encode($onlineAttr) : '') . ($location != '' ? ' | ' . $location : '');
                }

                if (!empty($onlineAttr)) {
                    $item->online_attr = json_encode($onlineAttr);
                }

                if (isset($paramsHandle['tz']) && is_numeric($paramsHandle['tz']) && $item->visitor_tz == '') {
                    $timezone_name = timezone_name_from_abbr(null, (int)$paramsHandle['tz'] * 3600, true);
                    if ($timezone_name !== false) {
                        $item->visitor_tz = $timezone_name;
                    }
                } elseif (isset($paramsHandle['tz']) && $item->visitor_tz == '' && erLhcoreClassChatValidator::isValidTimezoneId2($paramsHandle['tz'])) {
                    $item->visitor_tz = $paramsHandle['tz'];
                }

                // Hide invitation message after n times if required
                if ($item->has_message_from_operator == true && $item->invitation !== false && $item->invitation->hide_after_ntimes > 0 && $item->invitation_seen_count > $item->invitation->hide_after_ntimes) {
                    $item->message_seen = 1;
                    $item->message_seen_ts = time();
                    $item->invitation_seen_count = 0;
                    $item->operator_message = '';

                    if (isset($item->invitation->design_data_array['do_not_show_session']) && $item->invitation->design_data_array['do_not_show_session'] == true) {
                        $onlineAttrSystem = $item->online_attr_system_array;
                        if (!isset($onlineAttrSystem['session_inv'])) {
                            $onlineAttrSystem['session_inv'] = [];
                        }
                        if (!in_array($item->invitation_id,$onlineAttrSystem['session_inv'])) {
                            $onlineAttrSystem['session_inv'][] = $item->invitation_id;
                            $item->online_attr_system = json_encode($onlineAttrSystem);
                            $item->online_attr_system_array = $onlineAttrSystem;
                        }
                    }

                    $item->invitation_id = 0;
                }
            }

            $logPageView = false;
            $locationPrevious = '';

            // Update variables only if it's not JS to check for operator message
            if (!isset($paramsHandle['check_message_operator']) || (isset($paramsHandle['pages_count']) && $paramsHandle['pages_count'] == true)) {
                $item->user_agent = isset($_POST['ua']) ? $_POST['ua'] : (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '');
                $location = isset($_POST['l']) ? $_POST['l'] : (isset($_GET['l']) ? rawurldecode($_GET['l']) : ($item->current_page == '' ? self::getReferer() : null));
                $locationPrevious = $item->current_page;
                if ($location !== null) {
                    $item->current_page = erLhcoreClassChatValidator::sanitizeUrl($location);
                }
                $item->page_title = isset($_POST['dt']) ? $_POST['dt'] : (isset($_GET['dt']) ? substr((string)rawurldecode($_GET['dt']),0,250) : $item->page_title);
                $item->last_visit = time();
                $item->store_chat = true;
                $logPageView = true;

                if ($item->device_type == 0) {
                    $detect = new Mobile_Detect;
                    $item->device_type = ($detect->isMobile() ? ($detect->isTablet() ? 3 : 2) : 1);
                }

                // URL Changed and our invitation is no longer relevant
                if ($item->invitation !== false &&
                    isset($item->invitation->design_data_array['page_based_inv']) &&
                    $item->invitation->design_data_array['page_based_inv'] == true &&
                    $item->invitation->url_present != ''
                ) {
                    $urlOptions = explode(',',$item->invitation->url_present);
                    $currentPage = ltrim($item->current_page,'/');
                    $validURL = false;

                    if ($item->invitation->url_present != '*') {
                        foreach ($urlOptions as $urlOption) {
                            if (substr($urlOption,-1) == '*') {
                                if (strpos($currentPage,rtrim($urlOption,'*')) === 0) {
                                    $validURL = true;
                                }
                            } elseif ($currentPage == $urlOption) {
                                $validURL = true;
                            }
                        }
                    } elseif ($locationPrevious === $item->current_page) {
                        $validURL = true;
                    }

                    if ($validURL === false) {
                        if (
                            $item->has_message_from_operator == true ||
                            ($item->message_seen == 1 && isset($item->invitation->design_data_array['show_next_inv']) && $item->invitation->design_data_array['show_next_inv'] == true)
                        ) {
                            $onlineAttrSystem = $item->online_attr_system_array;

                            if ($item->message_seen == 1 && isset($item->invitation->design_data_array['do_not_show_session']) && $item->invitation->design_data_array['do_not_show_session'] == true) {
                                if (!isset($onlineAttrSystem['session_inv'])) {
                                    $onlineAttrSystem['session_inv'] = [];
                                }
                                if (!in_array($item->invitation_id,$onlineAttrSystem['session_inv'])) {
                                    $onlineAttrSystem['session_inv'][] = $item->invitation_id;
                                    $item->online_attr_system = json_encode($onlineAttrSystem);
                                    $item->online_attr_system_array = $onlineAttrSystem;
                                }
                            }

                            $item->operator_message = '';
                            $item->message_seen = 0;
                            $item->message_seen_ts = 0;
                            $item->invitation_id = 0;

                            if (isset($onlineAttrSystem['qinv'])) {
                                unset($onlineAttrSystem['qinv']);
                                $item->online_attr_system = json_encode($onlineAttrSystem);
                                $item->online_attr_system_array = $onlineAttrSystem;
                            }
                        }
                    }
                }
            }

            if (isset($paramsHandle['tag']) && $paramsHandle['tag'] != '') {
                $paramsHandle['tag'] = implode(',',array_unique(explode(',',$paramsHandle['tag'])));
                // Special tags format can force always to be shown
                if (strpos($paramsHandle['tag'],'__reset') !== false) {
                    $paramsHandle['tag'] = str_replace('__reset','',$paramsHandle['tag']);
                    if ($item->operator_message != '' || $item->message_seen == 1) {
                        $item->operator_message = '';
                        $item->message_seen = 0;

                        if (!isset($onlineAttrSystem)) {
                            $onlineAttrSystem = $item->online_attr_system_array;
                        }

                        $updateAttributes = ['message_seen','operator_message'];

                        if (isset($onlineAttrSystem['qinv'])) {
                            unset($onlineAttrSystem['qinv']);
                            $item->online_attr_system = json_encode($onlineAttrSystem);
                            $item->online_attr_system_array = $onlineAttrSystem;
                            $updateAttributes[] = 'online_attr_system';
                        }

                        $item->updateThis(['update' => $updateAttributes]);
                    }
                }
            }

            if ((!isset($paramsHandle['wopen']) || $paramsHandle['wopen'] == 0) && $item->operator_message == '' && isset($paramsHandle['pro_active_invite']) && $paramsHandle['pro_active_invite'] == 1 && isset($paramsHandle['pro_active_limitation']) && ($paramsHandle['pro_active_limitation'] == -1 || erLhcoreClassChat::getPendingChatsCountPublic($item->dep_id > 0 ? $item->dep_id : false) <= $paramsHandle['pro_active_limitation'])) {
                $errors = array();

                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.before_proactive_triggered', array('ou' => & $item, 'errors' => & $errors));
                if (empty($errors)) {
                    //Process pro active chat invitation if this visitor matches any rules
                    if ($item->id == null) { $item->saveThis(); }
                    erLhAbstractModelProactiveChatInvitation::processProActiveInvitation($item, array('tag' => isset($paramsHandle['tag']) ? $paramsHandle['tag'] : ''));
                }
            }

            $activityChanged = false;
            if (isset($paramsHandle['uactiv'])) {
                $activityChanged = $item->user_active != (int)$paramsHandle['uactiv'] && $newVisitor == false;
                $item->user_active = (int)$paramsHandle['uactiv'];
            }

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.before_store_chat',
                array('returning_visitor' => $returningVisitor, 'new_visitor' => $newVisitor, 'log_page_view' => $logPageView, 'activity_changed' => $activityChanged, 'online_user' => $item, 'errors' => array()));

            // Save only then we have to, in general only then page view appears
            if ($item->store_chat == true) {
                $item->last_check_time = time();
                $item->saveThis();

                if ($newVisitor == true) {
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.created', array('tpl' => (isset($paramsHandle['tpl']) ? $paramsHandle['tpl'] : false), 'ou' => & $item));
                } elseif ($logPageView == true) {
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.pageview_logged', array('url_changed' => ($locationPrevious !== $item->current_page), 'tpl' => (isset($paramsHandle['tpl']) ? $paramsHandle['tpl'] : false), 'ou' => & $item));
                }

                if ($activityChanged == true && $item->chat_id > 0) {
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.data_changed_chat', array('chat_id' => $item->chat_id));
                }
            }

            erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.handle_request', array('new_visitor' => $newVisitor, 'returning_visitor' => $returningVisitor, 'online_user' => $item, 'params' => $paramsHandle));

            return $item;
        } else {
            // throw new Exception('Invalid HTTP_USER_AGENT!');
            // Stop execution on google bot
            exit;
        }

    }

    public function beforeSave()
    {
        if ($this->first_visit == 0) {
            $this->first_visit = time();
        }

        if ($this->last_visit == 0) {
            $this->last_visit = time();
        }
    }

    public $id = null;
    public $ip = '';
    public $vid = '';
    public $current_page = '';
    public $user_agent = '';
    public $chat_id = 0;
    public $last_visit = 0;
    public $first_visit = 0;
    public $user_country_name = '';
    public $user_country_code = '';
    public $operator_message = '';
    public $identifier = '';
    public $operator_user_id = 0;
    public $operator_user_proactive = '';
    public $message_seen = 0;
    public $message_seen_ts = 0;
    public $pages_count = 0;
    public $tt_pages_count = 0;
    public $lat = 0;
    public $lon = 0;
    public $invitation_id = 0;
    public $city = '';
    public $time_on_site = 0;
    public $tt_time_on_site = 0;
    public $referrer = '';
    public $page_title = '';
    public $total_visits = 0;
    public $invitation_count = 0;
    public $requires_email = 0;
    public $requires_username = 0;
    public $dep_id = 0;
    public $invitation_seen_count = 0;
    public $screenshot_id = 0;
    public $operation = '';
    public $operation_chat = '';
    public $online_attr = '';
    public $online_attr_system = '';
    public $visitor_tz = '';
    public $notes = '';
    public $requires_phone = 0;
    public $last_check_time = 0;
    public $user_active = 0;
    public $conversion_id = 0;
    public $device_type = 0;
    public $chat_time = 0;
    public $last_visit_prev = 0;

    public $has_nick = false;

    // 0 - do not reopen
    // 1 - reopen chat
    public $reopen_chat = 0;

    public $inject_html = array();

    // Logical attributes
    public $store_chat = false;

    // Invitation assigned
    public $invitation_assigned = false;

}

?>