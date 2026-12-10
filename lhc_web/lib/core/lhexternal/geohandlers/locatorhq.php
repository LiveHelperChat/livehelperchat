<?php

class erLhcoreClassGeoHandler_locatorhq
{
    public static function getConfig()
    {
        return array(
            'name' => 'http://www.locatorhq.com',
            'tab_id' => 'panel4',
            'position' => 50,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'username' => isset($geoData['locatorhqusername']) ? $geoData['locatorhqusername'] : '',
            'api_key' => isset($geoData['locatorhq_api_key']) ? $geoData['locatorhq_api_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();

        $apiKey = isset($postData['locatorhqAPIKey']) && is_string($postData['locatorhqAPIKey']) ? trim($postData['locatorhqAPIKey']) : '';
        if ($apiKey !== '') {
            $data['locatorhq_api_key'] = $apiKey;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter the API key!');
        }

        $username = isset($postData['locatorhqUsername']) && is_string($postData['locatorhqUsername']) ? trim($postData['locatorhqUsername']) : '';
        if ($username !== '') {
            $data['locatorhqusername'] = $username;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter the API username!');
        }

        $ip = isset($postData['locatorhqIP']) && is_string($postData['locatorhqIP']) ? trim($postData['locatorhqIP']) : '';
        if ($ip !== '') {
            $data['locatorhqip'] = $ip;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter IP!');
        }

        if (empty($errors)) {
            $responseDetection = self::getUserData((string)erLhcoreClassIPDetect::getServerAddress(), array(
                'ip' => $data['locatorhqip'],
                'username' => $data['locatorhqusername'],
                'api_key' => $data['locatorhq_api_key'],
            ));
            if ($responseDetection == false || !isset($responseDetection->country_code)) {
                $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages and your API key and username is correct!');
            }
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;
        $username = isset($params['username']) ? $params['username'] : '';
        $apiKey = isset($params['api_key']) ? $params['api_key'] : '';

        $response = erLhcoreClassModelChatOnlineUser::executeRequest("http://api.locatorhq.com/?user={$username}&key={$apiKey}&ip={$ip}&format=json");

        if (!empty($response)) {
            $responseData = json_decode($response);
            if (is_object($responseData) && isset($responseData->countryCode)) {
                $normalizedObject = new stdClass();
                $normalizedObject->country_code = strtolower((string)$responseData->countryCode);
                $normalizedObject->country_name = isset($responseData->countryName) ? (string)$responseData->countryName : '';
                $normalizedObject->lat = isset($responseData->latitude) ? substr((string)$responseData->latitude, 0, 10) : '';
                $normalizedObject->lon = isset($responseData->longitude) ? substr((string)$responseData->longitude, 0, 10) : '';
                $normalizedObject->city = (isset($responseData->city) ? $responseData->city : '') . (isset($responseData->region) && $responseData->region != '' ? ' || ' . $responseData->region : '');

                return $normalizedObject;
            }
            return false;
        }

        return false;
    }
}
