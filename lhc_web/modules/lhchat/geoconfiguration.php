<?php

$response = erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.geoconfiguration', array());

$tpl = erLhcoreClassTemplate::getInstance( 'lhchat/geoconfiguration.tpl.php');

$geoData = erLhcoreClassModelChatConfig::fetch('geo_data');
$data = (array)$geoData->data;

$geoHandlers = \LiveHelperChat\Helpers\Geo\GeoHandler::getGeoHandlers();

$geoLocationData = erLhcoreClassModelChatConfig::fetch('geo_location_data');
$dataLocation = (array)$geoLocationData->data;


if ( isset($_POST['test_ip_button']) ) {
    $onlineUser = new erLhcoreClassModelChatOnlineUser();
    $onlineUser->ip = $_POST['test_ip'];
    erLhcoreClassModelChatOnlineUser::detectLocation($onlineUser);
    echo erLhcoreClassChat::safe_json_encode(['result' =>
        json_encode([
            'user_country_name' => $onlineUser->user_country_name,
            'user_country_code' => $onlineUser->user_country_code,
            'city' => $onlineUser->city,
            'lat' => $onlineUser->lat,
            'lon' => $onlineUser->lon,
        ],JSON_PRETTY_PRINT)
    ]);
    exit;
}

if ( isset($_POST['store_map']) ) {
	$definition = array(
			'zoom' => new ezcInputFormDefinitionElement(
					ezcInputFormDefinitionElement::OPTIONAL, 'int',array('min_range' => 1)
			),
			'lat' => new ezcInputFormDefinitionElement(
					ezcInputFormDefinitionElement::OPTIONAL, 'float'
			),
			'lng' => new ezcInputFormDefinitionElement(
					ezcInputFormDefinitionElement::OPTIONAL, 'float'
			),
			'gmaps_api_key' => new ezcInputFormDefinitionElement(
					ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
			)
	);

	$Errors = array();

	$form = new ezcInputForm( INPUT_POST, $definition );
	$Errors = array();

	if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
		erLhcoreClassModule::redirect('chat/geoconfiguration');
		exit;
	}

	if ( $form->hasValidData( 'zoom' )) {
		$dataLocation['zoom'] = $form->zoom;
	} else {
		$dataLocation['zoom'] = 3;
	}

	if ( $form->hasValidData( 'gmaps_api_key' )) {
		$dataLocation['gmaps_api_key'] = $form->gmaps_api_key;
	} else {
		$dataLocation['gmaps_api_key'] = '';
	}

	if ( $form->hasValidData( 'lat' )) {
		$dataLocation['lat'] = $form->lat;
	} else {
		$dataLocation['lat'] = '35.416';
	}

	if ( $form->hasValidData( 'lng' )) {
		$dataLocation['lng'] = $form->lng;
	} else {
		$dataLocation['lng'] = '19.121';
	}

	$geoLocationData->value = serialize($dataLocation);
	$geoLocationData->saveThis();
	exit;
}



if ( isset($_POST['StoreGeoIPConfiguration']) ) {

    $definition = array(
        'UseGeoIP' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
        ),
        'GeoDetectionEnabled' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
        ),
        'MaxMindDetectionType' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
        )
    );

    $form = new ezcInputForm( INPUT_POST, $definition );
    $Errors = array();

    if ( $form->hasValidData( 'GeoDetectionEnabled' ) && $form->GeoDetectionEnabled == true ) {
        $data['geo_detection_enabled'] = 1;
    } else {
        $data['geo_detection_enabled'] = 0;
    }

    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
    	erLhcoreClassModule::redirect('chat/geoconfiguration');
    	exit;
    }

    if ($data['geo_detection_enabled'] == 1) {
        if ( $form->hasValidData( 'UseGeoIP' ) && $form->UseGeoIP != '' ) {

            if ($form->UseGeoIP == 'max_mind') {
                $data['geo_service_identifier'] = 'max_mind';
                $data['max_mind_detection_type'] = $form->hasValidData('MaxMindDetectionType') ? $form->MaxMindDetectionType : 'city';
                $data['max_mind_city_location'] = 'var/external/geoip/GeoLite2-City.mmdb';

                if ($data['max_mind_detection_type'] == 'city' && !file_exists($data['max_mind_city_location'])) {
                	$Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','MaxMind city file does not exists!');
                } elseif (!file_exists('var/external/geoip/GeoLite2-Country.mmdb')) {
                	$data['max_mind_detection_type'] = 'country';
                	$Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','MaxMind country file does not exists!');
                }

                if (empty($Errors)) {
	                $responseDetection = erLhcoreClassModelChatOnlineUser::getUserData('max_mind','94.23.200.91',array('city_file' => $data['max_mind_city_location'],'detection_type' => $data['max_mind_detection_type']));
	                if ( $responseDetection == false || !isset($responseDetection->country_code) || !isset($responseDetection->country_name) ) {
	                    $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Setting service provider failed, please check that MaxMind database files exists!');
	                }
                }
            } elseif (isset($geoHandlers[$form->UseGeoIP])) {
                $Errors = \LiveHelperChat\Helpers\Geo\GeoHandler::processGeoHandlerConfiguration($form->UseGeoIP, $data, $_POST);
            } else {
                $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Please choose a service provider!');
            }

        } else {
            $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Please choose a service provider!');
        }
    }

    if (count($Errors) == 0) {
        $geoData->value = serialize($data);
        $geoData->saveThis();
        $tpl->set('updated','done');
    }  else {
        $tpl->set('errors',$Errors);
    }

}

$tpl->set('geo_data',$data);
$tpl->set('geo_handlers',$geoHandlers);
$tpl->set('geo_location_data',$dataLocation);

$Result['content'] = $tpl->fetch();
$Result['path'] = array(
array('url' => erLhcoreClassDesign::baseurl('chat/onlineusers'), 'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Online users')),
array('title' => erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','GEO detection configuration')));


?>