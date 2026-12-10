<?php

class erLhcoreClassGeoHandler_freegeoip
{
    public static function getConfig()
    {
        return array(
            'name' => 'https://ipstack.com',
            'tab_id' => 'freegeoip',
            'position' => 10,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'freegeoip_key' => isset($geoData['freegeoip_key']) ? $geoData['freegeoip_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $data['freegeoip_key'] = isset($postData['freegeoip_key']) && is_string($postData['freegeoip_key']) ? trim($postData['freegeoip_key']) : '';

        if (empty($data['freegeoip_key'])) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter API Key!');
        }

        if (empty($errors)) {
            $responseDetection = self::getUserData((string)erLhcoreClassIPDetect::getServerAddress(), $data);
            if ($responseDetection == false || !isset($responseDetection->country_code) || !isset($responseDetection->country_name)) {
                $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages!');
            }
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $accessKey = isset($params['freegeoip_key']) ? $params['freegeoip_key'] : '';
        $response = erLhcoreClassModelChatOnlineUser::executeRequest('http://api.ipstack.com/' . $ip . '?access_key=' . $accessKey);

        if (!empty($response)) {
            $responseData = json_decode($response);
            if (is_object($responseData) && isset($responseData->country_code) && isset($responseData->country_name)) {
                $normalizedObject = new stdClass();
                $normalizedObject->country_code = strtolower((string)$responseData->country_code);
                $normalizedObject->country_name = (string)$responseData->country_name;
                $normalizedObject->lat = isset($responseData->latitude) ? substr((string)$responseData->latitude, 0, 10) : '';
                $normalizedObject->lon = isset($responseData->longitude) ? substr((string)$responseData->longitude, 0, 10) : '';
                $normalizedObject->city = (isset($responseData->city) ? $responseData->city : '') . (isset($responseData->region_name) && $responseData->region_name != '' ? ' || ' . $responseData->region_name : '');

                return $normalizedObject;
            }
        }

        return false;
    }
}
