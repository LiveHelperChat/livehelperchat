<?php

class erLhcoreClassGeoHandler_php_geoip
{
    public static function getConfig()
    {
        return array(
            'name' => 'PHP-GeoIP',
            'tab_id' => 'phpgeoip',
            'position' => 30,
        );
    }

    public static function getParams($geoData)
    {
        return array();
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();
        $responseDetection = self::getUserData('8.8.8.8');

        if ($responseDetection == false || !isset($responseDetection->country_code)) {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Setting service provider failed, please check that you have installed php-GeoIP module and GeoIPCity.dat file is available!');
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        if (function_exists('geoip_record_by_name')) {
            $data = @geoip_record_by_name($ip);

            if ($data !== null && $data !== false) {
                $normalizedObject = new stdClass();
                $normalizedObject->country_code = isset($data['country_code']) ? strtolower($data['country_code']) : '';
                $normalizedObject->country_name = isset($data['country_name']) ? strtolower($data['country_name']) : '';
                $normalizedObject->city = isset($data['city']) ? strtolower($data['city']) : '';
                $normalizedObject->city .= isset($data['region']) ? ' || ' . strtolower($data['region']) : '';
                $normalizedObject->lat = isset($data['latitude']) ? substr(strtolower((string)$data['latitude']), 0, 10) : '';
                $normalizedObject->lon = isset($data['longitude']) ? substr(strtolower((string)$data['longitude']), 0, 10) : '';
                return $normalizedObject;
            }
        }

        return false;
    }
}
