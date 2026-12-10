<?php

class erLhcoreClassGeoHandler_mod_geoip2
{
    public static function getConfig()
    {
        return array(
            'name' => 'mod_geoip2',
            'tab_id' => 'mod_geoip2',
            'position' => 20,
        );
    }

    public static function getParams($geoData)
    {
        return array(
            'country_code' => isset($geoData['mod_geo_ip_country_code']) ? $geoData['mod_geo_ip_country_code'] : '',
            'country_name' => isset($geoData['mod_geo_ip_country_name']) ? $geoData['mod_geo_ip_country_name'] : '',
            'mod_geo_ip_city_name' => isset($geoData['mod_geo_ip_city_name']) ? $geoData['mod_geo_ip_city_name'] : '',
            'mod_geo_ip_region_name' => isset($geoData['mod_geo_ip_region_name']) ? $geoData['mod_geo_ip_region_name'] : '',
            'mod_geo_ip_latitude' => isset($geoData['mod_geo_ip_latitude']) ? $geoData['mod_geo_ip_latitude'] : '',
            'mod_geo_ip_longitude' => isset($geoData['mod_geo_ip_longitude']) ? $geoData['mod_geo_ip_longitude'] : '',
        );
    }

    public static function processConfiguration(&$data, $postData)
    {
        $errors = array();

        $countryCode = isset($postData['ServerVariableGEOIP_COUNTRY_CODE']) && is_string($postData['ServerVariableGEOIP_COUNTRY_CODE']) ? trim($postData['ServerVariableGEOIP_COUNTRY_CODE']) : '';
        if ($countryCode !== '' && isset($_SERVER[$countryCode])) {
            $data['mod_geo_ip_country_code'] = $countryCode;
        } else {
            if ($countryCode !== '') {
                $data['mod_geo_ip_country_code'] = $countryCode;
            }
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Country code variable does not exist!');
        }

        $countryName = isset($postData['ServerVariableGEOIP_COUNTRY_NAME']) && is_string($postData['ServerVariableGEOIP_COUNTRY_NAME']) ? trim($postData['ServerVariableGEOIP_COUNTRY_NAME']) : '';
        if ($countryName !== '' && isset($_SERVER[$countryName])) {
            $data['mod_geo_ip_country_name'] = $countryName;
        } else {
            if ($countryName !== '') {
                $data['mod_geo_ip_country_name'] = $countryName;
            }
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Country name variable does not exist!');
        }

        $city = isset($postData['ServerVariableGEOIP_CITY']) && is_string($postData['ServerVariableGEOIP_CITY']) ? trim($postData['ServerVariableGEOIP_CITY']) : '';
        if ($city !== '') {
            $data['mod_geo_ip_city_name'] = $city;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter city variable!');
        }

        $data['mod_geo_ip_region_name'] = isset($postData['ServerVariableGEOIP_REGION']) && is_string($postData['ServerVariableGEOIP_REGION']) ? trim($postData['ServerVariableGEOIP_REGION']) : '';

        $latitude = isset($postData['ServerVariableGEOIP_LATITUDE']) && is_string($postData['ServerVariableGEOIP_LATITUDE']) ? trim($postData['ServerVariableGEOIP_LATITUDE']) : '';
        if ($latitude !== '') {
            $data['mod_geo_ip_latitude'] = $latitude;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter latitude variable!');
        }

        $longitude = isset($postData['ServerVariableGEOIP_LONGITUDE']) && is_string($postData['ServerVariableGEOIP_LONGITUDE']) ? trim($postData['ServerVariableGEOIP_LONGITUDE']) : '';
        if ($longitude !== '') {
            $data['mod_geo_ip_longitude'] = $longitude;
        } else {
            $errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please enter longitude variable!');
        }

        return $errors;
    }

    public static function getUserData($ip, $params = array())
    {
        if (isset($params['country_code'], $params['country_name']) && isset($_SERVER[$params['country_code']]) && isset($_SERVER[$params['country_name']])) {
            $normalizedObject = new stdClass();
            $normalizedObject->country_code = strtolower($_SERVER[$params['country_code']]);
            $normalizedObject->country_name = strtolower($_SERVER[$params['country_name']]);
            $normalizedObject->city = isset($params['mod_geo_ip_city_name']) && isset($_SERVER[$params['mod_geo_ip_city_name']]) ? $_SERVER[$params['mod_geo_ip_city_name']] : '';
            $normalizedObject->city .= isset($params['mod_geo_ip_region_name']) && $params['mod_geo_ip_region_name'] != '' && isset($_SERVER[$params['mod_geo_ip_region_name']]) ? ' || ' . $_SERVER[$params['mod_geo_ip_region_name']] : '';
            $normalizedObject->lat = isset($params['mod_geo_ip_latitude']) && isset($_SERVER[$params['mod_geo_ip_latitude']]) ? substr($_SERVER[$params['mod_geo_ip_latitude']], 0, 10) : '0';
            $normalizedObject->lon = isset($params['mod_geo_ip_longitude']) && isset($_SERVER[$params['mod_geo_ip_longitude']]) ? substr($_SERVER[$params['mod_geo_ip_longitude']], 0, 10) : '0';

            return $normalizedObject;
        }

        return false;
    }
}
