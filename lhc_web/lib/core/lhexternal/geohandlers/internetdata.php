<?php

class erLhcoreClassGeoHandler_internetdata
{
    public static function getConfig()
    {
        return array(
            'name' => 'https://internetdata.io',
            'tab_id' => 'internetdata',
            'position' => 80,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'internetdata_key' => isset($geoData['internetdata_key']) ? $geoData['internetdata_key'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $data['internetdata_key'] = isset($postData['internetdata_key']) && is_string($postData['internetdata_key']) ? trim($postData['internetdata_key']) : '';

        $responseDetection = self::getUserData('8.8.8.8', array('internetdata_key' => $data['internetdata_key']));
        if ($responseDetection == false || !isset($responseDetection->country_code)) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that your service provider allows you to make requests to remote pages and your API key is correct!');
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        $ip = (isset($params['ip']) && !empty($params['ip'])) ? $params['ip'] : $ip;

        // The API key is optional, it works without one
        $headers = array();
        if (isset($params['internetdata_key']) && $params['internetdata_key'] != '') {
            $headers[] = 'Authorization: Bearer ' . $params['internetdata_key'];
        }

        $response = erLhcoreClassModelChatOnlineUser::executeRequest('https://api.internetdata.io/' . rawurlencode($ip), $headers);

        if (!empty($response)) {
            $responseData = json_decode($response, true);
            if (is_array($responseData)) {
                if (isset($responseData['location']['country']) && $responseData['location']['country'] != '') {
                    $location = $responseData['location'];
                    $normalizedObject = new stdClass();
                    $normalizedObject->country_code = strtolower((string)$location['country']);
                    $normalizedObject->country_name = isset($location['country_name']) ? (string)$location['country_name'] : '';
                    // City, region and coordinates come with a paid API key only
                    $normalizedObject->lat = isset($location['latitude']) ? substr((string)$location['latitude'], 0, 10) : '';
                    $normalizedObject->lon = isset($location['longitude']) ? substr((string)$location['longitude'], 0, 10) : '';
                    $normalizedObject->city = implode(' || ', array_filter(array(
                        isset($location['city']) ? (string)$location['city'] : '',
                        isset($location['region']) ? (string)$location['region'] : '',
                        isset($responseData['asn']['name']) ? (string)$responseData['asn']['name'] : '',
                    ), 'strlen'));
                    return $normalizedObject;
                }
            }
            return false;
        }

        return false;
    }
}
