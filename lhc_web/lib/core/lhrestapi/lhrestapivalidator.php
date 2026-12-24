<?php

class erLhcoreClassRestAPIHandler
{
    public static function executeRequest(erLhAbstractModelRestAPIKeyRemote $apiKey, $function, $params = array(), $uparams = array(), $method = 'GET', $manualAppend = '')
    {
        $ch = curl_init();
        $headers = array('Accept' => 'application/json');

        $uparamsArg = '';

        if (!empty($uparams) && is_array($uparams)) {
            $parts = array();
            foreach ($uparams as $param => $value) {
                $parts[] = '/('.$param .')/'.$value;
            }
            $uparamsArg = implode('', $parts);

        }

        $requestArgs = ($method == 'GET') ? '?' .http_build_query($params) : '';

        if ($method == 'POST') {
            curl_setopt($ch,CURLOPT_POST,1);
            curl_setopt($ch,CURLOPT_POSTFIELDS,$params);
        }

        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_USERPWD, $apiKey->username . ':' . $apiKey->api_key);
        curl_setopt($ch, CURLOPT_URL, $apiKey->host . $function . $manualAppend . $uparamsArg . $requestArgs);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_USERAGENT,'Mozilla/5.0 (Windows; U; Windows NT 5.1; en-US; rv:1.8.1.13) Gecko/20080311 Firefox/2.0.0.13');
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT , 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        @curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $content = curl_exec($ch);

        return $content;
    }
    
    public static function getHeaders()
    {
        if (! function_exists('getallheaders')) {
            if (! is_array($_SERVER)) {
                return array();
            }
            
            $headers = array();
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) == 'HTTP_') {
                    $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
                }
            }
            
            return $headers;
        } else {
            return getallheaders();
        }
    }

    public static function getRequestMethod()
    {
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] != '') {
            return $_SERVER['REQUEST_METHOD'];
        }

        return false;
    }

    public static function setHeaders($content = 'Content-Type: application/json', $origin = "*")
    {
        header('Access-Control-Allow-Origin: '. $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept, API-Key, Authorization');
        header($content);
        self::setOptionHeaders();
    }

    public static function setOptionHeaders(){
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {

            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']))
                // may also be using PUT, PATCH, HEAD etc
                header("Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE");

            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']))
                header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");

            header("Access-Control-Max-Age: 1728000");

            exit(0);
        }
    }

    public static function validateRequest()
    {
        self::setHeaders();

        $headers = self::getHeaders();

        $authorization = isset($headers['Authorization']) ? $headers['Authorization'] : (isset($headers['authorization']) ? $headers['authorization'] : (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) ? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] : null));

        if ($authorization !== null) {

            $dataAuthorisation = explode(' ', trim($authorization), 2);

            if (count($dataAuthorisation) != 2 || trim($dataAuthorisation[1]) === '') {
                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
            }

            $dataAuthorisation[1] = trim($dataAuthorisation[1]);

            $apiData = explode(':', (string)base64_decode($dataAuthorisation[1]),2);

            $authorised = false;
            $user = null;

            if (strtolower($dataAuthorisation[0]) == 'bearer') {

                $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('rest_api.validate_bearer_request', array(
                    'headers' => $headers,
                ));

                if ($handler === false) {
                    if (class_exists('\LiveHelperChatExtension\ssoprovider\providers\erLhcoreClassOAuthHelper')) {

                        $result = \LiveHelperChatExtension\ssoprovider\providers\erLhcoreClassOAuthHelper::validateBearer($dataAuthorisation[1]);

                        $user = erLhcoreClassModelUser::fetch((int)$result['user_id']);

                        if (!($user instanceof erLhcoreClassModelUser) || $user->disabled == 1) {
                            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
                        }

                        $apiKey = new erLhAbstractModelRestAPIKey();
                        $apiKey->user_id = $user->id;
                        $apiKey->active = 1;
                        $apiKey->user = $user;
                        $handler = [];
                        $handler['api_key'] = $apiKey;

                        // User based authentication, IP restrictions are applied below
                        $authorised = true;

                    } else {
                        throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Bearer authorization failed!'));
                    }
                }
            } else {
                if (count($apiData) != 2) {
                    throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
                }

                // There is no current workflow in progress
                $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('rest_api.validate_request', array(
                    'headers' => $headers,
                ));
            }

            if ($handler !== false) {
                $apiKey = $handler['api_key'];
            } else {
                $apiKey = erLhAbstractModelRestAPIKey::findOne(array(
                    'enable_sql_cache' => true,
                    'filter' => array(
                        'active' => 1,
                        'api_key' => $apiData[1]
                    )
                ));
            }

            if (!($apiKey instanceof erLhAbstractModelRestAPIKey)) {

                $disabledByUser = erConfigClassLhConfig::getInstance()->getSetting('site', 'disable_rest_api_by_user',false);

                // Rest API disabled by username and only by Rest API key's can be used
                if ($disabledByUser === true){
                    throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Authorization failed!'));
                }

                // Blocked IP is refused before the password is checked
                $throttleSecondsLeft = erLhcoreClassModelUserLogin::getThrottleSecondsLeft();
                if ($throttleSecondsLeft > 0) {
                    header('Retry-After: ' . $throttleSecondsLeft);
                    throw new Exception(erLhcoreClassModelUserLogin::getThrottleMessage($throttleSecondsLeft));
                }

                $user = erLhcoreClassModelUser::findOne(array('filter' => array('username' => $apiData[0])));

                if (!($user instanceof erLhcoreClassModelUser)) {
                    $user = erLhcoreClassModelUser::findOne(array('filter' => array('email' => $apiData[0])));
                }

                $passwordValid = ($user instanceof erLhcoreClassModelUser)
                    ? password_verify($apiData[1], $user->password)
                    : (password_verify($apiData[1], '$2y$10$TSJv59MKTA7CjWa2EdecfOwsw9omyl1IHMfCLD8x9VuPaFpO4V4m2') && false);

                if (!($user instanceof erLhcoreClassModelUser) || !$passwordValid) {

                    erLhcoreClassModelUserLogin::logFailedLogin($user, erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Failed login. API'));

                    throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
                } else {
                    // Same accounts can not use a password in the back office login
                    if (!erLhcoreClassUserUtils::isPasswordLoginAllowed($user)) {
                        throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
                    }

                    if (!$user->hasAccessTo('lhrestapi','use_direct_logins')){
                        throw new Exception(htmlspecialchars_decode(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'You do not have permission to use REST API directly. "lhrestapi", "use_direct_logins" is missing!')));
                    } else {
                        $authorised = true;
                    }
                }
            }

            if ($authorised === false && $apiKey->user->username != $apiData[0]) {
                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
            }

            $requestUser = $user instanceof erLhcoreClassModelUser ? $user : $apiKey->user;

            // Disabled account can not be used, no matter how it was authorised
            if (!($requestUser instanceof erLhcoreClassModelUser) || $requestUser->disabled == 1) {
                throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
            }

            if ($user instanceof erLhcoreClassModelUser){

                // User based authentication has to respect the same IP restrictions as a regular back office login
                if (erLhcoreClassUserUtils::isLoginIpAllowed() == false) {
                    throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization failed!'));
                }

                self::$apiKey = new erLhAbstractModelRestAPIKey();
                self::$apiKey->user = $user;
            } else {

                if ($apiKey->ip_restrictions != '' && !erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(),explode(',',$apiKey->ip_restrictions))) {
                    throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Rest API IP restrictions applies! '). erLhcoreClassIPDetect::getIP());
                }

                // API Key
                self::$apiKey = $apiKey;
            }

            if (isset($_GET['update_activity'])) {
                erLhcoreClassUserDep::updateLastActivityByUser(self::$apiKey->user->id, time());
            }

        } else {
            throw new Exception(erTranslationClassLhTranslation::getInstance()->getTranslation('lhrestapi/validation', 'Authorization header is missing!'));
        }

        return true;
    }

    public static function formatFilter($validAttributes)
    {
        $definition = array();
        
        foreach ($validAttributes as $attributeType => $attributes) {
            foreach ($attributes as $userAttribute => $definitionField) {
                $definition[$userAttribute] = $definitionField['validator'];
            }
        }
        
        $form = new ezcInputForm(INPUT_GET, $definition);
        $filter = array();
        
        foreach ($validAttributes as $attributeType => $attributes) {
            foreach ($attributes as $userAttribute => $definitionField) {
                if ($form->hasValidData($userAttribute)) {
                    if ($definitionField['type'] == 'filter') {
                        $filter['filter'][$definitionField['field']] = $form->$userAttribute;
                    } else if ($definitionField['type'] == 'filtergt') {
                        $filter['filtergt'][$definitionField['field']] = $form->$userAttribute;
                    } elseif ($definitionField['type'] == 'general') {
                        $filter[$definitionField['field']] = $form->$userAttribute;
                    }
                }
            }
        }
        
        $filter['limit'] = isset($filter['limit']) ? $filter['limit'] : 20;
        $filter['offset'] = isset($filter['offset']) ? $filter['offset'] : 0;
        $filter['smart_select'] = true;
        
        return $filter;
    }

    public static function validateCampaignConversionList()
    {
        $validAttributes = array(
            'int' => array(
                'department_id' => array(
                    'type' => 'filter',
                    'field' => 'department_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'campaign_id' => array(
                    'type' => 'filter',
                    'field' => 'campaign_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'invitation_id' => array(
                    'type' => 'filter',
                    'field' => 'invitation_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'chat_id' => array(
                    'type' => 'filter',
                    'field' => 'chat_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'ctime' => array(
                    'type' => 'filtergt',
                    'field' => 'ctime',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'con_time' => array(
                    'type' => 'filtergt',
                    'field' => 'con_time',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'id' => array(
                    'type' => 'filtergt',
                    'field' => 'id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'limit' => array(
                    'type' => 'general',
                    'field' => 'limit',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'offset' => array(
                    'type' => 'general',
                    'field' => 'offset',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                )
            )
        );

        $filter = self::formatFilter($validAttributes);

        if (isset($_GET['invitation_status']) && $_GET['invitation_status'] != '') {
            $statusLiteral = explode(',',$_GET['invitation_status']);
            $statusMap = array(
                'send' => erLhAbstractModelProactiveChatCampaignConversion::INV_SEND,
                'shown' => erLhAbstractModelProactiveChatCampaignConversion::INV_SHOWN,
                'seen' => erLhAbstractModelProactiveChatCampaignConversion::INV_SEEN,
                'chat_started' => erLhAbstractModelProactiveChatCampaignConversion::INV_CHAT_STARTED
            );

            $statuses = array();
            foreach ($statusLiteral as $item){
                if (isset($statusMap[$item])){
                    $statuses[] = $statusMap[$item];
                }
            }

            if (!empty($statuses)) {
                $filter['filterin']['invitation_status'] = $statuses;
            }
        }
        // 0 - PC, 1 - mobile, 2 - tablet
        if (isset($_GET['device_type']) && $_GET['device_type'] != '') {
            $statusLiteral = explode(',',$_GET['device_type']);
            $statusMap = array(
                'pc' => 0,
                'mobile' => 1,
                'tablet' => 2,
            );

            $statuses = array();
            foreach ($statusLiteral as $item){
                if (isset($statusMap[$item])){
                    $statuses[] = $statusMap[$item];
                }
            }

            if (!empty($statuses)) {
                $filter['filterin']['device_type'] = $statuses;
            }
        }

        if (isset($_GET['invitation_type']) && $_GET['invitation_type'] != '') {
            $statusLiteral = $_GET['invitation_type'];
            $statusMap = array(
                'operator' => 2,
                'system' => 1,
            );

            if (isset($statusMap[$statusLiteral])){
                $filter['filter']['invitation_type'] = $statusMap[$statusLiteral];
            }
        }

        $filter['sort'] = 'id ' . ((isset($_GET['sort']) && $_GET['sort'] == 'desc') ? 'DESC' : 'ASC');

        // Same as in chat/onlineusers, visitors of not assigned departments are visible only with a permission
        $userDepartments = self::hasAccessTo('lhchat', 'sees_all_online_visitors') ? true : erLhcoreClassUserDep::parseUserDepartmetnsForFilter(self::getUserId(), self::getUser()->cache_version);

        if ($userDepartments !== true) {
            $filter['filterin']['department_id'] = $userDepartments;
        }

        // Get chats list
        $campaignsConversions = erLhAbstractModelProactiveChatCampaignConversion::getList($filter);

        // Get chats count
        $chatsCount = erLhAbstractModelProactiveChatCampaignConversion::getCount($filter);

        if (isset($_GET['include_invitation']) && $_GET['include_invitation'] == 'true') {
            erLhcoreClassChat::prefillObjects($campaignsConversions,array(
                array(
                    'invitation_id',
                    'invitation',
                    'erLhAbstractModelProactiveChatInvitation::getList'
                ),
            ));
        }

        if (isset($_GET['include_invitation']) && $_GET['include_invitation'] == 'true') {
            erLhcoreClassChat::prefillObjects($campaignsConversions,array(
                array(
                    'invitation_id',
                    'invitation',
                    'erLhAbstractModelProactiveChatInvitation::getList'
                ),
            ));
        }

        if (isset($_GET['include_onlinevisitor']) && $_GET['include_onlinevisitor'] == 'true') {
            erLhcoreClassChat::prefillObjects($campaignsConversions,array(
                array(
                    'vid_id',
                    'vid',
                    'erLhcoreClassModelChatOnlineUser::getList'
                ),
            ));

            // Visitor could be moved to another department after conversion was recorded
            if ($userDepartments !== true) {
                foreach ($campaignsConversions as $campaignsConversion) {
                    if (isset($campaignsConversion->vid) && is_object($campaignsConversion->vid) && !in_array($campaignsConversion->vid->dep_id, $userDepartments)) {
                        unset($campaignsConversion->vid);
                    }
                }
            }
        }

        if (isset($_GET['include_department']) && $_GET['include_department'] == 'true') {
            erLhcoreClassChat::prefillObjects($campaignsConversions,array(
                array(
                    'department_id',
                    'department',
                    'erLhcoreClassModelDepartament::getList'
                ),
            ));
        }

        // Chats list
        return array(
            'list' => array_values($campaignsConversions),
            'list_count' => $chatsCount,
            'error' => false
        );
    }

    /**
     * @param array $params `check_list_permissions` - apply `list_all_chats`, `list_my_chats` and
     * `list_pending_chats` permissions same way as back office chats list does
     * `table_name` - table the filter is used for, extensions use it for their own tables
     */
    public static function getChatListFilter($params = array())
    {
        $validAttributes = array(
            'int' => array(
                'departament_id' => array(
                    'type' => 'filter',
                    'field' => 'dep_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'user_id' => array(
                    'type' => 'filter',
                    'field' => 'user_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'online_user_id' => array(
                    'type' => 'filter',
                    'field' => 'online_user_id',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'phone' => array(
                    'type' => 'filter',
                    'field' => 'phone',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw')
                ),
                'email' => array(
                    'type' => 'filter',
                    'field' => 'email',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw')
                ),
                'nick' => array(
                    'type' => 'filter',
                    'field' => 'nick',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw')
                ),
                'status' => array(
                    'type' => 'filter',
                    'field' => 'status',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'limit' => array(
                    'type' => 'general',
                    'field' => 'limit',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                ),
                'offset' => array(
                    'type' => 'general',
                    'field' => 'offset',
                    'validator' => new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array(
                        'min_range' => 1
                    ))
                )
            )
        );

        $filter = self::formatFilter($validAttributes);

        if (isset($_GET['filtergt']['id']) && is_numeric($_GET['filtergt']['id'])) {
            $filter['filtergt']['id'] = (int)$_GET['filtergt']['id'];
        }

        if (isset($_GET['departament_ids']) && !empty($_GET['departament_ids'])) {
            $idDep = explode(',',$_GET['departament_ids']);
            erLhcoreClassChat::validateFilterIn($idDep);
            if (!empty($idDep)){
                $filter['filterin']['dep_id'] = $idDep;
            }
        }

        if (isset($_GET['user_ids']) && !empty($_GET['user_ids'])) {
            $uidDep = explode(',',$_GET['user_ids']);
            erLhcoreClassChat::validateFilterIn($uidDep);
            if (!empty($uidDep)){
                $filter['filterin']['user_id'] = $uidDep;
            }
        }

        if (isset($_GET['status_ids']) && !empty($_GET['status_ids'])) {
            $statusIds = explode(',',$_GET['status_ids']);
            erLhcoreClassChat::validateFilterIn($statusIds);
            if (!empty($statusIds)){
                $filter['filterin']['status'] = $statusIds;
            }
        }

        if (isset($_GET['vid']) && !empty($_GET['vid'])) {
            $onlineUser = erLhcoreClassModelChatOnlineUser::fetchByVid($_GET['vid']);
            if ($onlineUser instanceof erLhcoreClassModelChatOnlineUser) {
                $filter['filter']['online_user_id'] = $onlineUser->id;
            } else {
                $filter['filter']['online_user_id'] = -1;
            }
        }

        if (isset($_GET['departament_groups_ids'])) {
            $idDep = explode(',',$_GET['departament_groups_ids']);
            erLhcoreClassChat::validateFilterIn($idDep);
            if (!empty($idDep)){
                $groups = erLhcoreClassModelDepartamentGroup::getList(array('filterin' => array('id' => $idDep)));
                foreach ($groups as $group) {
                    $depIds = $group->departments_ids;
                    if (!empty($depIds)) {
                        if (isset($filter['filterin']['dep_id'])) {
                            $filter['filterin']['dep_id'] = array_merge($filter['filterin']['dep_id'], $depIds);
                        } else {
                            $filter['filterin']['dep_id'] = $depIds;
                        }
                    }
                }
            }
        }

        if (isset($_GET['bot_ids'])) {
            $botIds = explode(',',$_GET['bot_ids']);
            erLhcoreClassChat::validateFilterIn($botIds);
            if (!empty($botIds)) {
                $filter['filterin']['gbot_id'] = $botIds;
            }
        }

        if (isset($_GET['identifier'])) {
            $identifiers = $_GET['identifier'];
            \erLhcoreClassChat::validateFilterInString($identifiers);
            if (!empty($identifiers)) {
                $departments = \erLhcoreClassModelDepartament::getList(['filterin' => ['identifier' => $identifiers]]);
                if (!empty($departments)){
                    $filter['filterin']['dep_id'] = array_keys($departments);
                } else {
                    $filter['filter']['id'] = -1;
                }
            }
        }

        if (isset($_GET['id_gt']) && is_numeric($_GET['id_gt'])) {
            $filter['filtergt']['id'] = (int)$_GET['id_gt'];
        }

        if (isset($_GET['time_gt']) && is_numeric($_GET['time_gt'])) {
            $filter['filtergt']['time'] = (int)$_GET['time_gt'];
        }

        if (isset($_GET['time_lt']) && is_numeric($_GET['time_lt'])) {
            $filter['filterlt']['time'] = (int)$_GET['time_lt'];
        }

        if (isset($_GET['delay']) && is_numeric($_GET['delay'])) {
            $filter['filterlte']['time'] = time()-(int)$_GET['delay'];
        }

        if (isset($_GET['last_user_msg_time_gt']) && is_numeric($_GET['last_user_msg_time_gt'])) {
            $filter['filtergt']['last_user_msg_time'] = (int)$_GET['last_user_msg_time_gt'];
        }

        if (isset($_GET['has_operator']) && $_GET['has_operator'] == 'true') {
            $filter['filtergt']['user_id'] = 0;
        } elseif (isset($_GET['has_operator']) && $_GET['has_operator'] == 'false') {
            $filter['filter']['user_id'] = 0;
        }

        if (isset($_GET['had_bot']) && $_GET['had_bot'] == 'true') {
            $filter['filtergt']['gbot_id'] = 0;
        } elseif (isset($_GET['had_bot']) && $_GET['had_bot'] == 'false') {
            $filter['filter']['gbot_id'] = 0;
        }

        $groupFields = array();

        if (isset($_GET['group_by_nick']) && $_GET['group_by_nick'] == 'true') {
            $groupFields[] = '`nick`';
        }

        if (isset($_GET['group_by_phone']) && $_GET['group_by_phone'] == 'true') {
            $groupFields[] = '`phone`';
        }

        if (isset($_GET['group_by_email']) && $_GET['group_by_email'] == 'true') {
            $groupFields[] = '`email`';
        }

        if (!empty($groupFields)) {
            $filter['group'] = implode(', ', $groupFields);
        }

        if (isset($params['check_list_permissions']) && $params['check_list_permissions'] === true) {
            $limitation = erLhcoreClassChat::getDepartmentLimitation('lh_chat', array('rest_api' => true, 'user' => self::getUser(), 'check_list_permissions' => true));
        } else {
            $limitation = self::getLimitation(isset($params['table_name']) ? $params['table_name'] : 'lh_chat');
        }

        if ($limitation === false) {
            // Does not have any assigned department or permission to list chats
            $filter['customfilter'][] = '1 = -1';
        } elseif ($limitation !== true) {
            $filter['customfilter'][] = $limitation;
        }

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('restapi.chats_filter', array('filter' => & $filter));

        return $filter;
    }

    public static function validateChatListCount()
    {
        $filter = self::getChatListFilter(array('check_list_permissions' => true));

        if (isset($filter['limit'])) {
            unset($filter['limit']);
        }

        // Get chats count
        $chatsCount = erLhcoreClassModelChat::getCount($filter);

        // Chats list
        return array(
            'list_count' => $chatsCount,
            'error' => false
        );
    }
    /**
     * Chat's list
     */
    public static function validateChatList()
    {

        $filter = self::getChatListFilter(array('check_list_permissions' => true));
        
        // Get chats list
        $chats = erLhcoreClassModelChat::getList($filter);
        
        // Get chats count
        $chatsCount = erLhcoreClassModelChat::getCount($filter);

        // Allow extensions append custom field
        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.restapi_chats',array('list' => & $chats));

        // Listed chat is not always the one operator can open
        $chatsToRead = isset($_GET['include_messages']) && $_GET['include_messages'] == 'true' ? array_filter($chats, function ($chat) { return self::hasAccessToRead($chat); }) : array();

        if (!empty($chatsToRead)) {
            $messages = erLhcoreClassModelmsg::getList(array('limit' => 100000,'sort' => 'id ASC','filterin' => array('chat_id' => array_keys($chatsToRead))));
            foreach ($messages as $message) {
                if (!is_array($chats[$message->chat_id]->messages)) {
                    $chats[$message->chat_id]->messages = array();
                }

                if (isset($_GET['meta_parse']) && ($_GET['meta_parse'] == 'true' && $_GET['meta_parse'] == '1') && $message->msg == '') {
                    $metaMessage = $message->meta_msg_array;
                    if (is_array($metaMessage) && isset($metaMessage['content']) && is_array($metaMessage['content'])) {
                        if (isset($metaMessage['content']['text_conditional']['full_op'])) {
                            $message->msg = trim(preg_replace('/\[button_action=not_insult\](.*)\[\/button_action\]/is','',$metaMessage['content']['text_conditional']['full_op']));
                            unset($message->meta_msg_array);
                        }
                    }
                }

                $chats[$message->chat_id]->messages[] = $message;
            }
        }

         if (isset($_GET['include_survey']) && $_GET['include_survey'] == 'true' && !empty($chats)) {
             $filledSurveys = erLhAbstractModelSurveyItem::getList(array('limit' => 100000,'sort' => 'id ASC','filterin' => array('chat_id' => array_keys($chats))));
             foreach ($filledSurveys as $filledSurvey) {
                 $chats[$filledSurvey->chat_id]->survey = $filledSurvey;
             }
         }

        $prefillFields = array();

        if (isset($_GET['prefill_fields'])){
            $prefillFields = explode(',',str_replace(' ','',$_GET['prefill_fields']));
        }

        $ignoreFields = array();
        if (isset($_GET['ignore_fields'])){
            $ignoreFields = explode(',',str_replace(' ','',$_GET['ignore_fields']));
        }

        // Option to have department_groups attribute listed in response
        if (isset($_GET['department_groups']) && $_GET['department_groups'] == 'true') {
            $departments = array();
            foreach ($chats as $chat) {
                $departments[] = $chat->dep_id;
            }

            $departments = array_unique($departments);

            $depMembersItems = array();

            if (!empty($departments)) {
                $depMembers = erLhcoreClassModelDepartamentGroupMember::getList(array('filterin' => array('dep_id' => $departments)));
                foreach ($depMembers as $depMember) {
                    $depMembersItems[$depMember->dep_id][] = $depMember->dep_group_id;
                }
            }

            foreach ($chats as $index => $chat) {
                $chats[$index]->department_groups = isset($depMembersItems[$chat->dep_id]) ? $depMembersItems[$chat->dep_id] : array();
            }
        }

        if (isset($_GET['include_department']) && $_GET['include_department'] == 'true') {
            erLhcoreClassChat::prefillObjects($chats,array(
                array(
                    'dep_id',
                    'department',
                    'erLhcoreClassModelDepartament::getList'
                ),
            ));
        }

        if (in_array('link',$prefillFields)) {
            foreach ($chats as $index => $chat) {
                $chats[$index]->link = erLhcoreClassSystem::getHost() . erLhcoreClassDesign::baseurl('user/login').'/(r)/'.rawurlencode(base64_encode('chat/single/'.$chat->id));
            }
        }

        if (!empty($chats) && in_array('subject',$prefillFields)) {
            $assignedSubjects = erLhAbstractModelSubjectChat::getList(['sort' => 'id ASC', 'limit' => false,'filterin' => ['chat_id' => array_keys($chats)]]);
            foreach ($assignedSubjects as $chatSubject) {
                if (!isset($chats[$chatSubject->chat_id]->subjects)){
                    $chats[$chatSubject->chat_id]->subject = [];
                }
                $chats[$chatSubject->chat_id]->subject[] = $chatSubject->subject;
            }
        }

        if (!empty($chats) && in_array('messages_statistic',$prefillFields)) {
            foreach ($chats as $index => $chat) {
                $messages_statistic = [];
                erLhcoreClassChatExport::messagesStatistic($messages_statistic, $chat);
                $chats[$index]->messages_statistic = [
                    'total_messages' => ($messages_statistic[0] == 'None' ? null : (float)$messages_statistic[0]),
                    'visitor_messages' =>  ($messages_statistic[1] == 'None' ? null : (float)$messages_statistic[1]),
                    'bot_messages' =>  ($messages_statistic[2] == 'None' ? null : (float)$messages_statistic[2]),
                    'operator_messages' =>  ($messages_statistic[3] == 'None' ? null : (float)$messages_statistic[3]),
                    'system_messages' =>  ($messages_statistic[4] == 'None' ? null : (float)$messages_statistic[4]),
                    'visitor_messages_to_bot' =>  ($messages_statistic[5] == 'None' ? null : (float)$messages_statistic[5]),
                    'visitor_messages_to_operator' =>  ($messages_statistic[6] == 'None' ? null : (float)$messages_statistic[6]),
                    'max_agent_response_time' =>  ($messages_statistic[7] == 'None' ? null : (float)$messages_statistic[7]),
                    'max_bot_response_time' =>  ($messages_statistic[8] == 'None' ? null : (float)$messages_statistic[8]),
                    'avg_agent_response_time' => ($messages_statistic[9] == 'None' ? null : (float)$messages_statistic[9]),
                    'avg_bot_response_time' => ($messages_statistic[10] == 'None' ? null : (float)$messages_statistic[10]),
                    'first_agent_response_time' => ($messages_statistic[11] == 'None' ? null : (float)$messages_statistic[11]),
                    'first_bot_response_time' => ($messages_statistic[12] == 'None' ? null : (float)$messages_statistic[12]),
                    'wait_time_till_first_operator_msg' => ($messages_statistic[13] == 'None' ? null : (float)$messages_statistic[13]),
                ];
            }
        }

        if (!empty($chats) && in_array('chat_actions',$prefillFields)) {
            $chatActions = erLhcoreClassModelChatAction::getList(['sort' => 'id ASC', 'limit' => false,'filterin' => ['chat_id' => array_keys($chats)]]);
            foreach ($chatActions as $chatAction) {
                if (!isset($chats[$chatAction->chat_id]->chat_actions)){
                    $chats[$chatAction->chat_id]->chat_actions = [];
                }
                $chatAction->body_array;
                $chats[$chatAction->chat_id]->chat_actions[] = $chatAction;
            }
        }

        if (!empty($prefillFields) || !empty($ignoreFields)) {
            erLhcoreClassChat::prefillGetAttributes($chats, $prefillFields, $ignoreFields, array('clean_ignore' => true, 'do_not_clean' => true));
        }

        return array(
            'filter' => $filter,
            'list' => array_values($chats),
            'list_count' => $chatsCount,
            'error' => false
        );
    }

    public static function getLimitation($tableName = 'lh_chat')
    {
        if (self::$apiKey->user->all_departments == 0) {
            $userDepartaments = erLhcoreClassUserDep::getUserDepartaments(self::$apiKey->user->id, self::$apiKey->user->cache_version);
            
            if (count($userDepartaments) == 0)
                return false;
            
            $LimitationDepartament = '(' . $tableName . '.dep_id IN (' . implode(',', $userDepartaments) . '))';
            
            return $LimitationDepartament;
        }
        
        return true;
    }

    /**
     * Same rules as in erLhcoreClassChat::hasAccessToRead
     *
     * @param erLhcoreClassModelChat $chat
     * 
     * @return boolean
     */
    public static function hasAccessToRead(erLhcoreClassModelChat $chat)
    {
        if ($chat->status == erLhcoreClassModelChat::STATUS_CLOSED_CHAT && !self::hasAccessTo('lhchat','allowopenclosedchats')) {
            return false;
        }

        if ( self::$apiKey->user->all_departments == 0 ) {
      
            if ($chat->user_id == self::$apiKey->user->id) return true;
    
            $userDepartaments = erLhcoreClassUserDep::getUserDepartaments(self::$apiKey->user->id, self::$apiKey->user->cache_version);
    
            if (count($userDepartaments) == 0) return false;
                
            if (in_array($chat->dep_id,$userDepartaments)) {
                                   
                if (self::hasAccessTo('lhchat','allowopenremotechat') == true || $chat->status == erLhcoreClassModelChat::STATUS_OPERATORS_CHAT){
                    return true;
                } elseif ($chat->user_id == 0 || $chat->user_id == self::$apiKey->user->id) {
                    return true;
                }
    
                return false;
            }
    
            return false;
        }

        // All departments are assigned, but chat belongs to another operator
        if ($chat->user_id != 0 && $chat->user_id != self::$apiKey->user->id && !self::hasAccessTo('lhchat','allowopenremotechat')) {
            return false;
        }

        return true;
    }

    public static function hasAccessToWrite($chat)
    {
        $dep = erLhcoreClassUserDep::getUserReadDepartments(self::$apiKey->user->id, self::$apiKey->user->cache_version);
        return !in_array($chat->dep_id, $dep);
    }

    /**
     * Can API user write a message to this chat. Same rules as in chat/addmsgadmin
     */
    public static function hasAccessToWriteMessage(erLhcoreClassModelChat $chat)
    {
        return self::hasAccessToRead($chat) && self::hasAccessToWrite($chat) && (
            $chat->status == erLhcoreClassModelChat::STATUS_OPERATORS_CHAT ||
            $chat->user_id == 0 ||
            $chat->user_id == self::getUserId() ||
            self::hasAccessTo('lhchat', 'writeremotechat')
        );
    }

    /**
     * Can API user change chat status. Access to the chat itself has to be checked separately.
     *
     * Back office requires `canchangechatstatus` to set any status, but a chat can be closed (chat/closechatadmin)
     * and accepted (chat/adminchat, chat/addmsgadmin) without it.
     */
    public static function canChangeChatStatus(erLhcoreClassModelChat $chat, $status)
    {
        if ($status == erLhcoreClassModelChat::STATUS_CLOSED_CHAT) {
            return $chat->status == erLhcoreClassModelChat::STATUS_CLOSED_CHAT || $chat->user_id == self::getUserId() || self::hasAccessTo('lhchat', 'allowcloseremote');
        }

        if (self::hasAccessTo('lhchat', 'canchangechatstatus')) {
            return true;
        }

        if ($status == erLhcoreClassModelChat::STATUS_ACTIVE_CHAT) {
            if ($chat->status == erLhcoreClassModelChat::STATUS_PENDING_CHAT) {
                return $chat->user_id == self::getUserId() || self::hasAccessTo('lhchat', 'open_all') || ($chat->user_id == 0 && self::hasAccessTo('lhchat', 'open_unassigned_chat'));
            }

            return in_array($chat->status, array(erLhcoreClassModelChat::STATUS_ACTIVE_CHAT, erLhcoreClassModelChat::STATUS_BOT_CHAT));
        }

        return false;
    }

    public static function getChatStatusPermissionError($status)
    {
        if ($status == erLhcoreClassModelChat::STATUS_CLOSED_CHAT) {
            return 'You do not have permission to close this chat. `lhchat`, `allowcloseremote` is required or you have to be an owner of the chat.';
        }

        return 'You do not have permission to change the chat status. `lhchat`, `canchangechatstatus` is required.';
    }

    /**
     * Can API user access a file. Same rules as in \LiveHelperChat\Helpers\Chat\File::hasAccessToFile
     */
    public static function hasAccessToFile(erLhcoreClassModelChatFile $file, $write = false)
    {
        if ($file->chat_id > 0) {
            $chat = erLhcoreClassModelChat::fetch((int)$file->chat_id);
            return $chat instanceof erLhcoreClassModelChat && self::hasAccessToRead($chat) && ($write === false || self::hasAccessToWrite($chat));
        }

        if ($file->online_user_id > 0) {
            return self::hasAccessToOnlineVisitorFiles((int)$file->online_user_id, $write) ?? (self::getUser()->all_departments == 1 || $file->user_id == self::getUserId());
        }

        return $write === false || self::getUser()->all_departments == 1 || $file->user_id == self::getUserId() || self::hasAccessTo('lhfile', 'file_list');
    }

    /**
     * @return bool|null null - online visitor does not exist anymore
     */
    public static function hasAccessToOnlineVisitorFiles($onlineUserId, $write = false)
    {
        $onlineUser = erLhcoreClassModelChatOnlineUser::fetch($onlineUserId);

        if (!($onlineUser instanceof erLhcoreClassModelChatOnlineUser)) {
            return null;
        }

        // Permissions of API user, there is no logged in operator
        $currentUser = new class {
            public $cache_version;
            public function __construct() { $this->cache_version = erLhcoreClassRestAPIHandler::getUser()->cache_version; }
            public function getUserID() { return erLhcoreClassRestAPIHandler::getUserId(); }
            public function hasAccessTo($module, $function) { return erLhcoreClassRestAPIHandler::hasAccessTo($module, $function); }
        };

        return \LiveHelperChat\Helpers\Chat\OnlineUser::hasAccessToOnlineVisitor($onlineUser, array('current_user' => $currentUser, 'write' => $write));
    }

    /**
     * Can API user assign a record (e.g. survey item) to this department.
     * Same rules as writing to a chat of that department: department has to be assigned
     * (unless user has all departments) and not be read only.
     */
    public static function hasAccessToWriteDepartment($depId)
    {
        $depId = (int)$depId;

        if (self::$apiKey->user->all_departments == 0) {
            $userDepartaments = erLhcoreClassUserDep::getUserDepartaments(self::$apiKey->user->id, self::$apiKey->user->cache_version);
            if (!in_array($depId, $userDepartaments)) {
                return false;
            }
        }

        return !in_array($depId, erLhcoreClassUserDep::getUserReadDepartments(self::$apiKey->user->id, self::$apiKey->user->cache_version));
    }

    /**
     * Departments API user can manage (read/edit/delete). Mirrors lhdepartment web UI.
     *
     * @return true|array true - all departments, otherwise list of department id's ([-1] if none assigned)
     */
    public static function getManageableDepartments()
    {
        if (self::hasAccessTo('lhdepartment', 'manageall') === true) {
            return true;
        }

        return erLhcoreClassUserDep::parseUserDepartmetnsForFilter(self::$apiKey->user->id, self::$apiKey->user->cache_version);
    }

    public static function hasAccessToDepartment($depId)
    {
        $departments = self::getManageableDepartments();
        return $departments === true || in_array((int)$depId, $departments);
    }

    public static function hasAccessTo($module, $functions, $returnLimitation = false)
    {
        $AccessArray = erLhcoreClassRole::accessArrayByUserID( self::$apiKey->user->id );

        return self::hasAccessToByAccessArray($AccessArray, $module, $functions, $returnLimitation);
    }

    /**
     * Must stay in sync with erLhcoreClassUser::hasAccessTo so REST API and web UI
     * apply identical rules, including `ex_perm` (exclude permission) entries.
     */
    public static function hasAccessToByAccessArray($AccessArray, $module, $functions, $returnLimitation = false)
    {
        // Was permission granted directly to the module function
        $explicitGranted = false;
        if (is_string($module)) {
            if (is_string($functions)) {
                $explicitGranted = isset($AccessArray[$module][$functions]);
            } elseif (is_array($functions) && !empty($functions)) {
                $explicitGranted = true;
                foreach ($functions as $function) {
                    if (!isset($AccessArray[$module][$function])) {
                        $explicitGranted = false;
                        break;
                    }
                }
            }
        }

        // Explicit permission overrides any exclude permission
        if ($explicitGranted == false && is_string($module) && (
                (is_string($functions) && isset($AccessArray['ex_perm'][$module][$functions])) ||
                (is_array($functions) && !empty($functions) && isset($AccessArray['ex_perm'][$module][$functions[0]]))
            )
        ) {
            return false;
        }

        // Global rights
        if ((isset($AccessArray['*']['*']) || isset($AccessArray[$module]['*'])) && ($returnLimitation === false || is_array($functions) || !isset($AccessArray[$module][$functions])))
        {
            if ($returnLimitation === false) {
                return true;
            } elseif (isset($AccessArray[$module]['*']) && !is_bool($AccessArray[$module]['*'])) {
                return $AccessArray[$module]['*'];
            } elseif (isset($AccessArray['*']['*']) && !is_bool($AccessArray['*']['*'])) {
                return $AccessArray['*']['*'];
            } else {
                return true;
            }
        }

        // Provided rights have to be set
        if (is_array($functions) && count($functions) > 1)
        {
            foreach ($functions as $function)
            {
                // Missing one of provided right
                if (!isset($AccessArray[$module][$function])) return false;
            }

        } else {

            if (is_array($functions) && empty($functions)) {
                return true;
            }

            $functions = is_array($functions) ? $functions[0] : $functions;
            if (!isset($AccessArray[$module][$functions])) {
                return false;
            } elseif (isset($AccessArray[$module][$functions]) && $returnLimitation === true && !is_bool($AccessArray[$module][$functions])) {
                return $AccessArray[$module][$functions];
            }
        }

        return true;
    }

    public static function getUserId()
    {
        return self::$apiKey->user->id;
    }

    public static function getUser()
    {
        return self::$apiKey->user;
    }

    /*
     * Departaments
     */
    public static function validateDepartaments()
    {
        $filter = array();

        $userDepartments = self::getManageableDepartments();
        if ($userDepartments !== true) {
            $filter['filterin']['id'] = $userDepartments;
        }

        $departaments = erLhcoreClassModelDepartament::getList($filter);
        $departamentsCount = erLhcoreClassModelDepartament::getCount($filter);
        
        // Chats list
        return array(
            'list' => array_values($departaments),
            'list_count' => $departamentsCount,
            'error' => false
        );
    }

    /**
     * php array to xml conversion even for nested data
     *
     * @link http://stackoverflow.com/q/14136714/367456
     * @see http://stackoverflow.com/a/14143759/367456 for description
     * @author hakre <http://hakre.wordpress.com/credits>
     */
    public static function formatXML($data)
    {
        $createArrayImporter = function (SimpleXMLElement $subject) {
            $add = function (SimpleXMLElement $subject, $key, $value) use (&$add) {
                
                $addChildCdata = function ($name, $value, & $parent) {
                    $new_child = $parent->addChild($name);
                
                    if ($new_child !== NULL) {
                        $node = dom_import_simplexml($new_child);
                        $no   = $node->ownerDocument;
                        $node->appendChild($no->createCDATASection($value));
                    }
                
                    return $new_child;
                };
                
                $hasKey    = is_string($key);
                $isString  = is_string($value) || is_numeric($value);
                $isArray   = is_array($value);
                $isIndexed = $isArray && count($value) > 1 && array_keys($value) === range(0, count($value) - 1);
                $isKeyed   = $isArray && count($value) && !$isIndexed;
                switch (true) {
                    case $isString && $hasKey:
                                                
                        if (is_numeric($value) || empty($value)) {
                            return $subject->addChild($key, $value);
                        } else {
                            return $addChildCdata($key, $value, $subject);
                        }
                        
                    case $isIndexed && $hasKey:
                        foreach ($value as $oneof_value) {
                            $add($subject, $key, $oneof_value);
                        }
                        return $subject->$key;
                    case $isKeyed && $hasKey:
                        $subject = $subject->addChild($key);
                        // fall-through intended
                    case $isKeyed:
                        foreach ($value as $oneof_key => $oneof_value) {
                            $add($subject, $oneof_key, $oneof_value);
                        }
                        return true;
                    default:
                        //trigger_error('Unknown Nodetype ' . $key .print_r($value, 1));
                }
            };
            return function (Array $array) use ($subject, $add) {
                $add($subject, null, $array);
                return $subject;
            };
        };
        
        $xml      = new SimpleXMLElement('<root/>');
        $importer = $createArrayImporter($xml);
        
        $SimpleXML = $importer($data);
        
        $dom                     = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput       = true;
        $dom->loadXML($SimpleXML->asXML());
        
        return $dom->saveXML();
    }
    
    /**
     *
     * @param array $data            
     */
    public static function outputResponse($data, $format = null, $options = 0)
    {
        $data = self::sanitizeOutput($data);

        if ((isset($_GET['format']) && $_GET['format'] == 'xml') || $format === 'xml') {
           echo self::formatXML(json_decode(json_encode($data),true));
        } else {
        
            $json = json_encode($data, $options);
            
            // Only plain JavaScript identifiers are accepted as JSONP callback. Arbitrary callback
            // would turn this endpoint into a same origin script gadget and bypass CSP `script-src 'self'`
            if (isset($_GET['callback']) && is_string($_GET['callback']) && preg_match('/^[A-Za-z_$][A-Za-z0-9_$.]{0,63}$/', $_GET['callback'])) {
                header('Content-Type: application/javascript; charset=utf-8');
                header('X-Content-Type-Options: nosniff');
                echo '/**/' . $_GET['callback'] . '(' . $json . ')';
            } else {
                echo $json;
            }
        }
    }

    /**
     * Prepares data for the response, objects are cloned before they are changed.
     *
     * - removes credentials of related objects, any chat attribute can be requested with `attr` and `prefill_fields`
     * - hides visitor data API user would not see in the back office
     *
     * @param mixed $data
     * @param array $parents objects which are being processed, protects from recursion
     * @param erLhcoreClassModelChat|null $chat chat the data belongs to
     */
    public static function sanitizeOutput($data, $parents = array(), $chat = null)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                if (is_array($value) || is_object($value)) {
                    $data[$key] = self::sanitizeOutput($value, $parents, $chat);
                }
            }
            return $data;
        }

        if (!is_object($data) || $data instanceof JsonSerializable || $data instanceof UnitEnum || in_array($data, $parents, true)) {
            return $data;
        }

        $parents[] = $data;

        if ($data instanceof erLhcoreClassModelChat) {
            $chat = $data;
        }

        $changes = array();
        $remove = array();

        foreach (get_object_vars($data) as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $valueNew = self::sanitizeOutput($value, $parents, $chat);
                if ($valueNew !== $value) {
                    $changes[$key] = $valueNew;
                }
            }
        }

        if ($data instanceof erLhcoreClassModelUser) {
            $remove = array('password', 'session_id');
        } elseif ($data instanceof erLhcoreClassModelMailconvMailbox) {
            foreach (array('password', 'password_smtp') as $attr) {
                if (!empty($data->{$attr})) {
                    $changes[$attr] = 'REMOVED';
                }
            }
        } elseif ($data instanceof erLhcoreClassModelChatIncomingWebhook) {
            $remove = array('identifier', 'configuration', 'conditions_array', 'attributes', 'incoming_url', 'incoming_dynamic_array');
        } elseif (self::$apiKey !== null && $data instanceof erLhcoreClassModelChat) {
            foreach (array('email', 'phone') as $attr) {
                if (!empty($data->{$attr})) {
                    $changes[$attr] = self::maskChatAttribute($attr, $data->{$attr});
                }
            }
        } elseif (self::$apiKey !== null && $data instanceof erLhcoreClassModelmsg && $data->user_id == 0 && self::hideSensitiveInformation()) {
            $changes['msg'] = \LiveHelperChat\Models\LHCAbstract\ChatMessagesGhosting::maskMessage((string)$data->msg, array('dep_id' => $chat !== null ? $chat->dep_id : 0));
        }

        $remove = array_filter($remove, function ($attr) use ($data) {
            return isset($data->{$attr});
        });

        if (empty($changes) && empty($remove)) {
            return $data;
        }

        $data = clone $data;

        foreach ($changes as $key => $value) {
            $data->{$key} = $value;
        }

        foreach ($remove as $attr) {
            unset($data->{$attr});
        }

        return $data;
    }

    /**
     * Visitor e-mail or phone the way API user would see it in the back office
     */
    public static function maskChatAttribute($attr, $value)
    {
        if ($attr == 'email') {
            if (!self::hasAccessTo('lhchat', 'chat_see_email')) {
                return '';
            }
            return self::hasAccessTo('lhchat', 'chat_see_unhidden_email') ? $value : \LiveHelperChat\Helpers\Anonymizer::maskEmail($value);
        }

        return self::hasAccessTo('lhchat', 'use_unhidden_phone') ? $value : \LiveHelperChat\Helpers\Anonymizer::maskPhone($value);
    }

    /**
     * Visitor messages has to be masked for API user
     */
    public static function hideSensitiveInformation()
    {
        return (int)erLhcoreClassModelChatConfig::fetch('guardrails_enabled')->current_value == 1 && !self::hasAccessTo('lhchat', 'see_sensitive_information');
    }

    public static function importMessages($chat, $messages) {
        foreach ($messages as $message) {
            $msg = new erLhcoreClassModelmsg();
            $msg->msg = isset($message['msg']) ? $message['msg'] : '';
            $msg->meta_msg = isset($message['meta_msg']) ? $message['meta_msg'] : '';
            $msg->time = isset($message['time']) ? $message['time'] : time();
            $msg->chat_id = $chat->id;
            $msg->user_id = isset($message['user_id']) ? $message['user_id'] : 0;
            $msg->name_support = isset($message['name_support']) ? $message['name_support'] : '';
            $msg->saveThis();

            $chat->last_msg_id = $msg->id;
            if ($msg->user_id == 0) {
                $chat->last_user_msg_time = $msg->time;
            } elseif ($msg->user_id == -2) {
                $chat->last_op_msg_time = $msg->time;
            }
        }
    }

    private static $apiKey = null;
}

?>
