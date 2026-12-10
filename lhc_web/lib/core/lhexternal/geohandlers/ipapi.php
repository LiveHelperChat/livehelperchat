<?php

class erLhcoreClassGeoHandler_ipapi
{
    public static function getConfig()
    {
        return array(
            'name' => 'https://ip-api.com',
            'tab_id' => 'ipapi',
            'position' => 60,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'api_key' => isset($geoData['ipapi_key']) ? $geoData['ipapi_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $data['ipapi_key'] = isset($postData['ipapi_key']) && is_string($postData['ipapi_key']) ? trim($postData['ipapi_key']) : '';

        $responseDetection = self::getUserData('8.8.8.8');
        if ($responseDetection == false || !isset($responseDetection->country_code)) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages and your API key is correct!');
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;

        $response = erLhcoreClassModelChatOnlineUser::executeRequest("http://ip-api.com/json/{$ip}");

        if (!empty($response)) {
            $responseData = json_decode($response, true);
            if (is_array($responseData)) {
                if (isset($responseData['status']) && $responseData['status'] == 'success') {
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = isset($responseData['countryCode']) ? strtolower((string)$responseData['countryCode']) : '';
                    $normalizedObject->country_name = isset($responseData['country']) ? (string)$responseData['country'] : '';
                    $normalizedObject->lat = isset($responseData['lat']) ? substr((string)$responseData['lat'], 0, 10) : '';
                    $normalizedObject->lon = isset($responseData['lon']) ? substr((string)$responseData['lon'], 0, 10) : '';
                    $normalizedObject->city = (isset($responseData['city']) ? $responseData['city'] : '') . (isset($responseData['region']) && $responseData['region'] != '' ? ' || ' . $responseData['region'] : '') . (isset($responseData['org']) && $responseData['org'] != '' ? ' || ' . $responseData['org'] : '');

                    return $normalizedObject;
                }
            }
            return false;
        }

        return false;
    }
}
