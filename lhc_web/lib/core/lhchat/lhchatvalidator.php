<?php

/**
 * Class used for validator
 * */

class erLhcoreClassChatValidator {

    public static function isAllowedWidgetOrigin($origin, $validDomains)
    {
        if (trim((string)$validDomains) === '') {
            return true;
        }

        if (!is_string($origin) || !preg_match('/^https?:\/\/(?:\[[a-f0-9:.]+\]|[a-z0-9.-]+)(?::[0-9]{1,5})?$/i', $origin)) {
            return false;
        }

        $host = parse_url($origin, PHP_URL_HOST);
        if ($host === false || $host === null || parse_url($origin) === false) {
            return false;
        }

        foreach (explode(',', $validDomains) as $domain) {
            $domain = trim($domain);
            if ($domain !== '' && strcasecmp(rtrim($host, '.'), rtrim($domain, '.')) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolves the request origin for widget endpoints.
     *
     * Same-origin GET requests do not carry an Origin header in most browsers, so
     * they are reconstructed from the request host using fetch metadata.
     * An empty string means the origin could not be determined and is rejected
     * whenever a domain list is configured.
     */
    public static function getWidgetOrigin()
    {
        if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== '') {
            return $_SERVER['HTTP_ORIGIN'];
        }

        if (isset($_SERVER['HTTP_SEC_FETCH_SITE'], $_SERVER['HTTP_HOST']) && $_SERVER['HTTP_SEC_FETCH_SITE'] === 'same-origin') {
            return 'http://' . $_SERVER['HTTP_HOST'];
        }

        return '';
    }

    private static $doNotTrackUrl = null;

    /**
     * Endpoints reading a JSON payload (submitonline, submitoffline) set it from the payload.
     * Pass null to fall back to the request `dnt` argument again.
     */
    public static function setDoNotTrackUrl($status)
    {
        self::$doNotTrackUrl = $status === null ? null : (bool)$status;
    }

    /**
     * Embed option `do_not_track_url`. Widget sends `dnt=1`; only the page address (no query string,
     * hash or ;path parameters) of the visited page / referrer is stored. See trackedUrl().
     */
    public static function isDoNotTrackUrl()
    {
        if (self::$doNotTrackUrl !== null) {
            return self::$doNotTrackUrl;
        }

        foreach (array($_GET, $_POST) as $source) {
            if (isset($source['dnt']) && is_scalar($source['dnt']) && in_array(strtolower((string)$source['dnt']), array('1', 'true'), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rejects any URL that uses a scheme other than http/https.
     * Relative and protocol-relative URLs (which have no scheme) are allowed through.
     * Prevents javascript:, data:, vbscript: etc. from being rendered into a link.
     */
    /**
     * URL as it may be stored for an online visitor / chat (current page, referrer, page views).
     * With do_not_track_url only the page address is kept: query string, hash and ;path parameters
     * (where session tokens and password reset keys travel) are dropped, also when URL-encoded.
     */
    public static function trackedUrl($url)
    {
        $url = self::sanitizeUrl($url);

        if ($url !== '' && self::isDoNotTrackUrl()) {
            $url = preg_split('/[?#;]|%3f|%23|%3b/i', $url, 2)[0];
        }

        return $url;
    }

    /**
     * do_not_track_url for free text (JS error messages, stack traces): every URL in it keeps
     * its page address only.
     */
    public static function trackedUrlsInText($text)
    {
        $text = (string)$text;

        if (!self::isDoNotTrackUrl()) {
            return $text;
        }

        // Keeps a trailing :line:column of stack frames
        return preg_replace('#(//[^\s?\#;"\'()<>]+)(?:[?\#;]|%3f|%23|%3b)[^\s"\'()<>]*?(:\d+(?::\d+)?)?(?=[\s"\'()<>]|$)#i', '$1$2', $text);
    }

    public static function sanitizeUrl($url)
    {
        $url = trim((string)$url);

        if ($url === '') {
            return '';
        }

        // Remove control characters and spaces browsers ignore within a scheme (e.g. "java\tscript:")
        $probe = preg_replace('/[\x00-\x20]+/', '', $url);

        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*):/', $probe, $matches)) {
            if (!in_array(strtolower($matches[1]), array('http', 'https'), true)) {
                return '';
            }
        }

        return $url;
    }

    /**
     * Strips system/operator-only [html] and [html_snippet] BBCode blocks and tags
     * from visitor-supplied text. Loops until stable so nested or split tags cannot
     * survive or reassemble across fields.
     */
    /**
     * Makes untrusted visitor supplied text safe to store as plain text.
     * Removes HTML tags, any left angle brackets and control characters.
     */
    public static function sanitizePlainText($text, $maxLength = null)
    {
        if (!is_string($text) || $text === '') {
            return $text;
        }

        $text = strip_tags($text);
        $text = str_replace(array('<', '>'), '', $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        if ($text === null) {
            return '';
        }

        if ($maxLength !== null) {
            $text = mb_substr($text, 0, $maxLength);
        }

        return trim($text);
    }

    /**
     * Recursively sanitizes keys and string values of untrusted visitor supplied attributes.
     */
    public static function sanitizePlainTextArray(array $data, $depth = 0)
    {
        if ($depth > 5) {
            return array();
        }

        $sanitized = array();

        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $key = self::sanitizePlainText($key, 100);
                if ($key === '') {
                    continue;
                }
            }

            if (is_array($value)) {
                $value = self::sanitizePlainTextArray($value, $depth + 1);
            } elseif (is_string($value)) {
                $value = self::sanitizePlainText($value);
            } elseif (!is_scalar($value) && $value !== null) {
                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    public static function stripHtmlBBCode($text)
    {
        if (!is_string($text) || $text === '' || stripos($text, 'html') === false) {
            return $text;
        }

        do {
            $previous = $text;
            do {
                $beforeBlock = $text;
                $replaced = preg_replace(
                    array('/\[html\](.*?)\[\/html\]/ims', '/\[html_snippet\](.*?)\[\/html_snippet\]/ims'),
                    '',
                    $text
                );
                if ($replaced === null) {
                    break;
                }
                $text = $replaced;
            } while ($text !== $beforeBlock);

            $text = str_ireplace(array('[html]', '[/html]', '[html_snippet]', '[/html_snippet]'), '', $text);
        } while ($text !== $previous);

        return $text;
    }

    /**
     * Checks whether text contains [html] or [html_snippet] BBCode tags (case-insensitive).
     */
    public static function hasHtmlBBCode($text)
    {
        if (!is_string($text) || $text === '' || stripos($text, 'html') === false) {
            return false;
        }

        return preg_match('/\[\/?html(?:_snippet)?\]/i', $text) === 1;
    }

    /**
     * Returns the HTTP referer only when it targets the same host as the current
     * request, otherwise falls back to the application base URL. Prevents open
     * redirects via a manipulated Referer header.
     */
    public static function getSafeReferer($fallback = null)
    {
        if ($fallback === null) {
            $fallback = erLhcoreClassDesign::baseurl('/');
        }

        if (!isset($_SERVER['HTTP_REFERER']) || $_SERVER['HTTP_REFERER'] === '') {
            return $fallback;
        }

        $referer = $_SERVER['HTTP_REFERER'];
        $refererHost = parse_url($referer, PHP_URL_HOST);

        // Relative/protocol-relative referer without a host cannot redirect off-site
        if ($refererHost === null) {
            return $referer;
        }

        $currentHost = isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : '';
        $refererHost = preg_replace('/:\d+$/', '', $refererHost);

        if ($currentHost !== '' && strcasecmp($currentHost, $refererHost) === 0) {
            return $referer;
        }

        return $fallback;
    }

    public static function validateChatModifyCore(& $chat)
    {
        $definition = array(
            'DepartmentID' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1)
            ),
            'unanswered_chat' => new ezcInputFormDefinitionElement(
                ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
            )
        );

        $form = new ezcInputForm( INPUT_POST, $definition );
        $Errors = array();

        $currentUser = erLhcoreClassUser::instance();

        if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
            $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Invalid CSRF token!');
        }

        if ($form->hasValidData( 'DepartmentID' ))
        {
            $chat->dep_id = $form->DepartmentID;
        }

        if ($form->hasValidData( 'unanswered_chat' ) && $form->unanswered_chat == 1) {
            $chat->unanswered_chat = 1;
        } else {
            $chat->unanswered_chat = 0;
        }

        return $Errors;
    }

	public static function validateChatModify(& $chat)
	{
		$definition = array(
				'Email' => new ezcInputFormDefinitionElement(
						ezcInputFormDefinitionElement::OPTIONAL, 'validate_email'
				),
				'UserNick' => new ezcInputFormDefinitionElement(
						ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
				),
				'UserPhone' => new ezcInputFormDefinitionElement(
						ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
				)
		);
		
		$form = new ezcInputForm( INPUT_POST, $definition );
		$Errors = array();
		
		$currentUser = erLhcoreClassUser::instance();
		
		if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
			$Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Invalid CSRF token!');
		}

        if (erLhcoreClassUser::instance()->hasAccessTo('lhchat','chat_see_email') && erLhcoreClassUser::instance()->hasAccessTo('lhchat','chat_see_unhidden_email'))
        {
            if ( !$form->hasValidData( 'Email' ) && $_POST['Email'] != '' ) {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter a valid email address');
            } elseif ($form->hasValidData( 'Email' )) {
                $chat->email = $form->Email;
            }
        }

		if ($form->hasValidData( 'UserNick' ) && $form->UserNick != '' && mb_strlen($form->UserNick) > 100)
		{
			$Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum 50 characters');
		}

        if (erLhcoreClassUser::instance()->hasAccessTo('lhchat','use_unhidden_phone'))
        {
            if ($form->hasValidData( 'UserPhone' )) {
                $chat->phone = $form->UserPhone;
            }
        }

		if ($form->hasValidData( 'UserNick' ))
		{
			$chat->nick = $form->UserNick;
		}
		
		return $Errors;
	}

    public static function getVisitorLocale() {
        // Detect user locale
        if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $parts = explode(';',$_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $languages = explode(',',$parts[0]);
            if (isset($languages[0])) {
                $partsLanguages = explode('-',$languages[0]);
                if (count($partsLanguages) >= 2) {
                    return substr($partsLanguages[0] . '-' . $partsLanguages[1],0,10);
                } else {
                    return substr($partsLanguages[0],0,10);
                }
            }
        }

        return null;
    }

    /**
     * Extract field name from admin field definition
     * Handles JSON-encoded multilingual field names
     * 
     * @param array $adminField The admin field configuration array
     * @return string The extracted field name
     */
    private static function extractFieldName($adminField)
    {
        $fieldName = $adminField['fieldname'];
        if (str_starts_with($adminField['fieldname'], '{')) {
            $names = json_decode($adminField['fieldname'], true);
            if (is_array($names)) {
                if (isset($names['default'])) {
                    $fieldName = $names['default'];
                } else {
                    $fieldName = 'Name not found!';
                }
            }
        }
        return $fieldName;
    }

    public static function isVisitorNickAllowed($depId = 0, $mode = null)
    {
        $startDataFields = null;

        if (is_numeric($depId) && (int)$depId > 0) {
            $startDataDepartment = erLhcoreClassModelChatStartSettings::findOne(array('customfilter' => array("((`dep_ids` != '' AND JSON_CONTAINS(`dep_ids`,'" . (int)$depId . "','$')) OR department_id = " . (int)$depId . ")")));
            if ($startDataDepartment instanceof erLhcoreClassModelChatStartSettings) {
                $startDataFields = $startDataDepartment->data_array;
            }
        }

        if ($startDataFields === null) {
            $startData = erLhcoreClassModelChatConfig::fetch('start_chat_data');
            $startDataFields = (array)$startData->data;
        }

        if ($mode === 'popup') {
            return !empty($startDataFields['name_visible_in_popup']);
        }

        if ($mode === 'widget') {
            return !empty($startDataFields['name_visible_in_page_widget']);
        }

        return !empty($startDataFields['name_visible_in_popup']) || !empty($startDataFields['name_visible_in_page_widget']);
    }

    /**
     * Custom form fields validation
     */
    public static function validateStartChat(& $inputForm, & $start_data_fields, & $chat, $additionalParams = array())
    {
        $validationFields = array();

        // Dynamic form field
        if ($inputForm->validate_start_chat == true) {

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['name_visible_in_popup']) && $start_data_fields['name_visible_in_popup'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_name_visible_in_popup']) && $start_data_fields['offline_name_visible_in_popup'] == true))) {
                $validationFields['Username'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['email_visible_in_popup']) && $start_data_fields['email_visible_in_popup'] == true && !isset($additionalParams['offline'])) ||
                    (isset($additionalParams['offline']) && isset($start_data_fields['offline_email_visible_in_popup']) && $start_data_fields['offline_email_visible_in_popup'] == true)
                )) {
                $validationFields['Email'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'validate_email' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['message_visible_in_popup']) && $start_data_fields['message_visible_in_popup'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_message_visible_in_popup']) && $start_data_fields['offline_message_visible_in_popup'] == true))) {
                $validationFields['Question'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['phone_visible_in_popup']) && $start_data_fields['phone_visible_in_popup'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_phone_visible_in_popup']) && $start_data_fields['offline_phone_visible_in_popup'] == true))) {
                $validationFields['Phone'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['tos_visible_in_popup']) && $start_data_fields['tos_visible_in_popup'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_tos_visible_in_popup']) && $start_data_fields['offline_tos_visible_in_popup'] == true))) {
                $validationFields['AcceptTOS'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'boolean' );
            }
            
        } else {
            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['name_visible_in_page_widget']) && $start_data_fields['name_visible_in_page_widget'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_name_visible_in_page_widget']) && $start_data_fields['offline_name_visible_in_page_widget'] == true))) {
                $validationFields['Username'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
            }

            if (
                (isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) ||
                (
                    (isset($start_data_fields['email_visible_in_page_widget']) && $start_data_fields['email_visible_in_page_widget'] == true && !isset($additionalParams['offline'])) ||
                    (isset($additionalParams['offline']) && isset($start_data_fields['offline_email_visible_in_page_widget']) && $start_data_fields['offline_email_visible_in_page_widget'] == true)
                )
            ) {
                $validationFields['Email'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'validate_email' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['message_visible_in_page_widget']) && $start_data_fields['message_visible_in_page_widget'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_message_visible_in_page_widget']) && $start_data_fields['offline_message_visible_in_page_widget'] == true))) {
                $validationFields['Question'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['phone_visible_in_page_widget']) && $start_data_fields['phone_visible_in_page_widget'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_phone_visible_in_page_widget']) && $start_data_fields['offline_phone_visible_in_page_widget'] == true))) {
                $validationFields['Phone'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw' );
            }

            if ((isset($additionalParams['collect_all']) && $additionalParams['collect_all'] == true) || ((isset($start_data_fields['tos_visible_in_page_widget']) && $start_data_fields['tos_visible_in_page_widget'] == true && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_tos_visible_in_page_widget']) && $start_data_fields['offline_tos_visible_in_page_widget'] == true))) {
            	$validationFields['AcceptTOS'] =  new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'boolean' );
            }
        }

        $validationFields['ProductID'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1));
        $validationFields['DepartamentID'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => -1));
        $validationFields['DepartmentIDDefined'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1),FILTER_REQUIRE_ARRAY);
        $validationFields['ProductIDDefined'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1),FILTER_REQUIRE_ARRAY);
        $validationFields['operator'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1));
        $validationFields['user_timezone'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw');
        $validationFields['HasProductID'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'boolean');
        $validationFields['vars_encrypted'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'boolean');
        $validationFields['keyUpStarted'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1));
        $validationFields['bot_id'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1));
        $validationFields['trigger_id'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1));
        $validationFields['tag'] = new ezcInputFormDefinitionElement(ezcInputFormDefinitionElement::OPTIONAL, 'string');

        $validationFields['name_items'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
        		null,
        		FILTER_REQUIRE_ARRAY
        );

        $validationFields['values_req'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'string',
        		null,
        		FILTER_REQUIRE_ARRAY
        );

        $validationFields['value_items'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
        		null,
        		FILTER_REQUIRE_ARRAY
        );

        $validationFields['value_types'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
        		null,
        		FILTER_REQUIRE_ARRAY
        );

        $validationFields['value_sizes'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
        		null,
        		FILTER_REQUIRE_ARRAY
        );

        $validationFields['value_show'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'string',
        		null,
        		FILTER_REQUIRE_ARRAY
        );

        $validationFields['hattr'] = new ezcInputFormDefinitionElement(
        		ezcInputFormDefinitionElement::OPTIONAL, 'string',
        		null,
        		FILTER_REQUIRE_ARRAY
        );
        
        $validationFields['encattr'] = new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string',
            null,
            FILTER_REQUIRE_ARRAY
        );

        $validationFields['jsvar'] = new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string',
            null,
            FILTER_REQUIRE_ARRAY
        );
        
        if (!isset($additionalParams['ignore_captcha']) || $additionalParams['ignore_captcha'] == false)
        {
            // Captcha stuff
            if (erLhcoreClassModelChatConfig::fetch('session_captcha')->current_value == 1) {
            	// Start session if required only
            	$currentUser = erLhcoreClassUser::instance();
            	$hashCaptcha = isset($_SESSION[erLhcoreClassIPDetect::getIP()]['form']) ? $_SESSION[erLhcoreClassIPDetect::getIP()]['form'] : null;
        		$nameField = 'captcha_'.$hashCaptcha;
            	$validationFields[$nameField] = new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'string' );
            } else {

                $captchaString = '';
                if (isset($_POST['tscaptcha'])) {
                    $captchaString = $_POST['tscaptcha'];
                } elseif (isset($additionalParams['payload_data']['tscaptcha'])) {
                    $captchaString = $additionalParams['payload_data']['tscaptcha'];
                }

    	        $nameField = 'captcha_'. hash('sha256', erLhcoreClassIPDetect::getFingerprint() . $captchaString . erConfigClassLhConfig::getInstance()->getSetting( 'site', 'secrethash' ));

    	        $validationFields[$nameField] = new ezcInputFormDefinitionElement( ezcInputFormDefinitionElement::OPTIONAL, 'string' );
            }
        }
        
        // Custom start chat fields
        $validationFields['value_items_admin'] = new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
            null,
            FILTER_REQUIRE_ARRAY
        );
        
        $validationFields['via_hidden'] = new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
            null,
            FILTER_REQUIRE_ARRAY
        );
        
        $validationFields['via_encrypted'] = new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw',
            null,
            FILTER_REQUIRE_ARRAY
        );

        if (isset($additionalParams['payload_data'])) {
            $form = new erLhcoreClassInputForm(INPUT_GET, $validationFields, null, $additionalParams['payload_data']);
        } else {
            $form = new ezcInputForm( INPUT_POST, $validationFields );
        }

        $Errors = array();

        /**
         * IP Ranges block
         * */
        $ignorable_ip = erLhcoreClassModelChatConfig::fetch('banned_ip_range')->current_value;
        
        if ( $ignorable_ip != '' && erLhcoreClassIPDetect::isIgnored(erLhcoreClassIPDetect::getIP(),explode(',',$ignorable_ip))) {
        	$Errors['blocked_user'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','At this moment you can contact us via email only. Sorry for the inconveniences.');
        }

        if ($form->hasValidData( 'trigger_id' )) {
        	$inputForm->trigger_id = $form->trigger_id;
        }

        if (!isset($additionalParams['ignore_captcha']) || $additionalParams['ignore_captcha'] == false)
        {
            if (erLhcoreClassModelChatConfig::fetch('session_captcha')->current_value == 1) {
            	$baseError = erTranslationClassLhTranslation::getInstance()->getTranslation("chat/startchat","Your request was not processed as expected - but don't worry it was not your fault. Please re-submit your request. If you experience the same issue you will need to contact us via other means.");
            	if ( !$form->hasValidData( $nameField ) || $form->$nameField == '') {
            		$Errors['captcha'] = $baseError . ' Security token is missing.';
            	} elseif ($form->$nameField < time() - 1800) {
            		$Errors['captcha'] = $baseError . ' Security token has expired.';
            	} elseif ($hashCaptcha != hash('sha256', erLhcoreClassIPDetect::getFingerprint() . $form->$nameField . erConfigClassLhConfig::getInstance()->getSetting( 'site', 'secrethash' ))) {
            		$Errors['captcha'] = $baseError . ' Security validation failed.';
            	}
            } else {
            	// Captcha validation
            	$baseError = erTranslationClassLhTranslation::getInstance()->getTranslation("chat/startchat","Your request was not processed as expected - but don't worry it was not your fault. Please re-submit your request. If you experience the same issue you will need to contact us via other means.");
            	if ( !$form->hasValidData( $nameField ) || $form->$nameField == '') {
            		$Errors['captcha'] = $baseError . ' Security token is missing. IP - ' . erLhcoreClassIPDetect::getIP();
            	} elseif ($form->$nameField < time() - 1800) {
            		$Errors['captcha'] = $baseError . ' Security token has expired.';
            	}
            }
        }

        if (isset($validationFields['Username'])) {
            $usernameValue = $form->hasValidData( 'Username' ) ? self::stripHtmlBBCode($form->Username) : '';
            if (
                ((!$form->hasValidData( 'Username' ) || $usernameValue == '') && ($start_data_fields['name_require_option'] == 'required' && !isset($additionalParams['offline']))) ||
                ((!$form->hasValidData( 'Username' ) || $usernameValue == '') && isset($additionalParams['offline']) && isset($start_data_fields['offline_name_require_option']) && $start_data_fields['offline_name_require_option'] == 'required' )
            )
            {
                if (!($inputForm->only_bot_online == 1 && isset($start_data_fields['name_hidden_bot']) && $start_data_fields['name_hidden_bot'] == true) && !isset($additionalParams['ignore_required'])) {
                    $Errors['username'] = $Errors['nick'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter your name');
                }

            } elseif ($form->hasValidData( 'Username' )) {
                $chat->nick = $inputForm->username = $usernameValue;
            }

            if ($form->hasValidData( 'Username' ) && $form->Username != '' && mb_strlen($form->Username) > 100 && !isset($additionalParams['ignore_required']))
            {
                $Errors['username'] = $Errors['nick'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum 100 characters');
            }
        }

        if ( isset($validationFields['Email']) ) {
            if ( (!$form->hasValidData( 'Email' ) && $start_data_fields['email_require_option'] == 'required' && !isset($additionalParams['offline'])) || (!$form->hasValidData( 'Email' ) && isset($additionalParams['offline']) && (!isset($start_data_fields['offline_email_require_option']) || $start_data_fields['offline_email_require_option'] == 'required'))) {

                if (!($inputForm->only_bot_online == 1 && isset($start_data_fields['email_hidden_bot']) && $start_data_fields['email_hidden_bot'] == true) && !isset($additionalParams['ignore_required'])) {
                    $Errors['email'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter a valid email address');
                }

            } elseif ( $form->hasValidData( 'Email' ) ) {
                $chat->email = $inputForm->email = $form->Email;
            } else {
                // Invalid e-mail submitted while the field is optional. Never persist the raw
                // value - it is later rendered into the operator's mailto: link. Keep it empty.
                $chat->email = $inputForm->email = '';
            }
        }

        // Validate question
        if (isset($validationFields['Question'])) {
            $questionValue = $form->hasValidData( 'Question' ) ? self::stripHtmlBBCode($form->Question) : '';
            if ( !$form->hasValidData('keyUpStarted') && (!$form->hasValidData( 'Question' ) || (trim($questionValue) == '' && (($start_data_fields['message_require_option'] == 'required' && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_message_require_option']) && $start_data_fields['offline_message_require_option'] == 'required'))))) {
                if (!($inputForm->only_bot_online == 1 && isset($start_data_fields['message_hidden_bot']) && $start_data_fields['message_hidden_bot'] == true) && (!isset($inputForm->trigger_id) || !is_numeric($inputForm->trigger_id)) && !isset($additionalParams['ignore_required']) && !isset($additionalParams['bpayload']['payload'])) {
                    $Errors['question'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter your message');
                }
            } elseif ($form->hasValidData( 'Question' )) {
                $inputForm->question = trim($questionValue);
            }

            if ($form->hasValidData( 'Question' ) && trim($form->Question) != '' && mb_strlen($form->Question) > (int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value && !isset($additionalParams['ignore_required']))
            {
                $Errors['question'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum').' '.(int)erLhcoreClassModelChatConfig::fetch('max_message_length')->current_value.' '.erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','characters for a message');
            }
        }
       
        if (isset($validationFields['AcceptTOS'])) {
        	if ( (!$form->hasValidData( 'AcceptTOS' ) || $form->AcceptTOS == false) && !isset($additionalParams['ignore_required'])) {
        		$Errors['accept_tos'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','You have to accept our Terms Of Service');
        	} else {
        		$inputForm->accept_tos = true;
        	}
        }

        // Validate phone
        if (isset($validationFields['Phone'])) {
            $phoneValue = $form->hasValidData( 'Phone' ) ? self::stripHtmlBBCode($form->Phone) : '';
            if (((!$form->hasValidData( 'Phone' ) || $phoneValue == '' || mb_strlen($phoneValue) < erLhcoreClassModelChatConfig::fetch('min_phone_length')->current_value) && ( ($start_data_fields['phone_require_option'] == 'required' && !isset($additionalParams['offline'])) || (isset($additionalParams['offline']) && isset($start_data_fields['offline_phone_require_option']) && $start_data_fields['offline_phone_require_option'] == 'required')))) {
                if (!($inputForm->only_bot_online == 1 && isset($start_data_fields['phone_hidden_bot']) && $start_data_fields['phone_hidden_bot'] == true) && !isset($additionalParams['ignore_required'])) {
                    $Errors['phone'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please enter your phone');
                }
            } elseif ($form->hasValidData( 'Phone' )) {
                $chat->phone = $inputForm->phone = $phoneValue;
            }

            if ($form->hasValidData( 'Phone' ) && $form->Phone != '' && mb_strlen($form->Phone) > 100 && !isset($additionalParams['ignore_required']))
            {
                $Errors['phone'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Maximum 100 characters for phone');
            }
        }
        
        if ($form->hasValidData( 'operator' ) && erLhcoreClassModelUser::getUserCount(array('filter' => array('id' => $form->operator, 'disabled' => 0))) > 0) {
        	$inputForm->operator = $chat->user_id = $form->operator;
            $chat->tslasign = time();
        }
        
        /**
         * File for offline form
         * */
        $inputForm->has_file = false;
        
        if (isset($additionalParams['offline']) && (
         				($inputForm->validate_start_chat == true && isset($start_data_fields['offline_file_visible_in_popup']) && $start_data_fields['offline_file_visible_in_popup'] == true) ||
         				($inputForm->validate_start_chat == false && isset($start_data_fields['offline_file_visible_in_page_widget']) && $start_data_fields['offline_file_visible_in_page_widget'] == true)
         		)) {
         		
         	$fileData = erLhcoreClassModelChatConfig::fetch('file_configuration');
         	$data = (array)$fileData->data;
         	
         	if (isset($_FILES['File']) && $_FILES['File']['error'] != 4) { // No file was provided
	         	if (isset($_FILES['File']) && erLhcoreClassSearchHandler::isFile('File','/\.('.$data['ft_us'].')$/i',$data['fs_max']*1024)){
	         		$inputForm->has_file = true;
	
	         		// Just extract file extension
	         		$fileNameAray = explode('.',$_FILES['File']['name']);
	         		end($fileNameAray);
	         		
	         		// Set attribute for futher
	         		$inputForm->file_extension = strtolower(current($fileNameAray));
	         		$inputForm->file_location = $_FILES['File']['tmp_name'];
	         		
	         	} elseif (isset($_FILES['File'])) {
	         		$Errors[] = erLhcoreClassSearchHandler::$lastError != '' ? erLhcoreClassSearchHandler::$lastError : erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Invalid file');
	         	}
         	}
         }

        if (!(isset($additionalParams['theme']) && $additionalParams['theme'] instanceof erLhAbstractModelWidgetTheme &&
            isset($additionalParams['theme']->bot_configuration_array['use_system_tz']) &&
            $additionalParams['theme']->bot_configuration_array['use_system_tz'] == true)) {
            if ($form->hasValidData( 'user_timezone' ) && is_numeric($form->user_timezone)) {
                $timezone_name = timezone_name_from_abbr('', (int)$form->user_timezone*3600, true);
                if ($timezone_name !== false) {
                    $chat->user_tz_identifier = $timezone_name;
                } else {
                    $chat->user_tz_identifier = '';
                }
            } else if ($form->hasValidData( 'user_timezone' ) && self::isValidTimezoneId2($form->user_timezone)) {
                $chat->user_tz_identifier = $form->user_timezone;
            }
        }

        if ($form->hasValidData( 'DepartmentIDDefined' )) {
        	$inputForm->departament_id_array = $form->DepartmentIDDefined;
        }

        if ($form->hasValidData( 'bot_id' )) {
        	$inputForm->bot_id = $form->bot_id;
        }

        if ($form->hasValidData( 'ProductIDDefined' )) {
        	$inputForm->product_id_array = $form->ProductIDDefined;
        }

        if ($form->hasValidData( 'HasProductID' ) && $form->HasProductID == true) {

            if ($form->hasValidData( 'ProductID' )) {

                $inputForm->product_id = $chat->product_id = $form->ProductID;

                try {
                    $product = erLhAbstractModelProduct::fetch($chat->product_id);
                    
                    if (erLhcoreClassModelChatConfig::fetch('product_show_departament')->current_value == 0) {
                        $chat->dep_id = $product->departament_id;
                    } else {
                        if ($form->hasValidData( 'DepartamentID' ) && erLhcoreClassModelDepartament::getCount(array('filter' => array('id' => $form->DepartamentID, 'disabled' => 0))) > 0) {
                            $chat->dep_id = $form->DepartamentID;
                        } else {
                            $Errors['department'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose department!');
                        }
                    }
                    
                } catch (Exception $e) {
                    $Errors['ProductID'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Could not find a product!');
                }

            } else {
                
                if (erLhcoreClassModelChatConfig::fetch('product_show_departament')->current_value == 1) {
                    
                    if ($form->hasValidData( 'DepartamentID' ) && erLhcoreClassModelDepartament::getCount(array('filter' => array('id' => $form->DepartamentID, 'disabled' => 0))) > 0) {
                        $chat->dep_id = $form->DepartamentID;
                    } elseif ($form->hasValidData( 'DepartamentID' ) && $form->DepartamentID == -1) {
                        $chat->dep_id == 0;

                        if (isset($additionalParams['theme']) && $additionalParams['theme'] !== false && $additionalParams['theme']->department_title != '') {
                            $Errors['department'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose').' '.htmlspecialchars($additionalParams['theme']->department_title).'!';
                        } else {
                            $Errors['department'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose department!');
                        }
                    
                    } elseif ($chat->dep_id == 0 || erLhcoreClassModelDepartament::getCount(array('filter' => array('id' => $chat->dep_id,'disabled' => 0))) == 0) {
                    
                        // Perhaps extension overrides default department?
                        $response = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.validate_department', array('input_form' => $inputForm));
                    
                        // There was no callbacks or file not found etc, we try to download from standard location
                        if ($response === false) {
                            $departments = erLhcoreClassModelDepartament::getList(array('sort' => 'hidden ASC, priority ASC', 'limit' => 1,'filter' => array('disabled' => 0)));

                            if (!empty($departments) ) {
                                $department = array_shift($departments);
                                $chat->dep_id = $department->id;
                            } else {
                                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Could not determine a default department!');
                            }
                        } else {
                            $chat->dep_id = $response['department_id'];
                        }
                    }
                    
                    // Is product required or not?
                    if ( $chat->dep_id > 0 ) {
                        try {
                            $dep = erLhcoreClassModelDepartament::fetch($chat->dep_id);
                            if (isset($dep->product_configuration_array['products_enabled']) && $dep->product_configuration_array['products_enabled'] == 1 && isset($dep->product_configuration_array['products_required']) && $dep->product_configuration_array['products_required'] == 1) {
                                $Errors['ProductID'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose a product!');
                            }
                        } catch (Exception $e) {
                        
                        }
                    }

                } else {
                    $Errors['ProductID'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose a product!');
                }
            }

        } else {

            if ($form->hasValidData( 'DepartamentID' ) && erLhcoreClassModelDepartament::getCount(array('filter' => array('id' => $form->DepartamentID, 'disabled' => 0))) > 0) {
            	$chat->dep_id = $form->DepartamentID;
            } elseif ($form->hasValidData( 'DepartamentID' ) && $form->DepartamentID == -1) {
                $chat->dep_id == 0;

                if (isset($additionalParams['theme']) && $additionalParams['theme'] !== false && $additionalParams['theme']->department_title != '') {
                    $Errors['department'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose').' '.htmlspecialchars($additionalParams['theme']->department_title).'!';
                } else {
                    $Errors['department'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Please choose department!');
                }
                
            } elseif ($chat->dep_id == 0 || erLhcoreClassModelDepartament::getCount(array('filter' => array('id' => $chat->dep_id,'disabled' => 0))) == 0) {

                // Perhaps extension overrides default department?
                $response = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.validate_department', array('input_form' => $inputForm));
                
                // There was no callbacks or file not found etc, we try to download from standard location
                if ($response === false) {
                	$departments = erLhcoreClassModelDepartament::getList(array('limit' => 1, 'sort' => 'hidden ASC, sort_priority ASC, name ASC', 'filter' => array('alias' => '', 'disabled' => 0)));
                	if (!empty($departments) ) {
        	        	$department = array_shift($departments);
        	        	$chat->dep_id = $department->id;
                	} else {
                		$Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Could not determine a default department!');
                	}
                } else {
                    $chat->dep_id = $response['department_id'];
                }
            }
        }

        $department = false;
        
        if ($chat->product_id > 0) {
           $department = $chat->product->departament;
        } elseif ($chat->department !== false) {
           $department = $chat->department;
        }

        if ($department !== false && $department->inform_unread == 1) {
        	$chat->reinform_timeout = $department->inform_unread_delay;
        }
        
        // Allow offline request, but do not allow online request if department is overloaded
        if (!(isset($additionalParams['offline']) && $additionalParams['offline'] == true) && $department !== false && $department->is_overloaded == true) {

            $error = false;

            if ($department !== false) {
                $botData = $department->bot_configuration_array;
                if (!(isset($botData['bot_id']) && $botData['bot_id'] > 0 && (!isset($botData['bot_foh']) || $botData['bot_foh'] == false))) {
                    $error = true;
                }
            } else {
                $error = true;
            }

            if ($error == true) {
                $Errors['department'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','At the moment department is overloaded, please choose a different department or try again later!');
            }
        }
        
        $inputForm->departament_id = $chat->dep_id;

        if ( $inputForm->priority !== false && is_numeric($inputForm->priority) ) {
        	$chat->priority = (int)$inputForm->priority;
        } else {
        	if ($department !== false) {
        		$chat->priority = $department->priority;
        	}
        }

        $stringParts = array();

        if ( $form->hasValidData( 'name_items' ) && !empty($form->name_items))
        {
        	$valuesArray = array();
        	if ( $form->hasValidData( 'value_items' ) && !empty($form->value_items))
        	{
        		$inputForm->value_items = $valuesArray = $form->value_items;
        	}
        	
        	if ( $form->hasValidData( 'values_req' ) && !empty($form->values_req))
        	{
        		$inputForm->values_req = $form->values_req;
        	}

        	if ( $form->hasValidData( 'value_types' ) && !empty($form->value_types))
        	{
        		$inputForm->value_types = $form->value_types;
        	}

        	if ( $form->hasValidData( 'value_sizes' ) && !empty($form->value_sizes))
        	{
        		$inputForm->value_sizes = $form->value_sizes;
        	}

        	if ( $form->hasValidData( 'value_show' ) && !empty($form->value_show))
        	{
        		$inputForm->value_show = $form->value_show;
        	}

        	if ( $form->hasValidData( 'hattr' ) && !empty($form->hattr))
        	{
        		$inputForm->hattr = $form->hattr;
        	}

        	if ( $form->hasValidData( 'encattr' ) && !empty($form->encattr))
        	{
        		$inputForm->encattr = $form->encattr;
        	}
        	
        	$inputForm->name_items = $form->name_items;

        	$customAttrAllowed = self::getAllowedCustomAttributes($start_data_fields);

        	foreach ($form->name_items as $key => $name_item) {

        	    // Ignore attributes if passing is disabled or attribute is not in allowed list
        	    if (!self::isCustomAttributeAllowed($name_item, $customAttrAllowed)) {
        	        continue;
        	    }

        		if (isset($inputForm->values_req[$key]) && $inputForm->values_req[$key] == 't' && ($inputForm->value_show[$key] == 'b' || $inputForm->value_show[$key] == (isset($additionalParams['offline']) ? 'off' : 'on')) && (!isset($valuesArray[$key]) || trim($valuesArray[$key]) == '')) {
        		    if (!isset($additionalParams['ignore_required'])){
                        $Errors['additional_'.$key] = trim($name_item).' : '.erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','is required');
                    }
        		}
        		
        		$valueStore = isset($valuesArray[$key]) ? trim($valuesArray[$key]) : '';
        		$secure = false;
        		if (isset($inputForm->encattr[$key]) && $inputForm->encattr[$key] == 't' && $valueStore != '') {
        		    try {
        		        $valueStore = self::decryptAdditionalField($valueStore, $chat, is_string($name_item) ? $name_item : '');
                        $secure = true;
        		    } catch (Exception $e) {
        		        $Errors[] = $e->getMessage();
        		    }
        		}
        		
        		$stringParts[] = array('secure' => $secure, 'h' => (isset($inputForm->value_types[$key]) && $inputForm->value_types[$key] == 'hidden' ? true : false), 'key' => $name_item, 'value' => $valueStore);
        	}
        }

        // Detect user locale
        $locale = self::getVisitorLocale();

        if ($locale !== null) {
            $chat->chat_locale = $locale;
        }

        // We set custom chat locale only if visitor is not using default siteaccss and default langauge is not english.
        if (erConfigClassLhConfig::getInstance()->getSetting('site','default_site_access') != erLhcoreClassSystem::instance()->SiteAccess) {
            $siteAccessOptions = erConfigClassLhConfig::getInstance()->getSetting('site_access_options', erLhcoreClassSystem::instance()->SiteAccess);
            // Never override to en
            if (isset($siteAccessOptions['content_language'])) {
                $chat->chat_locale = $siteAccessOptions['content_language'];
            }
        }

        $refererALL = isset($_POST['URLRefer']) ? $_POST['URLRefer'] : '';

        if ($refererALL != '' && isset($start_data_fields['custom_fields_url']) && $start_data_fields['custom_fields_url'] != '') {
            $queryURL = array();
            preg_match('/(\?|\:\:)(.*?)$/',$refererALL,$queryURL);

            if (isset($queryURL[2]))
            {
                $referer = $queryURL[2];

                $matchesArray = array();
                preg_match_all('/(.*?)\=(.*?)(\&|\;|$)/',$referer,$matchesArray);

                $argumentsFormatted = array();
                foreach ($matchesArray[1] as $index => $value) {
                    $argumentsFormatted[$value] = $matchesArray[2][$index];
                }

                if ($referer != '') {
                    $customURLfields = json_decode($start_data_fields['custom_fields_url'],true);
                    if (is_array($customURLfields)) {
                        foreach ($customURLfields as $key => $adminField) {
                            if (isset($argumentsFormatted[$adminField['fieldidentifier']])) {
                                $stringParts[] = array('url' => true, 'identifier' => (isset($adminField['fieldidentifier'])) ? $adminField['fieldidentifier'] : null, 'key' => self::extractFieldName($adminField), 'value' => $argumentsFormatted[$adminField['fieldidentifier']]);
                            }
                        }
                    }
                }
            }
        }

        // Javascript variables
        if ( $form->hasValidData( 'jsvar' ) && !empty($form->jsvar))
        {
            $inputForm->jsvar = $form->jsvar;
        }

        $identifiers = [];

        // Chat variables ID's which were passed with valid data
        $validChatVarIds = [];

        foreach (erLhAbstractModelChatVariable::getList(array('customfilter' => array('dep_id = 0 OR dep_id = ' . (int)$chat->dep_id))) as $jsVar) {
            if (($form->hasValidData( 'jsvar' ) && isset($additionalParams['payload_data']['jsvar'][$jsVar->id]) && $additionalParams['payload_data']['jsvar'][$jsVar->id] !== null && $additionalParams['payload_data']['jsvar'][$jsVar->id] !== '') || ($jsVar->type == 5 && isset($_COOKIE[$jsVar->js_variable]))) {

                $secure = false;

                if ($jsVar->try_decrypt == 1 && isset($additionalParams['payload_data']['jsvar'][$jsVar->id]) && is_string($additionalParams['payload_data']['jsvar'][$jsVar->id]) && strlen($additionalParams['payload_data']['jsvar'][$jsVar->id]) > 40) { // Encrypted var is min 40 characters length
                    try {
                        $additionalParams['payload_data']['jsvar'][$jsVar->id] = self::decryptAdditionalField($additionalParams['payload_data']['jsvar'][$jsVar->id], $chat, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                        $secure = true;
                    } catch (Exception $e) {
                        // Do nothing and ignore just
                    }
                } elseif ($form->hasValidData( 'vars_encrypted') && $form->vars_encrypted === true) {
                    $jsVar->type = 3;
                }

                if (strpos($jsVar->var_identifier,'lhc.') !== false) {
                    $lhcVar = str_replace('lhc.','',$jsVar->var_identifier);

                    $val = $additionalParams['payload_data']['jsvar'][$jsVar->id];

                    $encryptFailed = false;

                    if ($jsVar->type == 3) {
                        try {
                            if ($secure === false) {
                                $val = self::decryptAdditionalField($val, $chat, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                            }
                            $secure = true;
                        } catch (Exception $e) {
                            $val = $e->getMessage();
                            $encryptFailed = true;
                        }
                    }

                    if ($jsVar->type == 6 && $val !== null && $val !== '') {
                        $jwtTokenParts = explode('.',$val);
                        if (isset($jwtTokenParts[1])) {
                            $val = base64_decode($jwtTokenParts[1]);
                            if ($jsVar->content_field != '') {
                                $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('content_item' => json_decode($val,true)), 'content_item.' . $jsVar->content_field, '.');
                                $val = $valueAttribute['found'] == true ? $valueAttribute['value'] : null;
                            }
                        } else {
                            $val = null;
                        }
                    }

                    $chatVariables = $chat->chat_variables_array;

                    if ($secure === true && $encryptFailed === false && $val !== '' && $val !== null) {
                        $chatVariables[$lhcVar . '_secure'] = true;
                        $chat->chat_variables_array = $chatVariables;
                        $chat->chat_variables = json_encode($chatVariables);
                    } elseif (isset($chatVariables[$lhcVar . '_secure'])) {
                        unset($chatVariables[$lhcVar . '_secure']);
                        $chat->chat_variables_array = $chatVariables;
                        $chat->chat_variables = json_encode($chatVariables);
                    }

                    if (self::isChatVariableDataValid($jsVar, $val, $encryptFailed, $secure)) {
                        $validChatVarIds[] = (int)$jsVar->id;
                    }

                    if (isset($Errors['email']) && $lhcVar == 'email' && $encryptFailed === false && $val != '') {
                        unset($Errors['email']);
                    }

                    if (is_string($val)) {
                        $val = self::stripHtmlBBCode($val);
                    }

                    if ($chat->{$lhcVar} != $val && $val != '' && $encryptFailed === false) {
                        $chat->{$lhcVar} = $val;
                    }

                } else {
                    if ($jsVar->type == 5 && isset($_COOKIE[$jsVar->js_variable])) {
                        $val = $_COOKIE[$jsVar->js_variable];
                    } else {
                        $val = isset($form->jsvar[$jsVar->id]) ? $additionalParams['payload_data']['jsvar'][$jsVar->id] : "";
                    }

                    if ($jsVar->type == 6 && $val !== null && $val !== '') {
                        $jwtTokenParts = explode('.',$val);
                        if (isset($jwtTokenParts[1])) {
                            $val = base64_decode($jwtTokenParts[1]);
                            if ($jsVar->content_field != '') {
                                $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('content_item' => json_decode($val,true)), 'content_item.' . $jsVar->content_field, '.');
                                $val = $valueAttribute['found'] == true ? $valueAttribute['value'] : null;
                            }
                        } else {
                            $val = null;
                        }
                    }

                    $decryptFailed = false;

                    if (is_bool($val)) {
                        // Do nothing
                    } elseif ($jsVar->type == 0 || $jsVar->type == 5 || $jsVar->type == 6) {
                        $val = (string)$val;
                    } elseif ($jsVar->type == 1) {
                        $val = (int)$val;
                    } elseif ($jsVar->type == 2) {
                        $val = (float)$val;
                    } elseif ($jsVar->type == 3) {
                        try {
                            if ($secure === false) {
                                $val = self::decryptAdditionalField($val, $chat, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                            }
                            $secure = true;
                        } catch (Exception $e) {
                            $decryptFailed = true;
                            $secure = false;
                        }
                    }

                    if (self::isChatVariableDataValid($jsVar, $val, $decryptFailed, $secure)) {
                        $validChatVarIds[] = (int)$jsVar->id;
                    }

                    if ($decryptFailed === false) {
                        if ($jsVar->inv == 1) {
                            $chatVariables = $chat->chat_variables_array;
                            $chatVariables[$jsVar->var_identifier] = $val;
                            if ($secure === true) {
                                $chatVariables[$jsVar->var_identifier . '_secure'] = true;
                            } elseif (isset($chatVariables[$jsVar->var_identifier . '_secure'])) {
                                unset($chatVariables[$jsVar->var_identifier . '_secure']);
                            }
                            $chat->chat_variables_array = $chatVariables;
                            $chat->chat_variables = json_encode($chatVariables);
                        } else {

                            // Remove any existing elements with the same identifier
                            $stringParts = array_filter($stringParts, function($item) use ($jsVar) {
                                return !isset($item['identifier']) || $item['identifier'] !== $jsVar->var_identifier;
                            });
                            $identifiers[] = $jsVar->var_identifier;
                            $stringParts[] = array('secure' => $secure, 'h' => false, 'identifier' => $jsVar->var_identifier, 'key' => $jsVar->var_name, 'value' => $val);
                        }
                    }
                }

            }
        }

        // Checked against department visitor started chat in. Priority rules can change department later.
        $requiredChatVarsSatisfied = self::isRequiredChatVariablesSatisfied($department, $validChatVarIds);



        if (isset($start_data_fields['custom_fields']) && $start_data_fields['custom_fields'] != '') {
            $customAdminfields = json_decode($start_data_fields['custom_fields'],true);
            
            $valuesArray = array();
            
            // Fill values if exists
            if ($form->hasValidData( 'value_items_admin' )){
                $inputForm->value_items_admin = $valuesArray = $form->value_items_admin;
            }

            // If data comes from payload we process it a different way
            if (isset($additionalParams['payload_data'])) {
                foreach ($customAdminfields as $key => $adminField) {
                    if (isset($additionalParams['payload_data']['value_items_admin_' . $key])) {
                        $inputForm->value_items_admin[$key] = $valuesArray[$key] = $additionalParams['payload_data']['value_items_admin_' . $key];
                    }
                }
            }

            if ($form->hasValidData( 'via_hidden' )){
                $inputForm->via_hidden = $form->via_hidden;
            }
            
            if ($form->hasValidData( 'via_encrypted' )) {
                $inputForm->via_encrypted = $form->via_encrypted;
            }

            if (is_array($customAdminfields)) {

                foreach ($customAdminfields as $key => $adminField) {

                    if ((isset($adminField['showcondition']) && $adminField['showcondition'] === 'uempty' && $chat->nick !== 'Visitor' && !empty($chat->nick)) || isset($adminField['fieldidentifier']) && in_array($adminField['fieldidentifier'], $identifiers)) {
                        continue;
                    }

                    $fieldName = self::extractFieldName($adminField);

                    if (
                        (
                            isset($adminField['isrequired']) && ($adminField['isrequired'] == 'true' || $adminField['isrequired'] == 1) && !isset($inputForm->value_items_admin[$key]) && ($adminField['visibility'] == 'all' || $adminField['visibility'] == (isset($additionalParams['offline']) ? 'off' : 'on'))
                        ) ||
                        (
                            isset($inputForm->value_items_admin[$key]) && isset($adminField['isrequired']) && ($adminField['isrequired'] == 'true' || $adminField['isrequired'] == 1) &&
                            ($adminField['visibility'] == 'all' || $adminField['visibility'] == (isset($additionalParams['offline']) ? 'off' : 'on')) &&
                            (!isset($valuesArray[$key]) || trim($valuesArray[$key]) == '')
                        )
                    ) {
                        $Errors[(isset($additionalParams['payload_data']) ? 'value_items_admin_' . $key : 'additional_admin_' . $key)] = trim($fieldName).': '.erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','is required');
            		}

            		if (isset($valuesArray[$key]) && $valuesArray[$key] != '') {

            		    $valueStore = (isset($valuesArray[$key]) ? trim($valuesArray[$key]) : '');
                        $secure = false;
            		    if (isset($inputForm->via_encrypted[$key]) && $inputForm->via_encrypted[$key] == 't' && $valueStore != '') {
            		        try {
            		            $valueStore = self::decryptAdditionalField($valueStore, $chat, isset($adminField['fieldidentifier']) ? (string)$adminField['fieldidentifier'] : '');
                                $secure = true;
            		        } catch (Exception $e) {
            		            $valueStore = $e->getMessage();
            		        }
            		    }

            		    $stringParts[] = array('secure' => $secure, 'h' => (isset($inputForm->via_hidden[$key]) || $adminField['fieldtype'] == 'hidden'), 'identifier' => (isset($adminField['fieldidentifier'])) ? $adminField['fieldidentifier'] : null, 'key' => $fieldName, 'value' => $valueStore);
            		}
                }
            }
        }

        if ($department !== false) {
            $botData = $department->bot_configuration_array;
            if (isset($botData['bot_debug']) && $botData['bot_debug'] == true) {
                $chatVariables = $chat->chat_variables_array;
                $chatVariables['gbot_debug'] = 1;
                $chat->chat_variables = json_encode($chatVariables);
                $chat->chat_variables_array = $chatVariables;
            }
        }

        if (isset($additionalParams['theme']) && $additionalParams['theme'] instanceof erLhAbstractModelWidgetTheme) {
            $chat->theme_id = $additionalParams['theme']->id;
        }

        if ( $form->hasValidData( 'tag' ) && !empty($form->tag))
        {
            $stringParts[] = array('h' => false, 'identifier' => 'tag', 'key' => 'Tags', 'value' => $form->tag);
            $inputForm->tag = $form->tag;
        }

        if (!empty($stringParts)) {
            foreach ($stringParts as &$stringPart) {
                if (isset($stringPart['key']) && is_string($stringPart['key'])) {
                    $stringPart['key'] = self::stripHtmlBBCode($stringPart['key']);
                }
                if (isset($stringPart['value']) && is_string($stringPart['value'])) {
                    $stringPart['value'] = self::stripHtmlBBCode($stringPart['value']);
                }
            }
            unset($stringPart);
            $chat->additional_data = json_encode($stringParts);
            $chat->additional_data_array = $stringParts;
        }

        $chat->setIP();
        $chat->lsync = time();
        erLhcoreClassModelChat::detectLocation($chat, $inputForm->vid);

        // Detect device
        $detect = new Mobile_Detect;
        $chat->uagent = self::sanitizePlainText((string)$detect->getUserAgent(), 250);
        $chat->device_type = ($detect->isMobile() ? ($detect->isTablet() ? 2 : 1) : 0);

        // Set priority by additional variables
        $priority = self::getPriorityByAdditionalData($chat, array('detailed' => true, 'log_if_needed' => true));

        if ($priority !== false && $priority['priority'] > $chat->priority) {
            $chat->priority = $priority['priority'];
        }

        if ($priority !== false && $priority['dep_id'] > 0) {
            $chat->dep_id = $priority['dep_id'];
            $chat->department = $department = erLhcoreClassModelDepartament::fetch($chat->dep_id);
        }

        if ($priority !== false && $priority['skip_bot'] === true) {
            $inputForm->skip_bot = true;
        }

        if ($department !== false && $department->department_transfer_id > 0) {
            if (
                !(isset($department->bot_configuration_array['off_if_online']) && $department->bot_configuration_array['off_if_online'] == 1 && erLhcoreClassChat::isOnline($chat->dep_id,false, array('exclude_bot' => true, 'exclude_online_hours' => true)) === true) &&
                !(isset($department->bot_configuration_array['transfer_min_priority']) && is_numeric($department->bot_configuration_array['transfer_min_priority']) && (int)$department->bot_configuration_array['transfer_min_priority'] > $chat->priority)
            ) {
                $chat->transfer_if_na = 1;
                $chat->transfer_timeout_ts = time();
                $chat->transfer_timeout_ac = $department->transfer_timeout;
            }
        }

        if (erLhcoreClassModelChatBlockedUser::isBlocked(array('log_block' => true, 'online_user_id' => $chat->online_user_id, 'country_code' => $chat->country_code, 'ip' => $chat->ip, 'dep_id' => $chat->dep_id, 'nick' => $chat->nick, 'email' => $chat->email))) {
            $Errors['blocked_user'] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','At this moment you can contact us via email only. Sorry for the inconveniences.');
        }

        if (isset($Errors['blocked_user']) && isset($additionalParams['theme']) && $additionalParams['theme'] !== false && isset($additionalParams['theme']->bot_configuration_array['blocked_visitor']) && !empty($additionalParams['theme']->bot_configuration_array['blocked_visitor'])) {
            $Errors['blocked_user'] = erLhcoreClassBBCode::make_clickable(htmlspecialchars(erLhcoreClassGenericBotWorkflow::translateMessage($additionalParams['theme']->bot_configuration_array['blocked_visitor'], array('chat' => $chat, 'args' => ['chat' => $chat]))));
        }

        // Department requires at least one of the chat variables to be passed with valid data.
        // Encrypted variables count only if they were successfully decrypted.
        // Reported as blocked_user so widget aborts start chat and shows the message in any start chat layout.
        if (!isset($Errors['blocked_user']) && !(isset($additionalParams['offline']) && $additionalParams['offline'] == true) && $requiredChatVarsSatisfied === false) {
            $Errors['blocked_user'] = htmlspecialchars(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Chat cannot be started because required information is missing or invalid.'));
        }

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.validate_start_chat',array('errors' => & $Errors, 'input_form' => & $inputForm, 'start_data_fields' => & $start_data_fields, 'chat' => & $chat,'additional_params' => & $additionalParams));

        if (trim($chat->nick) == '') {
            $chat->nick = 'Visitor';
        }

        return $Errors;
    }

    public static function validateJSVarsVisitor($visitor, $data, $encrypted = false) {

        $hashData = md5($visitor->online_attr_system . '_' . $visitor->online_attr);

        $onlineAttr = $visitor->online_attr_array;
        $onlineAttrSystem = $visitor->online_attr_system_array;
        $usernamePrevious = isset($onlineAttrSystem['username']) ? $onlineAttrSystem['username'] : '';

        $variableSet = [];

        foreach (erLhAbstractModelChatVariable::getList(array('customfilter' => array('dep_id = 0 OR dep_id = ' . (int)$visitor->dep_id))) as $jsVar) {

            $secure = false;
            $jsVarKey = str_replace('lhc_var.','',$jsVar->js_variable);
            if ($jsVar->try_decrypt == 1) {
                $tryDecryptKey = null;
                if (isset($data[$jsVar->id]) && is_string($data[$jsVar->id]) && strlen($data[$jsVar->id]) > 40) {
                    $tryDecryptKey = $jsVar->id;
                } elseif (isset($data[$jsVarKey]) && is_string($data[$jsVarKey]) && strlen($data[$jsVarKey]) > 40) {
                    $tryDecryptKey = $jsVarKey;
                }

                if ($tryDecryptKey !== null) { // Encrypted var is min 40 characters length
                    try {
                        $data[$tryDecryptKey] = self::decryptAdditionalField($data[$tryDecryptKey], $visitor, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                        $secure = true;
                    } catch (Exception $e) {
                        // Do nothing and ignore just
                    }
                } elseif ($encrypted === true) {
                    $jsVar->type = 3;
                }
            } elseif ($encrypted === true) {
                $jsVar->type = 3;
            }

            if (isset($onlineAttr[$jsVar->var_identifier]) && $jsVar->persistent == 0 && !in_array($jsVar->var_identifier,$variableSet)) {
                unset($onlineAttr[$jsVar->var_identifier]);
            }

            // Remove variables which should not be kept
            if (((isset($onlineAttrSystem[$jsVar->var_identifier]) && $jsVar->inv == 1) || $jsVar->var_identifier == 'lhc.nick') && $jsVar->persistent == 0 && !in_array($jsVar->var_identifier,$variableSet)) {

                unset($onlineAttrSystem[$jsVar->var_identifier]);

                if (isset($onlineAttrSystem[$jsVar->var_identifier . '_secure'])) {unset($onlineAttrSystem[ $jsVar->var_identifier . '_secure']);};

                if ($jsVar->var_identifier == 'lhc.nick' && isset($onlineAttrSystem['username'])) {
                    unset($onlineAttrSystem['username']);
                    if (isset($onlineAttrSystem['username_secure'])) {unset($onlineAttrSystem['username_secure']);};
                }

                $visitor->online_attr_system = json_encode($onlineAttrSystem);
                $visitor->online_attr_system_array = $onlineAttrSystem;
            }



            $val = null;

            if (isset($data[str_replace('lhc_var.','',$jsVar->js_variable)])) {
                $val = trim($data[str_replace('lhc_var.','',$jsVar->js_variable)]);
            } elseif ($jsVar->type == 5 && isset($_COOKIE[$jsVar->js_variable])) {
                $val = trim($_COOKIE[$jsVar->js_variable]);
            } elseif (isset($data[$jsVar->id])) {
                $val = is_bool($data[$jsVar->id]) ? $data[$jsVar->id] : trim($data[$jsVar->id]);
            } elseif ($jsVar->old_js_id != '' && isset($data['prefill_' . $jsVar->old_js_id])) {
                $val = trim($data['prefill_' . $jsVar->old_js_id]);
            }

            if ($jsVar->type == 6 && $val !== null && $val !== '') {
                $jwtTokenParts = explode('.',$val);
                if (isset($jwtTokenParts[1])) {
                    $val = base64_decode($jwtTokenParts[1]);
                    if ($jsVar->content_field != '') {
                        $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('content_item' => json_decode($val,true)), 'content_item.' . $jsVar->content_field, '.');
                        $val = $valueAttribute['found'] == true ? $valueAttribute['value'] : null;
                    }
                } else {
                    $val = null;
                }
            }

            if ($val !== null && $val !== '') {
                $decryptFailed = false;
                $variableSet[] = $jsVar->var_identifier;
                if (is_bool($val)) {
                    // Do nothing
                } elseif ($jsVar->type == 0 || $jsVar->type == 5 || $jsVar->type == 6) {
                    $val = (string)$val;
                } elseif ($jsVar->type == 1) {
                    $val = (int)$val;
                } elseif ($jsVar->type == 2) {
                    $val = (float)$val;
                } elseif ($jsVar->type == 3) {
                    try {
                        if ($secure === false) {
                            $val = self::decryptAdditionalField($val, $visitor, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                        }
                        $secure = true;
                    } catch (Exception $e) {
                        $decryptFailed = true;
                        $val = $e->getMessage();
                    }
                }

                if ($decryptFailed === false && !empty($val)) {
                    if (is_string($val)) {
                        $val = self::stripHtmlBBCode($val);
                    }

                    if ($jsVar->var_identifier == 'lhc.nick') {

                        $onlineAttrSystem['username'] = $val;
                        if ($secure === true) {
                            $onlineAttrSystem['username_secure'] = true;
                        } elseif (isset($onlineAttrSystem['username_secure'])) {
                            unset($onlineAttrSystem['username_secure']);
                        }

                        $visitor->online_attr_system = json_encode($onlineAttrSystem);
                        $visitor->online_attr_system_array = $onlineAttrSystem;

                        if (isset($onlineAttr[$jsVar->var_identifier])) {
                            unset($onlineAttr[$jsVar->var_identifier]);
                        }

                    } else if ($jsVar->inv == 1) {
                        $onlineAttrSystem[$jsVar->var_identifier] = $val;
                        if ($secure === true) {
                            $onlineAttrSystem[$jsVar->var_identifier . '_secure'] = true;
                        } elseif (isset($onlineAttrSystem[$jsVar->var_identifier . '_secure'])) {
                            unset($onlineAttrSystem[$jsVar->var_identifier . '_secure']);
                        }
                        $visitor->online_attr_system = json_encode($onlineAttrSystem);
                        $visitor->online_attr_system_array = $onlineAttrSystem;
                    } else {
                        $onlineAttr[$jsVar->var_identifier] =  array('h' => false, 'secure' => $secure, 'identifier' => $jsVar->var_identifier, 'key' => $jsVar->var_name, 'value' => $val);
                    }
                }
            }
        }

       if (isset($onlineAttr['init']) && strpos($onlineAttr['init'],'NEW_VID:') !== false) {
           $initData = $onlineAttr['init'];
           unset($onlineAttr['init']);
           $onlineAttr['init'] = trim(str_replace('NEW_VID:','VID:', $initData) . (!empty($onlineAttr) ? " | " . json_encode($onlineAttr) : "") . (!empty($onlineAttrSystem) ? " | " . $visitor->online_attr_system : ""));
       }

        $onlineAttr = is_array($onlineAttr) ? self::sanitizePlainTextArray($onlineAttr) : array();

        $visitor->online_attr = json_encode($onlineAttr);
        $visitor->online_attr_array = $onlineAttr;

        $hashChanged = md5($visitor->online_attr_system . '_' . $visitor->online_attr) != $hashData;
        $usernamePresent = isset($onlineAttrSystem['username']) ? $onlineAttrSystem['username'] : '';

        erLhcoreClassChatEventDispatcher::getInstance()->dispatch('onlineuser.update_js_vars', array('username_changed' => ($usernamePrevious != $usernamePresent), 'data_changed' => $hashChanged, 'ou' => & $visitor));

        // Update only if data has changed
        if ($hashChanged) {
            $visitor->saveThis(array('update' => array('online_attr', 'online_attr_system')));
        }
    }

    public static function isValidTimezoneId2($tzid) {
        return in_array($tzid,DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC));
    }

    public static function copyVisitorJSVarsToChat($visitor, $chat)
    {
        $onlineAttrSystem = is_array($visitor->online_attr_system_array) ? $visitor->online_attr_system_array : array();
        $attributesSystem = $onlineAttrSystem;
        $prevalidatedSecure = array();

        if (isset($onlineAttrSystem['username']) && !isset($attributesSystem['lhc.nick'])) {
            $attributesSystem['lhc.nick'] = $onlineAttrSystem['username'];
        }
        if (!empty($onlineAttrSystem['username_secure'])) {
            $prevalidatedSecure['lhc.nick'] = true;
        }

        foreach ($onlineAttrSystem as $attrKey => $attrVal) {
            if (is_string($attrKey) && substr($attrKey, -7) === '_secure' && !empty($attrVal)) {
                $prevalidatedSecure[substr($attrKey, 0, -7)] = true;
            }
        }

        if (is_array($visitor->additional_data_array)) {
            foreach ($visitor->additional_data_array as $additionalItem) {
                if (is_array($additionalItem) && isset($additionalItem['identifier']) && isset($additionalItem['value'])) {
                    $attributesSystem[$additionalItem['identifier']] = $additionalItem['value'];
                    if (!empty($additionalItem['secure'])) {
                        $prevalidatedSecure[$additionalItem['identifier']] = true;
                    }
                }
            }
        }

        return self::validateJSVarsChat($chat, $attributesSystem, false, true, array(
            'already_decrypted' => true,
            'prevalidated_secure' => $prevalidatedSecure
        ));
    }

    public static function validateJSVarsChat($chat, $data, $encrypted = false, $dispatchEvent = true, $params = array()) {

        $additionalDataArray = $chat->additional_data_array;
        $chatVariablesDataArray = $chat->chat_variables_array;
        $needUpdate = false;
        $varsValuesChanged = [];
        $alreadyDecrypted = isset($params['already_decrypted']) && $params['already_decrypted'] === true;
        $prevalidatedSecure = isset($params['prevalidated_secure']) && is_array($params['prevalidated_secure']) ? $params['prevalidated_secure'] : array();

        if ( !empty($data))
        {
            $variablesUpdates = false;
            $stringParts = array();
            $updateColumns = array(
                'additional_data',
                'priority',
                'operation_admin',
            );

            $messagesSave = [];
            $logMessage = [];
            $removeVars = [];

            foreach (erLhAbstractModelChatVariable::getList(array('customfilter' => array('dep_id = 0 OR dep_id = ' . (int)$chat->dep_id))) as $jsVar) {
                $secure = false;
                $jsVarKey = str_replace('lhc_var.','',$jsVar->js_variable);
                if ($alreadyDecrypted === true) {
                    $secure = !empty($prevalidatedSecure[$jsVar->var_identifier]);
                } elseif ($jsVar->try_decrypt == 1) {
                    $tryDecryptKey = null;
                    if (isset($data[$jsVar->id]) && is_string($data[$jsVar->id]) && strlen($data[$jsVar->id]) > 40) {
                        $tryDecryptKey = $jsVar->id;
                    } elseif (isset($data[$jsVarKey]) && is_string($data[$jsVarKey]) && strlen($data[$jsVarKey]) > 40) {
                        $tryDecryptKey = $jsVarKey;
                    }

                    if ($tryDecryptKey !== null) { // Encrypted var is min 40 characters length
                        try {
                            $data[$tryDecryptKey] = self::decryptAdditionalField($data[$tryDecryptKey], $chat, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                            $secure = true;
                        } catch (Exception $e) {
                            // Do nothing and ignore just
                        }
                    } else if ($encrypted === true) {
                        $jsVar->type = 3;
                    }
                } else if ($encrypted === true) {
                    $jsVar->type = 3;
                }

                if (isset($data[str_replace('lhc_var.','',$jsVar->js_variable)])) {
                    $val = is_bool($data[str_replace('lhc_var.','',$jsVar->js_variable)]) ? $data[str_replace('lhc_var.','',$jsVar->js_variable)] : trim($data[str_replace('lhc_var.','',$jsVar->js_variable)]);
                } elseif ($jsVar->type == 5 && isset($_COOKIE[$jsVar->js_variable])) {
                    $val = $_COOKIE[$jsVar->js_variable];
                } elseif (isset($data[$jsVar->id])) {
                    $val = is_bool($data[$jsVar->id]) ? $data[$jsVar->id] : trim($data[$jsVar->id]);
                } elseif (isset($data[$jsVar->var_identifier])) {
                    $val =  is_bool($data[$jsVar->var_identifier]) ? $data[$jsVar->var_identifier] : trim($data[$jsVar->var_identifier]);
                } else {
                    $val = null;
                }

                if ($jsVar->type == 6 && $val !== null && $val !== '') {
                    $jwtTokenParts = explode('.',$val);
                    if (isset($jwtTokenParts[1])) {
                        $val = base64_decode($jwtTokenParts[1]);
                        if ($jsVar->content_field != '') {
                            $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('content_item' => json_decode($val,true)), 'content_item.' . $jsVar->content_field, '.');
                            $val = $valueAttribute['found'] == true ? $valueAttribute['value'] : null;
                        }
                    } else {
                        $val = null;
                    }
                }

                if (($val === null || $val === '') && $jsVar->persistent == 0) {
                    $removeVars[] = $jsVar->var_identifier;
                }

                if ($val !== null && $val !== '') {
                    if (strpos($jsVar->var_identifier,'lhc.') !== false) {
                        $lhcVar = str_replace('lhc.','',$jsVar->var_identifier);

                        $encryptFailed = false;

                        if ($val != '' && $jsVar->type == 3) {
                            if ($alreadyDecrypted === true) {
                                if ($secure !== true) {
                                    $encryptFailed = true;
                                }
                            } else {
                                try {
                                    if ($secure === false) {
                                        $val = self::decryptAdditionalField($val, $chat, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                                    }
                                    $secure = true;
                                } catch (Exception $e) {
                                    $val = $e->getMessage();
                                    $encryptFailed = true;
                                    $secure = false;
                                }
                            }
                        }

                        if (is_string($val)) {
                            $val = self::stripHtmlBBCode($val);
                        }

                        if ($encryptFailed === false && $val != '') {
                            $valueChanged = (
                                ($jsVar->case_insensitive == 0 && trim((string)$chat->{$lhcVar}) != trim((string)$val)) ||
                                ($jsVar->case_insensitive == 1 && trim(mb_strtolower((string)$chat->{$lhcVar})) != trim(mb_strtolower((string)$val)))
                            );
                            $currentSecure = isset($chatVariablesDataArray[$lhcVar . '_secure']) && $chatVariablesDataArray[$lhcVar . '_secure'] == true;
                            $secureChanged = ($currentSecure !== ($secure === true));

                            if ($valueChanged) {
                                if ($jsVar->change_message != '') {
                                    $messagesSave[] = str_replace(['{old_val}','{new_val}'],[$chat->{$lhcVar},$val],$jsVar->change_message);
                                }

                                $varsValuesChanged[str_replace('.','_',$jsVar->var_identifier)] = ['old' => $chat->{$lhcVar}, 'new' => $val];

                                $chat->{$lhcVar} = $val;
                                $updateColumns[] = $lhcVar;
                                $needUpdate = true;
                            }

                            if ($valueChanged || $secureChanged) {
                                if ($secure === true) {
                                    $chatVariablesDataArray[$lhcVar . '_secure'] = true;
                                    $variablesUpdates = true;
                                    $needUpdate = true;
                                } elseif (isset($chatVariablesDataArray[$lhcVar . '_secure'])) {
                                    unset($chatVariablesDataArray[$lhcVar . '_secure']);
                                    $variablesUpdates = true;
                                    $needUpdate = true;
                                }
                            }
                        }
                    } else {
                        $decryptFailed = false;

                        if (is_bool($val)) {
                            // Do nothing
                        } elseif ($jsVar->type == 0 || $jsVar->type == 5 || $jsVar->type == 6) {
                            $val = (string)$val;
                        } elseif ($jsVar->type == 1) {
                            $val = (int)$val;
                        } elseif ($jsVar->type == 2) {
                            $val = (float)$val;
                        } elseif ($jsVar->type == 3) {
                            if ($alreadyDecrypted === true) {
                                if ($secure !== true) {
                                    $decryptFailed = true;
                                }
                            } else {
                                try {
                                    if ($secure === false) {
                                        $val = self::decryptAdditionalField($val, $chat, $jsVar->var_identifier, self::getChatVariableDecryptOptions($jsVar));
                                    }
                                    $secure = true;
                                } catch (Exception $e) {
                                    $decryptFailed = true;
                                    $secure = false;
                                }
                            }
                        }

                        if ($decryptFailed === false) {
                            if (is_string($val)) {
                                $val = self::stripHtmlBBCode($val);
                            }

                            if ($jsVar->inv == 1) {
                                $valueChanged = (
                                    !isset($chatVariablesDataArray[$jsVar->var_identifier]) ||
                                    ($jsVar->case_insensitive == 0 && trim((string)$chatVariablesDataArray[$jsVar->var_identifier]) != trim((string)$val)) ||
                                    ($jsVar->case_insensitive == 1 && trim(mb_strtolower((string)$chatVariablesDataArray[$jsVar->var_identifier])) != trim(mb_strtolower((string)$val)))
                                );
                                $currentSecure = isset($chatVariablesDataArray[$jsVar->var_identifier . '_secure']) && $chatVariablesDataArray[$jsVar->var_identifier . '_secure'] == true;
                                $secureChanged = ($currentSecure !== ($secure === true));

                                if ($valueChanged || $secureChanged) {
                                    if ($valueChanged) {
                                        if ($jsVar->change_message != '') {
                                            $messagesSave[] = str_replace(['{old_val}','{new_val}'],[(isset($chatVariablesDataArray[$jsVar->var_identifier]) ? $chatVariablesDataArray[$jsVar->var_identifier] : '...'), $val],$jsVar->change_message);
                                        }

                                        $varsValuesChanged[str_replace('.','_',$jsVar->var_identifier)] = [ 'old' => (isset($chatVariablesDataArray[$jsVar->var_identifier]) ? $chatVariablesDataArray[$jsVar->var_identifier] : ''), 'new' => $val];

                                        $chatVariablesDataArray[$jsVar->var_identifier] = $val;
                                    }

                                    if ($secure === true) {
                                        $chatVariablesDataArray[$jsVar->var_identifier . '_secure'] = true;
                                    } elseif (isset($chatVariablesDataArray[$jsVar->var_identifier . '_secure'])){
                                        unset($chatVariablesDataArray[$jsVar->var_identifier . '_secure']);
                                    }
                                    $variablesUpdates = true;
                                    $needUpdate = true;
                                }

                            } else {

                                if ($jsVar->change_message != '') {
                                    $logMessage[$jsVar->var_identifier] = $jsVar->change_message;
                                }

                                $stringParts[] = array('secure' => $secure, 'ci' => $jsVar->case_insensitive, 'h' => false, 'identifier' => $jsVar->var_identifier, 'key' => $jsVar->var_name, 'value' => $val);
                            }
                        }
                    }
                }
            }

            foreach ($removeVars as $varToRemove) {
                if (isset($chatVariablesDataArray[$varToRemove])) {
                    unset($chatVariablesDataArray[$varToRemove]);
                    $variablesUpdates = true;
                    $needUpdate = true;
                }
                if (isset($chatVariablesDataArray[$varToRemove . '_secure'])) {
                    unset($chatVariablesDataArray[$varToRemove . '_secure']);
                    $variablesUpdates = true;
                    $needUpdate = true;
                }
            }

            if ($variablesUpdates == true) {
                $updateColumns[] = 'chat_variables';
                $chat->chat_variables = json_encode($chatVariablesDataArray);
                $chat->chat_variables_array = $chatVariablesDataArray;
            }

            $identifiersUpdated = array();
            foreach ($additionalDataArray as  & $item) {
                foreach ($stringParts as $newItem) {
                    if (isset($item['identifier']) && $item['identifier'] == $newItem['identifier']) {
                        $valueChanged = (
                            ($newItem['value'] != $item['value'] && (!isset($newItem['ci']) || $newItem['ci'] != 1)) ||
                            (isset($newItem['ci']) && $newItem['ci'] == 1 && mb_strtolower((string)$newItem['value']) != mb_strtolower((string)$item['value']))
                        );
                        $currentSecure = isset($item['secure']) && $item['secure'] == true;
                        $secureChanged = ($currentSecure !== ($newItem['secure'] == true));

                        if ($valueChanged) {
                            if (isset($logMessage[$newItem['identifier']])) {
                                $messagesSave[] = str_replace(['{old_val}','{new_val}'] ,[$item['value'], $newItem['value']], $logMessage[$newItem['identifier']]);
                            }

                            $item['value'] = $newItem['value'];
                            $item['secure'] = $newItem['secure'];

                            $needUpdate = true;
                        } elseif ($secureChanged) {
                            $item['secure'] = $newItem['secure'];
                            $needUpdate = true;
                        }
                        $identifiersUpdated[] = $newItem['identifier'];
                    }
                }
            }

            foreach ($stringParts as $newItem) {
                if (isset($newItem['identifier']) && !in_array($newItem['identifier'],$identifiersUpdated)){
                    if (isset($newItem['ci'])) {
                        unset($newItem['ci']);
                    }
                    $additionalDataArray[] = $newItem;
                    $needUpdate = true;
                }
            }

            foreach ($additionalDataArray as $index => $additionalItem) {
                if (isset($additionalItem['identifier']) && in_array($additionalItem['identifier'],$removeVars)){
                    unset($additionalDataArray[$index]);
                    $needUpdate = true;
                }
            }

            $additionalDataArray = array_values($additionalDataArray);

            if ($needUpdate == true) {
                $chat->additional_data_array = $additionalDataArray;
                $chat->additional_data = json_encode($additionalDataArray);
                $chat->operation_admin = 'lhinst.updateVoteStatus(' . $chat->id . ');';

                // Set priority if we find new after fetching additional data
                $priority = erLhcoreClassChatValidator::getPriorityByAdditionalData($chat);

                if ($priority !== false && $priority > $chat->priority) {
                    $chat->priority = $priority;
                }

                $db = ezcDbInstance::get();
                $db->beginTransaction();

                foreach ($messagesSave as $logMessage) {
                    $msg = new erLhcoreClassModelmsg();
                    $msg->msg = self::stripHtmlBBCode($logMessage);
                    $msg->chat_id = $chat->id;
                    $msg->user_id = -1;
                    $msg->time = time();
                    $msg->saveThis();

                    // Save as last message id
                    $chat->last_msg_id = $msg->id;
                }

                if (!empty($messagesSave)) {
                    $updateColumns[] = 'last_msg_id';
                }

                $chat->updateThis(array('update' => $updateColumns));

                $db->commit();

                if ($dispatchEvent === true) {
                    // Perhaps someone is listening for chat modifications
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.modified', array('log_data' => erLhcoreClassChat::getStateDiff($chat->chat_variables_array, $chatVariablesDataArray), 'chat' => & $chat, 'params' => array()));
                }
            }
        }

        return ['need_update' => $needUpdate, 'vars_changed' => $varsValuesChanged];
    }

    public static function getPriorityByAdditionalData($chat, $paramsExecution = array())
    {
        if (isset($paramsExecution['priority_id'])) {
           $filter = ['filter' => ['id' => $paramsExecution['priority_id']]];
        } else {
           $filter = ['sort' => 'sort_priority DESC, priority DESC', 'customfilter' => array('dep_id = 0 OR dep_id = ' .(int)$chat->dep_id)];
        }

        $priorityRules = erLhAbstractModelChatPriority::getList($filter);

        $prefixLog = 'chat_';
        if (isset($paramsExecution['alias'])) {
            $prefixLog = 'alias_';
            self::$routingActions[$prefixLog.'alias'][] = $paramsExecution['alias'];
        }

        self::$routingActions[$prefixLog.'chat_department'][] = $chat->dep_id;

        self::$routingActions[$prefixLog.'chat'][] = array_filter($chat->getState());

        foreach ($priorityRules as $priorityRule) {

            self::$routingActions[$prefixLog.'rule_checking'][] = $priorityRule->id;

            $ruleMatched = true;

            foreach ($priorityRule->value_array as $rule) {
                $valueToCompare = null;
                if (strpos($rule['field'],'additional_data') !== false) {
                    $additionalDataArray = $chat->additional_data_array;

                    if (is_array($additionalDataArray)) {
                        foreach ($additionalDataArray as $additionalItem) {
                            $valueCompare = false;

                            if (isset($additionalItem['identifier'])){
                                $valueCompare = $additionalItem['identifier'];
                            } elseif (isset($additionalItem['key'])){
                                $valueCompare = $additionalItem['key'];
                            }

                            if ($valueCompare !== false && $valueCompare == str_replace('additional_data.','',$rule['field'])) {
                                $valueToCompare = $additionalItem['value'];
                                break;
                            }
                        }
                    }
                } elseif (strpos($rule['field'],'chat_variable') === 0) {
                    $additionalDataArray = $chat->chat_variables_array;
                    if (is_array($additionalDataArray)) {
                        $variableName = str_replace('chat_variable.','', $rule['field']);
                        if (isset($chat->chat_variables_array[$variableName]) && $chat->chat_variables_array[$variableName] != '') {
                            $valueToCompare = $chat->chat_variables_array[$variableName];
                        }
                    }
                } elseif (strpos($rule['field'],'lhc.') !== false) {
                    $variableName = str_replace('lhc.','', $rule['field']);
                    if (isset($chat->{$variableName}) && $chat->{$variableName} != '') {
                        $valueToCompare = $chat->{$variableName};
                    }
                } elseif (strpos($rule['field'],'{') === 0) {
                    $valueToCompare = erLhcoreClassGenericBotWorkflow::translateMessage($rule['field'], array('rule_value' => $rule['value'], 'chat' => $chat, 'args' => ['chat' => $chat]));
                } elseif (strpos($rule['field'],'department_role') === 0) {
                    $valueToCompare = '';
                    $valueToCompareRole = \LiveHelperChat\Models\Brand\BrandMember::findOne(['filter' => ['dep_id' => $chat->dep_id]]);
                    if (is_object($valueToCompareRole)) {
                        $valueToCompare = $valueToCompareRole->role;
                    }
                }

                self::$routingActions[$prefixLog.'condition'][] = '['.$priorityRule->id.']'.$rule['field'] . json_encode($valueToCompare). $rule['comparator']  . json_encode($rule['value']);

                if ($valueToCompare !== null) {
                    if ($rule['comparator'] == '=' && $rule['value'] != $valueToCompare) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == '!=' && ($valueToCompare != $rule['value']) == false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == '>' && ($valueToCompare > $rule['value']) == false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == '>=' && ($valueToCompare >= $rule['value']) == false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == '<' && ($valueToCompare < $rule['value']) == false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == '<=' && ($valueToCompare <= $rule['value']) == false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == 'like' && erLhcoreClassGenericBotWorkflow::checkPresenceMessage(array(
                            'pattern' => $rule['value'],
                            'msg' => $valueToCompare,
                            'words_typo' => 0,
                        ))['found'] == false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == 'notlike' && erLhcoreClassGenericBotWorkflow::checkPresenceMessage(array(
                            'pattern' => $rule['value'],
                            'msg' => $valueToCompare,
                            'words_typo' => 0,
                        ))['found'] == true) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == 'contains' && strrpos(trim($valueToCompare), trim($rule['value'])) === false) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == 'in_list' && !in_array(trim($valueToCompare), explode('||', trim($rule['value'])))) {
                        $ruleMatched = false;
                        break;
                    } else if ($rule['comparator'] == 'in_list_lowercase' && !in_array(strtolower(trim($valueToCompare)), explode('||', strtolower(trim($rule['value']))))) {
                        $ruleMatched = false;
                        break;
                    }
                } else {
                    $ruleMatched = false;
                    break;
                }
            }

            if ($ruleMatched == true) {
                if (isset($paramsExecution['detailed']) && $paramsExecution['detailed'] == true) {
                    $canChangeDepartment = true;
                    if (!empty($priorityRule->present_role_is)) {
                        $canChangeDepartment = \LiveHelperChat\Models\Brand\BrandMember::getCount(['filter' => ['dep_id' => $chat->dep_id, 'role' => $priorityRule->present_role_is]]) > 0;
                    }

                    if ($canChangeDepartment === false) {
                        self::$routingActions[$prefixLog.'priority_chosen'][] = array('rule_id' => $priorityRule->id, 'priority' => $priorityRule->priority, 'dep_id' => $chat->dep_id);
                        return array('priority' => $priorityRule->priority, 'dep_id' => $chat->dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                    }

                    if (!empty($priorityRule->role_destination)) {
                        $presentRole = \LiveHelperChat\Models\Brand\BrandMember::findOne(['filter' => ['dep_id' => $chat->dep_id]]);
                        if (!is_object($presentRole)) {
                            self::$routingActions[$prefixLog.'priority_chosen'][] = array('rule_id' => $priorityRule->id, 'priority' => $priorityRule->priority, 'dep_id' => $chat->dep_id);
                            return array('priority' => $priorityRule->priority, 'dep_id' => $chat->dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                        }

                        $destinationBrandMember = \LiveHelperChat\Models\Brand\BrandMember::findOne(['filter' => ['brand_id' => $presentRole->brand_id, 'role' => $priorityRule->role_destination]]);

                        if (!is_object($destinationBrandMember)) {
                            self::$routingActions[$prefixLog.'priority_chosen'][] = array('rule_id' => $priorityRule->id, 'priority' => $priorityRule->priority, 'dep_id' => $chat->dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                            return array('priority' => $priorityRule->priority, 'dep_id' => $chat->dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                        }
                        self::$routingActions[$prefixLog.'priority_chosen'][] = array('rule_id' => $priorityRule->id, 'priority' => $priorityRule->priority, 'dep_id' => $destinationBrandMember->dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                        return array('priority' => $priorityRule->priority, 'dep_id' => $destinationBrandMember->dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                    } else {
                        self::$routingActions[$prefixLog.'priority_chosen'][] = array('rule_id' => $priorityRule->id, 'priority' => $priorityRule->priority, 'dep_id' => $priorityRule->dest_dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                        return array('priority' => $priorityRule->priority, 'dep_id' => $priorityRule->dest_dep_id, 'skip_bot' => $priorityRule->skip_bot === 1);
                    }

                } else {
                    return $priorityRule->priority;
                }
            }
        }

        return false;
    }

    public static $routingActions = [];

    public static function logRoutingActions($chat)
    {
        if (!empty(self::$routingActions)) {
            erLhcoreClassLog::write(json_encode(self::$routingActions,JSON_PRETTY_PRINT),
                ezcLog::SUCCESS_AUDIT,
                array(
                    'source' => 'lhc',
                    'category' => 'routing_priority',
                    'line' => __LINE__,
                    'file' => __FILE__,
                    'object_id' => (int)$chat->id
                )
            );
        }
    }

    /**
     * Chat variable ID's department requires. At least one of them has to be passed with valid data for chat to be started.
     */
    public static function getRequiredChatVariableIds($department) : array
    {
        if (!is_object($department) || !isset($department->bot_configuration_array['required_chat_vars']) || !is_array($department->bot_configuration_array['required_chat_vars'])) {
            return array();
        }

        return array_values(array_unique(array_filter(array_map('intval', $department->bot_configuration_array['required_chat_vars']))));
    }

    /**
     * Returns true if department has no required chat variables or at least one of them was passed with valid data.
     *
     * @param array $validChatVarIds ID's of chat variables which were passed with valid data
     */
    public static function isRequiredChatVariablesSatisfied($department, array $validChatVarIds) : bool
    {
        $requiredIds = self::getRequiredChatVariableIds($department);

        if (empty($requiredIds)) {
            return true;
        }

        return !empty(array_intersect($requiredIds, array_map('intval', $validChatVarIds)));
    }

    /**
     * Was chat variable passed with valid data.
     * Value has to be non empty and processed without failure.
     * Encrypted variables (type encrypted or try to decrypt first) have to be successfully decrypted.
     */
    public static function isChatVariableDataValid($jsVar, $val, bool $failed, bool $secure) : bool
    {
        if ($failed === true || $val === '' || $val === null) {
            return false;
        }

        if ((int)$jsVar->type === 3 || (int)$jsVar->try_decrypt === 1) {
            return $secure === true;
        }

        return true;
    }

    public static function getChatVariableDecryptOptions($jsVar) : array
    {
        return array(
            'require_authenticated_encryption' => isset($jsVar->require_auth_enc) && $jsVar->require_auth_enc == 1,
            'require_varexp' => isset($jsVar->require_varexp) && $jsVar->require_varexp == 1,
            'require_key_binding' => isset($jsVar->require_key_binding) && $jsVar->require_key_binding == 1,
        );
    }

    /**
     * Custom attributes passed by LHCChatOptions.attr (name_items) are disabled by default.
     * Returns false if passing is disabled, null if all attribute names are accepted,
     * otherwise an array of allowed lowercase attribute names.
     */
    public static function getAllowedCustomAttributes($start_data_fields)
    {
        if (!is_array($start_data_fields) || !isset($start_data_fields['custom_attr_enabled']) || $start_data_fields['custom_attr_enabled'] != true) {
            return false;
        }

        $allowed = array();

        if (isset($start_data_fields['custom_attr_allowed']) && is_string($start_data_fields['custom_attr_allowed'])) {
            foreach (preg_split('/[\r\n]+/', $start_data_fields['custom_attr_allowed']) as $name) {
                $name = mb_strtolower(trim($name));
                if ($name !== '') {
                    $allowed[] = $name;
                }
            }
        }

        return empty($allowed) ? null : $allowed;
    }

    /**
     * Returns start chat form settings for department. Department specific settings are used if they exist.
     */
    public static function getStartChatSettingsByDepartment($depId)
    {
        $depId = (int)$depId;

        if ($depId > 0) {
            $startDataDepartment = erLhcoreClassModelChatStartSettings::findOne(array('customfilter' => array("((`dep_ids` != '' AND JSON_CONTAINS(`dep_ids`,'" . $depId . "','$')) OR department_id = " . $depId . ")")));
            if ($startDataDepartment instanceof erLhcoreClassModelChatStartSettings) {
                return $startDataDepartment->data_array;
            }
        }

        return (array)erLhcoreClassModelChatConfig::fetch('start_chat_data')->data;
    }

    /**
     * Checks custom attribute name against result of getAllowedCustomAttributes
     */
    public static function isCustomAttributeAllowed($name, $customAttrAllowed)
    {
        if ($customAttrAllowed === false) {
            return false;
        }

        if ($customAttrAllowed === null) {
            return true;
        }

        return is_scalar($name) && in_array(mb_strtolower(trim((string)$name)), $customAttrAllowed, true);
    }

    /**
     * Removes untrusted custom attributes which are not allowed by start chat form settings
     */
    public static function filterCustomAttributes(array $attributes, $customAttrAllowed)
    {
        foreach ($attributes as $key => $value) {
            if (!self::isCustomAttributeAllowed($key, $customAttrAllowed)) {
                unset($attributes[$key]);
            }
        }
        return $attributes;
    }

    /**
     * Widget arguments (LHCChatOptions.opt / LHC_API.args) which can be forced to be passed only encrypted.
     * Argument name is used as key binding (AAD) value.
     */
    public static function getProtectableWidgetArguments() : array
    {
        return array('priority', 'subject_id', 'bot_id', 'trigger_id', 'tag', 'operator', 'ignore_bot', 'identifier', 'trigger_args');
    }

    /**
     * Protected arguments which hold string values. Others are numeric, except `tag` and `ignore_bot`.
     */
    private static $protectedStringArguments = array('identifier');

    /**
     * Returns list of widget arguments which have to be passed encrypted.
     */
    public static function getProtectedWidgetArguments($start_data_fields) : array
    {
        if (!is_array($start_data_fields) || !isset($start_data_fields['protected_args']) || !is_array($start_data_fields['protected_args'])) {
            return array();
        }

        return array_values(array_intersect(self::getProtectableWidgetArguments(), $start_data_fields['protected_args']));
    }

    public static function isWidgetArgumentProtected($name, $start_data_fields) : bool
    {
        return in_array($name, self::getProtectedWidgetArguments($start_data_fields), true);
    }

    /**
     * Start chat settings used for protected argument decryption.
     * Department specific key is used if it is set, otherwise global one.
     */
    private static function getProtectedArgumentKeyData(array $start_data_fields) : array
    {
        if (isset($start_data_fields['custom_fields_encryption']) && is_string($start_data_fields['custom_fields_encryption']) && $start_data_fields['custom_fields_encryption'] !== '') {
            return $start_data_fields;
        }

        return (array)erLhcoreClassModelChatConfig::fetch('start_chat_data')->data;
    }

    /**
     * Encrypted argument can be passed in URL path (popup) as URL safe base64 and in query string where `+` becomes a space.
     */
    public static function normalizeEncryptedArgument($value) : string
    {
        $value = trim(str_replace(' ', '+', (string)$value));

        if (strpos($value, lhSecurity::$v2Prefix) === 0) {
            $payload = strtr(substr($value, strlen(lhSecurity::$v2Prefix)), '-_', '+/');
            $payload = rtrim($payload, '.=');
            if (strlen($payload) % 4 !== 0) {
                $payload .= str_repeat('=', 4 - strlen($payload) % 4);
            }
            $value = lhSecurity::$v2Prefix . $payload;
        }

        return $value;
    }

    /**
     * Resolves widget argument value.
     * Not protected argument is returned as it is.
     * Protected argument has to be AES-256-GCM (v2) encrypted with argument name as key binding (AAD) and with expiration (__varex).
     * Returns null if protected argument can not be decrypted. In that case argument has to be ignored.
     * `$binding` overrides the key binding (AAD) when one argument holds several values (`trigger_args`).
     */
    public static function resolveWidgetArgument($name, $value, $start_data_fields, $binding = null)
    {
        if (!self::isWidgetArgumentProtected($name, $start_data_fields)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return self::decryptAdditionalFieldWithConfig(self::normalizeEncryptedArgument($value), self::getProtectedArgumentKeyData($start_data_fields), ($binding !== null ? $binding : $name), array(
                'require_authenticated_encryption' => true,
                'require_varexp' => true,
                'require_key_binding' => true,
            ));
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Removes or decrypts protected widget arguments from passed fields.
     * Decrypted numeric arguments are casted to integer.
     */
    public static function sanitizeWidgetArguments($fields, $start_data_fields)
    {
        if (!is_array($fields)) {
            return $fields;
        }

        foreach (self::getProtectedWidgetArguments($start_data_fields) as $name) {
            if (!array_key_exists($name, $fields) || $fields[$name] === '' || $fields[$name] === null) {
                continue;
            }

            if ($name == 'trigger_args') {
                $triggerArgs = self::sanitizeTriggerArgs($fields[$name], $start_data_fields);
                if (empty($triggerArgs)) {
                    unset($fields[$name]);
                } else {
                    $fields[$name] = $triggerArgs;
                }
                continue;
            }

            if ($name == 'tag') {
                $tag = self::sanitizeWidgetTag($fields[$name], $start_data_fields);
                if ($tag === '') {
                    unset($fields[$name]);
                } else {
                    $fields[$name] = $tag;
                }
                continue;
            }

            $value = self::resolveWidgetArgument($name, $fields[$name], $start_data_fields);

            if ($name == 'ignore_bot') {
                // Only explicitly enabled value is kept
                if ($value === '1' || $value === 'true') {
                    $fields[$name] = true;
                } else {
                    unset($fields[$name]);
                }
            } elseif (in_array($name, self::$protectedStringArguments, true)) {
                if ($value === null || $value === '') {
                    unset($fields[$name]);
                } else {
                    $fields[$name] = $value;
                }
            } elseif ($value === null || !is_numeric($value)) {
                unset($fields[$name]);
            } else {
                $fields[$name] = (int)$value;
            }
        }

        return $fields;
    }

    /**
     * Bot trigger arguments passed on chat start (`fields.trigger_args`), e.g. `{"{message_invisible_1}": "value"}`.
     * Only `{message_invisible_1}` ... `{message_invisible_10}` keys with string or integer values are kept.
     * If `trigger_args` is protected every value has to be encrypted like any other protected argument,
     * bound to its own slot name (`message_invisible_1` ... `message_invisible_10`), so a token issued
     * for one slot can not be moved to another. Plain or invalid values are dropped.
     */
    public static function sanitizeTriggerArgs($triggerArgs, $start_data_fields) : array
    {
        if (!is_array($triggerArgs)) {
            return array();
        }

        $protected = self::isWidgetArgumentProtected('trigger_args', $start_data_fields);

        $valid = array();
        foreach ($triggerArgs as $argKey => $argVal) {
            if (!is_string($argKey) || !preg_match('/^\{(message_invisible_(?:[1-9]|10))\}$/', $argKey, $matchesSlot) || !(is_int($argVal) || is_string($argVal))) {
                continue;
            }

            if ($protected === true) {
                $argVal = self::resolveWidgetArgument('trigger_args', (string)$argVal, $start_data_fields, $matchesSlot[1]);
                if (!is_string($argVal)) {
                    continue;
                }
            }

            $valid[$argKey] = $argVal;
        }

        return $valid;
    }

    /**
     * Returns string argument value. Empty string is returned if argument is protected and value is not valid.
     */
    public static function sanitizeWidgetString($name, $value, $start_data_fields) : string
    {
        if (!is_scalar($value) || (string)$value === '') {
            return '';
        }

        $value = self::resolveWidgetArgument($name, (string)$value, $start_data_fields);

        return is_string($value) ? $value : '';
    }

    /**
     * Tags can be combined by `lhc.addTag`. If tag argument is protected only encrypted parts are kept.
     */
    public static function sanitizeWidgetTag($tag, $start_data_fields) : string
    {
        if (!is_string($tag) || $tag === '') {
            return is_string($tag) ? $tag : '';
        }

        if (!self::isWidgetArgumentProtected('tag', $start_data_fields)) {
            return $tag;
        }

        $tags = array();
        foreach (explode(',', $tag) as $tagPart) {
            $tagPart = trim($tagPart);
            if ($tagPart === '') {
                continue;
            }
            $value = self::resolveWidgetArgument('tag', $tagPart, $start_data_fields);
            if (is_string($value) && $value !== '') {
                $tags[] = $value;
            }
        }

        return implode(',', $tags);
    }

    /**
     * Resolves survey passed as widget argument. Works the same way as theme alias.
     * Numeric value is survey ID, it's rejected if survey has an alias. Otherwise value is survey alias.
     * Returns survey ID or false.
     */
    public static function extractSurvey($surveyArgument)
    {
        if (!is_scalar($surveyArgument) || (string)$surveyArgument === '') {
            return false;
        }

        if (is_numeric($surveyArgument)) {
            $survey = erLhAbstractModelSurvey::fetch((int)$surveyArgument);
            // Don't expose survey which has alias
            if ($survey instanceof erLhAbstractModelSurvey && $survey->alias != '') {
                return false;
            }
        } elseif (preg_match('/^[a-zA-Z0-9_\-]+$/', (string)$surveyArgument)) {
            $survey = erLhAbstractModelSurvey::findOne(array('filter' => array('alias' => (string)$surveyArgument)));
        } else {
            return false;
        }

        return $survey instanceof erLhAbstractModelSurvey ? (int)$survey->id : false;
    }

    /**
     * Survey id's chosen by the system for the chat. These can be passed by ID even if survey has an alias.
     */
    public static function getTrustedSurveyIds($chat) : array
    {
        $ids = array();

        if ($chat->status_sub_arg != '') {
            $args = json_decode($chat->status_sub_arg, true);
            if (isset($args['survey_id']) && (int)$args['survey_id'] > 0) {
                $ids[] = (int)$args['survey_id'];
            }
        }

        $chatVariables = $chat->chat_variables_array;
        if (isset($chatVariables['lhc_ds']) && (int)$chatVariables['lhc_ds'] > 0) {
            $ids[] = (int)$chatVariables['lhc_ds'];
        }

        if ($chat->department instanceof erLhcoreClassModelDepartament && isset($chat->department->bot_configuration_array['survey_id']) && (int)$chat->department->bot_configuration_array['survey_id'] > 0) {
            $ids[] = (int)$chat->department->bot_configuration_array['survey_id'];
        }

        if ($chat->theme_id > 0) {
            $theme = erLhAbstractModelWidgetTheme::fetch($chat->theme_id);
            if ($theme instanceof erLhAbstractModelWidgetTheme && (int)$theme->widget_survey > 0) {
                $ids[] = (int)$theme->widget_survey;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Survey visitor is filling. Survey can be passed by alias.
     * Survey which has an alias can be passed by ID only if it was chosen by the system for this chat.
     */
    public static function getSurveyForChat($chat, $surveyArgument)
    {
        if (!is_scalar($surveyArgument) || (string)$surveyArgument === '') {
            return null;
        }

        if (!is_numeric($surveyArgument)) {
            $surveyId = self::extractSurvey($surveyArgument);
            return $surveyId !== false ? erLhAbstractModelSurvey::fetch($surveyId) : null;
        }

        $survey = erLhAbstractModelSurvey::fetch((int)$surveyArgument);

        if (!($survey instanceof erLhAbstractModelSurvey)) {
            return null;
        }

        if ($survey->alias != '' && !in_array((int)$survey->id, self::getTrustedSurveyIds($chat), true)) {
            return null;
        }

        return $survey;
    }

    public static function decryptAdditionalField($valueStore, $chat = null, $fieldIdentifier = '', array $options = array())
    {
        $defaultStartData = (array)erLhcoreClassModelChatConfig::fetch('start_chat_data')->data;
        $startData = $defaultStartData;

        if ($chat !== null && isset($chat->dep_id) && (int)$chat->dep_id > 0) {
            $startDataDepartment = erLhcoreClassModelChatStartSettings::findOne(array('customfilter' => array("((`dep_ids` != '' AND JSON_CONTAINS(`dep_ids`,'" . (int)$chat->dep_id . "','$')) OR department_id = " . (int)$chat->dep_id . ")")));

            if ($startDataDepartment instanceof erLhcoreClassModelChatStartSettings) {
                $departmentStartData = $startDataDepartment->data_array;
                if (isset($departmentStartData['custom_fields_encryption']) && !empty($departmentStartData['custom_fields_encryption'])) {
                    $startData = $departmentStartData;
                }
            }
        }

        return self::decryptAdditionalFieldWithConfig($valueStore, $startData, $fieldIdentifier, $options);
    }

    public static function decryptAdditionalFieldWithConfig($valueStore, array $startData, $fieldIdentifier = '', array $options = array())
    {
        if (!is_string($valueStore) || $valueStore === '') {
            throw new Exception('Encrypted value is empty');
        }

        $keyDecrypt = (isset($startData['custom_fields_encryption']) && is_string($startData['custom_fields_encryption']) && $startData['custom_fields_encryption'] !== '' ? $startData['custom_fields_encryption'] : null);

        if ($keyDecrypt === null) {
            throw new Exception('Encryption key is not configured');
        }

        $requireAuthEnc = array_key_exists('require_authenticated_encryption', $options)
            ? ($options['require_authenticated_encryption'] == true)
            : (isset($startData['custom_fields_require_auth_enc']) && $startData['custom_fields_require_auth_enc'] == true);
        $requireVarExp = isset($options['require_varexp']) && $options['require_varexp'] == true;
        $requireKeyBinding = isset($options['require_key_binding']) && $options['require_key_binding'] == true;
        $allowLegacy = !$requireAuthEnc && !$requireKeyBinding;
        $aad = is_string($fieldIdentifier) ? $fieldIdentifier : '';

        if (strpos($valueStore, lhSecurity::$v2Prefix) === 0) {
            if ($requireKeyBinding === true) {
                if ($aad === '') {
                    throw new Exception('Variable identifier is required for key-value binding');
                }
                $valueStore = lhSecurity::decrypt($valueStore, $keyDecrypt, $aad, false);
            } elseif ($aad !== '') {
                try {
                    $valueStore = lhSecurity::decrypt($valueStore, $keyDecrypt, $aad, false);
                } catch (Exception $e) {
                    // Allow v2 tokens encrypted without AAD when key-value binding is not enforced.
                    // Tokens encrypted with a different variable's AAD still fail authentication here.
                    $valueStore = lhSecurity::decrypt($valueStore, $keyDecrypt, '', false);
                }
            } else {
                $valueStore = lhSecurity::decrypt($valueStore, $keyDecrypt, '', false);
            }
        } else {
            if ($requireKeyBinding === true) {
                throw new Exception('Key-value binding requires authenticated encryption (v2)');
            }
            $valueStore = lhSecurity::decrypt($valueStore, $keyDecrypt, '', $allowLegacy);
        }

        // Legacy AES-256-CBC is not authenticated. About 1 of 256 tokens encrypted with a different key (or just random data)
        // has a valid padding and is "decrypted" to random bytes, which can not be stored in database or JSON.
        if (!mb_check_encoding($valueStore, 'UTF-8')) {
            throw new Exception('Decrypted value is not valid UTF-8');
        }

        $partsVal = explode('__varex', $valueStore);

        if (isset($partsVal[1]) && is_numeric($partsVal[1])) {
            if ((int)$partsVal[1] > time()) {
                $valueStore = $partsVal[0];
            } else {
                throw new Exception('Encrypted value has expired');
            }
        } elseif ($requireVarExp === true) {
            throw new Exception('Encrypted value requires expiration timestamp');
        }

        return $valueStore;
    }

    public static function sanitizeUntrustedOnlineAttr(array $onlineAttr, bool $allowNick = true) : array
    {
        if ($allowNick === false && isset($onlineAttr['username'])) {
            unset($onlineAttr['username']);
        }

        foreach ($onlineAttr as $key => $value) {
            if (is_string($key) && ($key === 'secure' || substr($key, -7) === '_secure')) {
                unset($onlineAttr[$key]);
                continue;
            }

            if (is_array($value)) {
                $onlineAttr[$key] = self::sanitizeUntrustedOnlineAttr($value, true);
            }
        }

        return $onlineAttr;
    }

    public static function validateUpdateAttribute($chat, $dataUpdate)
    {
    	if (is_array($dataUpdate)) {
    		$currentChatData = json_decode($chat->additional_data, true);
    		
    		if (!is_array($currentChatData)) {
    			$currentChatData = array();
    		}

    		$fieldsToUpdate = array_keys($dataUpdate);
	
    		// Removed hidden admin fields
    		foreach ($currentChatData as $key => $data) {
    			/**
    			 * Clean only if
    			 * 1. Field is hidden
    			 * 2. Field is hidden manually
    			 * 3. Field is back office custom field
    			 * */
    			if (in_array($data['key'], $fieldsToUpdate)) {
    				unset($currentChatData[$key]);
    			}
    		}

    		foreach ($dataUpdate as $field => $attrValue) {
    			
    			$valueStore = $attrValue['val'];
    			$hiddenField = false;
    			$secure = false;

    			if (isset($attrValue['enc']) && $attrValue['enc'] == true) {
    				$hiddenField = true;
	    			try {
	                     $valueStore = self::decryptAdditionalField($valueStore, $chat, is_string($field) ? $field : '');
                         $secure = true;
	                } catch (Exception $e) {
	                     $valueStore = $e->getMessage();
	                }
    			}
    			
    			$currentChatData[] = array('secure' => $secure, 'h' => $hiddenField, 'key' => $field, 'value' => $valueStore);
    		}
    		
    		// To reset index
    		$currentChatData = array_values($currentChatData);
    		
    		if (!empty($currentChatData)) {
    			$chat->additional_data = json_encode($currentChatData);
    		}
    	}
    }

    /**
     *
     * @desc
     *
     * @param $params
     *
     */
    public static function saveOfflineRequest($params) {

        $offlineData = erLhcoreClassModelChatConfig::fetch('offline_settings');
        $data = (array)$offlineData->data;

        if (!isset($data['do_not_save_offline']) || $data['do_not_save_offline'] == 0)
        {

            $additionalMessage = isset($data['offline_message']) && !empty($data['offline_message']) ? $data['offline_message'] : '[b]Visitor query[/b]:
{args.question}

[b]Phone[/b]: {args.chat.phone}
[b]E-mail[/b]: {args.chat.email}
[b]Nick[/b]: {args.chat.nick}
[b]Additional data[/b]: {args.chat.additional_data}';
            if (isset($params['question'])) {
                $params['question'] = trim(self::stripHtmlBBCode($params['question']));
            }
            $additionalMessage = erLhcoreClassGenericBotWorkflow::translateMessage($additionalMessage, array('keep_visitor_mask' => true, 'chat' => $params['chat'], 'args' => $params));
            $additionalMessage = self::stripHtmlBBCode(erLhcoreClassGenericBotWorkflow::restoreVisitorValues($additionalMessage, false));
            $prependMessage = '';

            // Save as offline request
            if (isset($params['chatprefill']) && $params['chatprefill'] instanceof erLhcoreClassModelChat) {
                // We do not want to store offline request as a new chat.
                $params['chat'] = $params['chatprefill'];
                $prependMessage = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Based on current chat.');
            }  else {
                $params['chat']->time = $params['chat']->pnd_time = time();
                $params['chat']->lsync = time();
                $params['chat']->status = erLhcoreClassModelChat::STATUS_PENDING_CHAT;
                $params['chat']->hash = erLhcoreClassChat::generateHash();
                $params['chat']->referrer = self::trackedUrl(isset($_POST['URLRefer']) ? $_POST['URLRefer'] : '');
                $params['chat']->session_referrer = self::trackedUrl(isset($_POST['r']) ? $_POST['r'] : '');
            }

            $params['chat']->status_sub = erLhcoreClassModelChat::STATUS_SUB_OFFLINE_REQUEST;

            if ( empty($params['chat']->nick) ) {
                $params['chat']->nick = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Visitor');
            }

            if ( empty($params['chat']->email) && isset($params['input_data']) && $params['input_data']->email != '' && filter_var($params['input_data']->email, FILTER_VALIDATE_EMAIL)) {
                $params['chat']->email = $params['input_data']->email;
            }

            $params['chat']->saveThis();

            // Assign subject configured in offline settings
            if (isset($data['subject_id']) && (int)$data['subject_id'] > 0) {
                $subjectChat = erLhAbstractModelSubjectChat::findOne(array('filter' => array('chat_id' => $params['chat']->id, 'subject_id' => (int)$data['subject_id'])));

                if (!($subjectChat instanceof erLhAbstractModelSubjectChat)) {
                    $subjectChat = new erLhAbstractModelSubjectChat();
                    $subjectChat->subject_id = (int)$data['subject_id'];
                    $subjectChat->chat_id = $params['chat']->id;
                    $subjectChat->saveThis();
                }
            }

            if ( $params['question'] != '' ) {
                // Store question as message
                $msg = new erLhcoreClassModelmsg();
                $msg->msg = $additionalMessage;
                $msg->chat_id = $params['chat']->id;
                $msg->user_id = 0;
                $msg->time = time();
                erLhcoreClassChat::getSession()->save($msg);

                // Store indication it's an offline message
                $msg = new erLhcoreClassModelmsg();
                $msg->msg = trim(erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','Offline request message was saved.') . ' ' . $prependMessage);
                $msg->chat_id = $params['chat']->id;
                $msg->user_id = -1;
                $msg->time = time();
                erLhcoreClassChat::getSession()->save($msg);

                $params['chat']->unanswered_chat = 0;
                $params['chat']->last_msg_id = $msg->id;
                $params['chat']->saveThis();
            }

            if (isset($params['input_data']) && $params['input_data']->has_file == true) {
                $fileData = erLhcoreClassModelChatConfig::fetch('file_configuration');
                $dataFile = (array)$fileData->data;
                $path = 'var/storage/' . date('Y') . 'y/' . date('m') . '/' . date('d') . '/' . $params['chat']->id . '/';

                erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.uploadfile.file_path', array('path' => & $path, 'storage_id' => $params['chat']->id));

                $clamav = false;

                if (isset($dataFile['clamav_enabled']) && $dataFile['clamav_enabled'] == true) {

                    $opts = array();

                    if (isset($dataFile['clamd_sock']) && !empty($dataFile['clamd_sock'])) {
                        $opts['clamd_sock'] = $dataFile['clamd_sock'];
                    }

                    if (isset($dataFile['clamd_sock_len']) && !empty($dataFile['clamd_sock_len'])) {
                        $opts['clamd_sock_len'] = $dataFile['clamd_sock_len'];
                    }

                    $clamav = new Clamav($opts);
                }

                $upload_handler = new erLhcoreClassFileUpload(array(
                    'antivirus' => $clamav,
                    'user_id' => 0,
                    'param_name' => 'File',
                    'max_file_size' => $dataFile['fs_max'] * 1024,
                    'accept_file_types_lhc' => '/\.(' . $dataFile['ft_us'] . ')$/i',
                    'chat' => $params['chat'],
                    'download_via_php' => true,
                    'upload_dir' => $path));

                if ($upload_handler->uploadedFile instanceof erLhcoreClassModelChatFile) {
                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('file.uploadfile.file_store', array('chat_file' => $upload_handler->uploadedFile));
                }
            }

            if (isset($data['close_offline']) && $data['close_offline'] == 1) {
                erLhcoreClassChatHelper::closeChat(array(
                    'chat' => & $params['chat'],
                    'user' => false,
                    'append_message' => ' ' . erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat','Offline message')
                ));
            }

            return true;
        }

        return false;
    }

    // Set's chat as a bot
    public static function setBot(& $chat, $params = array()) {

        $handler = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.genericbot_set_bot', array(
            'chat' => & $chat,
            'params' => $params
        ));

        if ($handler !== false) {
             return;
        }

        if ((isset($params['bot_id']) && $params['bot_id'] > 0) || (isset($chat->department->bot_configuration_array['bot_id']) && is_numeric($chat->department->bot_configuration_array['bot_id']) && $chat->department->bot_configuration_array['bot_id'] > 0)) {

            if (isset($params['bot_id']) && $params['bot_id'] > 0) {
                $bot = erLhcoreClassModelGenericBotBot::fetch($params['bot_id']);
                if (isset($params['bot_only_offline']) && $params['bot_only_offline'] === true) {
                    $botConfiguration['bot_only_offline'] = true;
                }
            } else {
                $botConfiguration = $chat->department->bot_configuration_array;
                $bot = erLhcoreClassModelGenericBotBot::fetch($botConfiguration['bot_id']);
            }

            if (
                $bot instanceof erLhcoreClassModelGenericBotBot && ((isset($params['bot_id']) && isset($params['trigger_id'])) ||
                    (
                        (!isset($botConfiguration['bot_only_offline']) || $botConfiguration['bot_only_offline'] == false) ||
                        (isset($botConfiguration['bot_only_offline']) && $botConfiguration['bot_only_offline'] == true && erLhcoreClassChat::isOnline($chat->dep_id,false, array('exclude_bot' => true)) == false)
                    )
                )) {

                $chat->status = erLhcoreClassModelChat::STATUS_BOT_CHAT;
                $chat->gbot_id = $bot->id;

                if (!isset($params['ignore_default']) || $params['ignore_default'] == false)
                {
                    erLhcoreClassGenericBotWorkflow::$setBotFlow = true;

                    if (isset($params['trigger_id']) && $params['trigger_id'] > 0) {
                        $botTrigger = erLhcoreClassModelGenericBotTrigger::fetch($params['trigger_id']);

                        // Trigger can be passed only if it supports it
                        if ($botTrigger instanceof erLhcoreClassModelGenericBotTrigger && $botTrigger->as_argument == 0) {
                            $botTrigger = null;
                        }

                    } else {
                        $botIds = $bot->getBotIds();
                        // Find default messages if there are any
                        $botTrigger = erLhcoreClassModelGenericBotTrigger::findOne(array('filterin' => array('bot_id' => $botIds), 'filter' => array('default' => 1)));
                    }

                    if ($botTrigger instanceof erLhcoreClassModelGenericBotTrigger && (!isset($params['trigger_id_executed']) || $params['trigger_id_executed'] != $botTrigger->id)) {

                        // set flag that we are executing everything in start chat mode
                        erLhcoreClassGenericBotWorkflow::$startChat = true;

                        $message = erLhcoreClassGenericBotWorkflow::processTrigger($chat, $botTrigger, false, array('args' => $params));

                        if (isset($params['trigger_button_id'])) {
                            $chat->saveThis();
                            if ($message instanceof erLhcoreClassModelmsg) {
                                erLhcoreClassGenericBotWorkflow::$setBotFlow = false;
                                erLhcoreClassGenericBotWorkflow::processTriggerClick($chat, $message, $params['trigger_button_id'], array('processed' => (isset($params['processed']) && $params['processed'] == true)));
                            }
                        } else if (isset($params['trigger_payload_id'])) {
                            $chat->saveThis();
                            if ($message instanceof erLhcoreClassModelmsg) {
                                erLhcoreClassGenericBotWorkflow::$setBotFlow = false;
                                erLhcoreClassGenericBotWorkflow::processButtonClick($chat, $message, $params['trigger_payload_id'], array('processed' => (isset($params['processed']) && $params['processed'] == true)));
                            }
                        }

                        if (isset($message) && $message instanceof erLhcoreClassModelmsg && $message->id > 0 && $message->id > $chat->last_msg_id) {
                            $chat->last_msg_id = $message->id;
                        }

                        if ((isset($params['msg']) || !(isset($bot->configuration_array['ign_btn_clk']) && $bot->configuration_array['ign_btn_clk'] == true)) && $chat->status == erLhcoreClassModelChat::STATUS_BOT_CHAT) {
                            $chatVariables = $chat->chat_variables_array;
                            if (!isset($chatVariables['msg_v'])) {
                                $chatVariables['msg_v'] = 1;
                            } else {
                                $chatVariables['msg_v']++;
                            }
                            $chat->chat_variables_array = $chatVariables;
                            $chat->chat_variables = json_encode($chatVariables);
                            $chat->updateThis(['update' => ['chat_variables']]);
                        }
                    }

                    erLhcoreClassGenericBotWorkflow::$setBotFlow = false;
                }
                $chat->has_unread_messages = 0;
                $chat->saveThis();
            } else {
                $msg = new erLhcoreClassModelmsg();
                $msg->msg = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/adminchat','Department is offline, bot cannot be assigned!');
                $msg->chat_id = $chat->id;
                $msg->user_id = -1;
                $msg->time = time();
                erLhcoreClassChat::getSession()->save($msg);
            }
        }
    }

    public static function setLanguageByBrowser($return = false) {
        // Detect user locale
        if(isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $parts = explode(';',$_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $languages = explode(',',$parts[0]);
            if (isset($languages[0])) {
                $locale = $languages[0];

                $db = ezcDbInstance::get();
                $stmt = $db->prepare('SELECT `siteaccess` FROM `lh_speech_language` INNER JOIN `lh_speech_language_dialect` ON `lh_speech_language_dialect`.`language_id` = `lh_speech_language`.`id` WHERE (`lh_speech_language_dialect`.`lang_code` = :lang_code OR `lh_speech_language_dialect`.`short_code` = :short_code) LIMIT 1');
                $stmt->bindValue(':lang_code', $locale, PDO::PARAM_STR);
                $stmt->bindValue(':short_code', $locale, PDO::PARAM_STR);
                $stmt->execute();

                $siteAccess = $stmt->fetchColumn();

                if ($siteAccess != '') {
                    if ($return == true) {
                        return $siteAccess;
                    } else {
                        erLhcoreClassSystem::setSiteAccess($siteAccess);
                    }
                }
            }
        }
    }
    
    public static function conditionsMatches($conditions, $params) {
        $groupedConditions = [];
        $conditionItems = $conditions;

        $isValid = true;

        foreach ($conditions as $indexCondition => $conditionItem) {
            $subItems[] = $indexCondition;
            $allItems[] = $indexCondition;
            if (isset($conditionItem['logic']) && $conditionItem['logic'] == 'or') {
                $nextConditionChild = true;
            } else {
                $nextConditionChild = false;
            }
            if ($nextConditionChild === false) {
                $groupedConditions[] = $subItems;
                $subItems = array();
            }
        }

        if (!empty($subItems)) {
            $groupedConditions[] = $subItems;
        }

        foreach ($groupedConditions as $groupedConditionItems) {
            $isValidSubItem = false;
            foreach ($groupedConditionItems as $groupedConditionItem) {
                $conditionsCurrent = $conditionItems[$groupedConditionItem];

                $conditionItemValid = false;

                $conditionAttr = $conditionsCurrent['field'];

                if (strpos($conditionAttr, '{args.') !== false) {
                    $matchesValues = array();
                    preg_match_all('~\{args\.((?:[^\{\}\}]++|(?R))*)\}~', $conditionAttr, $matchesValues);
                    if (!empty($matchesValues[0])) {
                        foreach ($matchesValues[0] as $indexElement => $elementValue) {
                            $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('is_online' => $params['is_online'], 'online_user' => $params['online_user']), $matchesValues[1][$indexElement], '.');
                            $conditionAttr = str_replace($elementValue, $valueAttribute['found'] == true ? $valueAttribute['value'] : 0, $conditionAttr);
                        }
                    }
                }

                $valueAttr = $conditionsCurrent['value'];
                if (strpos($valueAttr, '{args.') !== false) {
                    $matchesValues = array();
                    preg_match_all('~\{args\.((?:[^\{\}\}]++|(?R))*)\}~', $valueAttr, $matchesValues);
                    if (!empty($matchesValues[0])) {
                        foreach ($matchesValues[0] as $indexElement => $elementValue) {
                            $valueAttribute = erLhcoreClassGenericBotActionRestapi::extractAttribute(array('is_online' => $params['is_online'], 'online_user' => $params['online_user']), $matchesValues[1][$indexElement], '.');
                            $valueAttr = str_replace($elementValue, $valueAttribute['found'] == true ? $valueAttribute['value'] : 0, $valueAttr);
                        }
                    }
                }

                $replaceArray = array(
                    '{time}' => time()
                );

                // Remove internal variables
                $conditionAttr = str_replace(array_keys($replaceArray), array_values($replaceArray), $conditionAttr);
                $valueAttr = str_replace(array_keys($replaceArray), array_values($replaceArray), $valueAttr);

                if (!in_array($conditionsCurrent['comparator'],['like','notlike','contains'])) {
                    // Remove spaces
                    $conditionAttr = preg_replace('/\s+/', '', $conditionAttr);
                    $valueAttr = preg_replace('/\s+/', '', $valueAttr);

                    // Allow only mathematical operators
                    $conditionAttrMath = preg_replace("/[^\(\)\.\*\-\/\+0-9]+/", "", $conditionAttr);
                    $valueAttrMath = preg_replace("/[^\(\)\.\*\-\/\+0-9]+/", "", $valueAttr);

                    if ($conditionAttrMath != '' && $conditionAttrMath == $conditionAttr) {
                        // Evaluate if there is mathematical rules
                        try {
                            eval('$conditionAttr = ' . $conditionAttrMath . ";");
                        } catch (ParseError | DivisionByZeroError $e) {
                            // Do nothing
                        }
                    }

                    if ($valueAttrMath != '' && $valueAttrMath == $valueAttr) {
                        // Evaluate if there is mathematical rules
                        try {
                            eval('$valueAttr = ' . $valueAttrMath . ";");
                        } catch (ParseError | DivisionByZeroError $e) {
                            // Do nothing
                        }
                    }
                }

                if ($conditionsCurrent['comparator'] == 'eq' && ($conditionAttr == $valueAttr)) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'in' && in_array(mb_strtolower($conditionAttr),explode(',',mb_strtolower(str_replace(' ','',trim($valueAttr)))))) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'lt' && ($conditionAttr < $valueAttr)) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'lte' && ($conditionAttr <= $valueAttr)) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'neq' && ($conditionAttr != $valueAttr)) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'gte' && ($conditionAttr >= $valueAttr)) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'gt' && ($conditionAttr > $valueAttr)) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'like' && erLhcoreClassGenericBotWorkflow::checkPresenceMessage(array(
                        'pattern' => $valueAttr,
                        'msg' => $conditionAttr,
                        'words_typo' => 0,
                    ))['found'] == true) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'notlike' && erLhcoreClassGenericBotWorkflow::checkPresenceMessage(array(
                        'pattern' => $valueAttr,
                        'msg' => $conditionAttr,
                        'words_typo' => 0,
                    ))['found'] == false) {
                    $conditionItemValid = true;
                } else if ($conditionsCurrent['comparator'] == 'contains' && strrpos($conditionAttr,$valueAttr) !== false) {
                    $conditionItemValid = true;
                }

                if ($conditionItemValid == true) {
                    $isValidSubItem = true;
                }
            }

            if ($isValidSubItem == false) {
                $isValid = false;
                break; // No point to check anything else
            }
        }

        return $isValid;
    }

    public static function validatePreconditions($precondition, $params) {

        if (isset($precondition['maintenance_mode']) && $precondition['maintenance_mode'] == 1) {

            $valid = true;

            if (isset($precondition['maintenance']) && !empty($precondition['maintenance']) && !self::conditionsMatches($precondition['maintenance'], $params)){
                $valid = false;
            }

            if ($valid == true) {
                return [
                    'mode' => 'disable',
                    'sub_mode' => 'maintenance',
                    'show_widget' => (isset($precondition['maintenance_mode_widget']) && $precondition['maintenance_mode_widget'] == 1),
                    'message' => !empty($precondition['maintenance_mode_message']) ? $precondition['maintenance_mode_message'] : erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat','At this moment you can contact us via email only. Sorry for the inconveniences.')
                ];
            }
        }

        if (isset($precondition['online']) && !empty($precondition['online'])) {
            $onlineMode = self::conditionsMatches($precondition['online'], $params);
        } else {
            $onlineMode = true;
        }

        $offlineMode = false;
        // Disable only if there is online conditions OR there is disable conditions
        if (
            ((isset($precondition['online']) && !empty($precondition['online']) && $onlineMode == false) ||
            isset($precondition['offline']) && !empty($precondition['offline'])) &&
            isset($precondition['offline_enabled']) && $precondition['offline_enabled'] == true &&
            self::conditionsMatches($precondition['offline'], $params)
        ) {
            $offlineMode = true;
        }

        $disableMode = false;
        $messageDisable = '';
        if (
            $offlineMode == false &&
            (
                (isset($precondition['online']) && !empty($precondition['online']) && $onlineMode == false) ||
                isset($precondition['disable']) && !empty($precondition['disable'])
            ) &&
            isset($precondition['disable_enabled']) && $precondition['disable_enabled'] == true &&
            self::conditionsMatches($precondition['disable'], $params)
        ) {
            $disableMode = true;
            if (!isset($params['ignore_message'])) {
                $messageDisable = erLhcoreClassBBCode::make_clickable(htmlspecialchars(erLhcoreClassGenericBotWorkflow::translateMessage($precondition['disable_message'], array('online_user' => $params['online_user'], 'args' => $params))));
            }
        }

        if ($offlineMode == true) {
            return ['mode' => 'offline'];
        } else if ($disableMode == true) {
            if (empty($messageDisable)) {
                return ['mode' => 'terminate'];
            } else {
                return ['mode' => 'disable', 'message' => $messageDisable];
            }
        } else if ($onlineMode == true) {
            return ['mode' => 'online'];
        } else {
            return ['mode' => 'terminate'];
        }
    }
}

?>