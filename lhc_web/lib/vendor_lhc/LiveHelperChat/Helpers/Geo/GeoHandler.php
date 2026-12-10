<?php

namespace LiveHelperChat\Helpers\Geo;

class GeoHandler
{
    public static function getGeoHandlerClass($service)
    {
        static $loaded = array();

        if (!is_string($service) || !preg_match('/^[a-zA-Z0-9_]+$/', $service)) {
            return false;
        }

        if (array_key_exists($service, $loaded)) {
            return $loaded[$service];
        }

        $file = 'lib/core/lhexternal/geohandlers/' . $service . '.php';

        if (!is_file($file)) {
            $loaded[$service] = false;
            return false;
        }

        require_once $file;

        $className = 'erLhcoreClassGeoHandler_' . $service;

        if (class_exists($className, false)) {
            $loaded[$service] = $className;
            return $className;
        }

        $loaded[$service] = false;
        return false;
    }

    public static function getGeoHandlers()
    {
        $handlers = array();

        if (!is_dir('lib/core/lhexternal/geohandlers')) {
            return $handlers;
        }

        $files = glob('lib/core/lhexternal/geohandlers/*.php');

        if (!is_array($files)) {
            return $handlers;
        }

        foreach ($files as $file) {
            $identifier = basename($file, '.php');
            $className = self::getGeoHandlerClass($identifier);

            if ($className === false || !method_exists($className, 'getConfig')) {
                continue;
            }

            $config = $className::getConfig();

            if (!is_array($config)) {
                continue;
            }

            $config['identifier'] = $identifier;
            $config['class'] = $className;

            if (!isset($config['name'])) {
                $config['name'] = $identifier;
            }

            if (!isset($config['tab_id']) || !preg_match('/^[a-zA-Z0-9_-]+$/', $config['tab_id'])) {
                $config['tab_id'] = 'geo-handler-' . $identifier;
            }

            $handlers[$identifier] = $config;
        }

        uasort($handlers, function ($a, $b) {
            $posA = isset($a['position']) ? (int)$a['position'] : 100;
            $posB = isset($b['position']) ? (int)$b['position'] : 100;
            if ($posA === $posB) {
                return strcmp($a['identifier'], $b['identifier']);
            }
            return $posA <=> $posB;
        });

        return $handlers;
    }

    public static function getGeoServiceParams($geoData)
    {
        $service = isset($geoData['geo_service_identifier']) ? $geoData['geo_service_identifier'] : '';
        $handlerClass = self::getGeoHandlerClass($service);

        if ($handlerClass !== false && method_exists($handlerClass, 'getParams')) {
            return $handlerClass::getParams($geoData);
        }

        return array();
    }

    public static function processGeoHandlerConfiguration($service, &$data, $postData)
    {
        $handlerClass = self::getGeoHandlerClass($service);

        if ($handlerClass === false || !method_exists($handlerClass, 'processConfiguration')) {
            return array(
                \erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers', 'Please choose a service provider!')
            );
        }

        $data['geo_service_identifier'] = $service;

        return $handlerClass::processConfiguration($data, $postData);
    }

    public static function getUserData($service, $ip, $params = array())
    {
        $handlerClass = self::getGeoHandlerClass($service);

        if ($handlerClass !== false && method_exists($handlerClass, 'getUserData')) {
            return $handlerClass::getUserData($ip, $params);
        }

        return false;
    }
}
