<?php

class erLhcoreClassGeoHandler_abstractapi
{
    public static function getConfig()
    {
        return array(
            'name' => 'https://www.abstractapi.com',
            'tab_id' => 'abstractapi',
            'position' => 70,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'abstractapi_key' => isset($geoData['abstractapi_key']) ? $geoData['abstractapi_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $data['abstractapi_key'] = isset($postData['abstractapi_key']) && is_string($postData['abstractapi_key']) ? trim($postData['abstractapi_key']) : '';

        $responseDetection = self::getUserData('8.8.8.8', array('abstractapi_key' => $data['abstractapi_key']));
        if ($responseDetection == false || !isset($responseDetection->country_code)) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages and your API key is correct!');
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;
        $apiKey = isset($params['abstractapi_key']) ? $params['abstractapi_key'] : '';

        $response = erLhcoreClassModelChatOnlineUser::executeRequest("https://ipgeolocation.abstractapi.com/v1/?api_key={$apiKey}&ip_address={$ip}");

        if (!empty($response)) {
            $responseData = json_decode($response, true);
            if (is_array($responseData)) {
                if (isset($responseData['country_code']) && $responseData['country_code'] != '') {
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = strtolower((string)$responseData['country_code']);
                    $normalizedObject->country_name = isset($responseData['country']) ? (string)$responseData['country'] : '';
                    $normalizedObject->lat = isset($responseData['latitude']) ? substr((string)$responseData['latitude'], 0, 10) : '';
                    $normalizedObject->lon = isset($responseData['longitude']) ? substr((string)$responseData['longitude'], 0, 10) : '';
                    $normalizedObject->city = (isset($responseData['city']) ? $responseData['city'] : '') . (isset($responseData['region']) && $responseData['region'] != '' ? ' || ' . $responseData['region'] : '') . (isset($responseData['connection']['autonomous_system_organization']) && $responseData['connection']['autonomous_system_organization'] != '' ? ' || ' . $responseData['connection']['autonomous_system_organization'] : '');
                    return $normalizedObject;
                }
            }
            return false;
        }

        return false;
    }
}
