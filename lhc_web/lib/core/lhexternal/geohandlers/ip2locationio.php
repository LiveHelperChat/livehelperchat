<?php

class erLhcoreClassGeoHandler_ip2locationio
{
    public static function getConfig()
    {
        return array(
            'name' => 'https://www.ip2location.io',
            'tab_id' => 'ip2locationio',
            'position' => 90,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'ip2locationio_key' => isset($geoData['ip2locationio_key']) ? $geoData['ip2locationio_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $data['ip2locationio_key'] = isset($postData['ip2locationio_key']) && is_string($postData['ip2locationio_key']) ? trim($postData['ip2locationio_key']) : '';

        if ($data['ip2locationio_key'] == '') {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter your API key!');
            return $errors;
        }

        $responseDetection = self::getUserData('8.8.8.8', array('ip2locationio_key' => $data['ip2locationio_key']));
        if ($responseDetection == false || !isset($responseDetection->country_code)) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages and your API key is correct!');
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;
        $apiKey = isset($params['ip2locationio_key']) ? $params['ip2locationio_key'] : '';

        $response = erLhcoreClassModelChatOnlineUser::executeRequest('https://api.ip2location.io/?key=' . rawurlencode($apiKey) . '&ip=' . rawurlencode($ip) . '&format=json');

        if (!empty($response)) {
            $responseData = json_decode($response, true);
            if (is_array($responseData)) {
                if (isset($responseData['country_code']) && $responseData['country_code'] != '') {
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = strtolower((string)$responseData['country_code']);
                    $normalizedObject->country_name = isset($responseData['country_name']) ? (string)$responseData['country_name'] : '';
                    $normalizedObject->lat = isset($responseData['latitude']) ? substr((string)$responseData['latitude'], 0, 10) : '';
                    $normalizedObject->lon = isset($responseData['longitude']) ? substr((string)$responseData['longitude'], 0, 10) : '';

                    // Use the time zone if the city is unknown
                    $city = isset($responseData['city_name']) ? trim((string)$responseData['city_name']) : '';
                    if ($city == '' || $city == '-') {
                        $city = isset($responseData['time_zone']) ? trim((string)$responseData['time_zone']) : '';
                    }
                    $region = isset($responseData['region_name']) ? trim((string)$responseData['region_name']) : '';
                    $normalizedObject->city = $city . ($region != '' && $region != '-' ? ' || ' . $region : '');

                    return $normalizedObject;
                }
            }
            return false;
        }

        return false;
    }
}
