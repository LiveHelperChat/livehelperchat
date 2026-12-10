<?php

class erLhcoreClassGeoHandler_ipinfodbcom
{
    public static function getConfig()
    {
        return array(
            'name' => 'http://ipinfodb.com',
            'tab_id' => 'panel3',
            'position' => 40,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'api_key' => isset($geoData['ipinfodbcom_api_key']) ? $geoData['ipinfodbcom_api_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $apiKey = isset($postData['ipinfodbAPIKey']) && is_string($postData['ipinfodbAPIKey']) ? trim($postData['ipinfodbAPIKey']) : '';

        if ($apiKey !== '') {
            $data['ipinfodbcom_api_key'] = $apiKey;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter the API key!');
        }

        if (empty($errors)) {
            $responseDetection = self::getUserData((string)erLhcoreClassIPDetect::getServerAddress(), array('api_key' => $data['ipinfodbcom_api_key']));
            if ($responseDetection == false || !isset($responseDetection->country_code)) {
                $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages and your API key is correct!');
            }
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $apiKey = isset($params['api_key']) ? $params['api_key'] : '';
        $response = erLhcoreClassModelChatOnlineUser::executeRequest("http://api.ipinfodb.com/v3/ip-city/?key={$apiKey}&ip={$ip}&format=json");

        if (!empty($response)) {
            $responseData = json_decode($response);
            if (is_object($responseData)) {
                if (isset($responseData->statusCode) && $responseData->statusCode == 'OK') {
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = isset($responseData->countryCode) ? strtolower((string)$responseData->countryCode) : '';
                    $normalizedObject->country_name = isset($responseData->countryName) ? (string)$responseData->countryName : '';
                    $normalizedObject->lat = isset($responseData->latitude) ? substr((string)$responseData->latitude, 0, 10) : '';
                    $normalizedObject->lon = isset($responseData->longitude) ? substr((string)$responseData->longitude, 0, 10) : '';
                    $normalizedObject->city = (isset($responseData->cityName) ? $responseData->cityName : '') . (isset($responseData->regionName) && $responseData->regionName != '' ? ' || ' . $responseData->regionName : '');
                    return $normalizedObject;
                }
            }
        }

        return false;
    }
}
