<h1><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','GEO detection configuration');?></h1>

<?php if (isset($errors)) : ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
<?php endif; ?>

<?php if (isset($updated) && $updated == 'done') : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Settings updated'); ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
<?php endif; ?>


<div role="tabpanel" ng-non-bindable>

	<!-- Nav tabs -->
	<ul class="nav nav-tabs" role="tablist" data-remember="true">
		<li role="presentation" class="nav-item"><a class="active nav-link" href="#geoconfiguration" aria-controls="geoconfiguration" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','GEO detection configuration');?></a></li>
		<li role="presentation" class="nav-item"><a class="nav-link" id="map-activator" href="#mapoptions" aria-controls="mapoptions" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Map location')?></a></li>
		<li role="presentation" class="nav-item"><a class="nav-link" id="testgeo-activator" href="#testgeo" aria-controls="testgeo" role="tab" data-bs-toggle="tab"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Test GEO')?></a></li>
	</ul>

	<!-- Tab panes -->
	<div class="tab-content">
		<div role="tabpanel" class="tab-pane active" id="geoconfiguration">
			<form action="" method="post">

                <?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

                <label><input type="checkbox" id="id_GeoDetectionEnabled" name="GeoDetectionEnabled" value="on" <?php isset($geo_data['geo_detection_enabled']) && $geo_data['geo_detection_enabled'] == 1 ? print 'checked="checked"' : ''?> /> <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','GEO Enabled');?></label> <br />

				<div role="tabpanel" class="<?php (!isset($geo_data['geo_detection_enabled']) || $geo_data['geo_detection_enabled'] == 0) ? print ' hide' : '' ?>" id="settings-geo">

					<?php
						$geoHandlersList = isset($geo_handlers) && is_array($geo_handlers) ? $geo_handlers : array();
						$activeService = (isset($geo_data['geo_detection_enabled'], $geo_data['geo_service_identifier'])) ? $geo_data['geo_service_identifier'] : '';
						$isMaxMindActive = ($activeService === 'max_mind' || $activeService === '' || !isset($geoHandlersList[$activeService]));
						$isMaxMindChecked = isset($geo_data['geo_detection_enabled'], $geo_data['geo_service_identifier']) && ($geo_data['geo_service_identifier'] == 'max_mind');
					?>

					<!-- Nav tabs -->
					<ul class="nav nav-tabs mb-2" role="tablist" data-remember="true">
						<li role="presentation" class="nav-item <?php $isMaxMindActive ? print 'active' : ''?>"><a class="nav-link <?php $isMaxMindActive ? print 'active' : ''?>" href="#maxmind" aria-controls="maxmind" role="tab" data-bs-toggle="tab">MaxMind</a></li>
						<?php foreach ($geoHandlersList as $geoHandlerId => $geoHandler) : $isHandlerActive = ($activeService === $geoHandlerId); ?>
							<li role="presentation" class="nav-item <?php $isHandlerActive ? print 'active' : ''?>"><a class="nav-link <?php $isHandlerActive ? print 'active' : ''?>" href="#<?php echo htmlspecialchars($geoHandler['tab_id'])?>" aria-controls="<?php echo htmlspecialchars($geoHandler['tab_id'])?>" role="tab" data-bs-toggle="tab"><?php echo htmlspecialchars($geoHandler['name'])?></a></li>
						<?php endforeach; ?>
					</ul>

					<!-- Tab panes -->
					<div class="tab-content">
						<div role="tabpanel" class="tab-pane <?php $isMaxMindActive ? print 'active' : ''?>" id="maxmind">
						    <label><input type="radio" name="UseGeoIP" value="max_mind" <?php $isMaxMindChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use MaxMind, does not depend on any third party remote service'); ?></label>

								<p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','You can download city/country database from.'); ?>&nbsp;<a target="_blank" href="http://dev.maxmind.com/geoip/geoip2/geolite2/">MaxMind</a>
								</p>

								<p>
      	<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','bcmath php extension detected'); ?> - <?php echo extension_loaded ('bcmath' ) ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>'; ?>
      	</p>

      	                        <div class="form-group">
								    <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Location of city database. Make sure you uploaded file in this location.'); ?></label>
								    <input class="form-control" type="text" readonly value="<?php isset($geo_data['max_mind_city_location']) && ($geo_data['max_mind_city_location'] != '') ?  print htmlspecialchars($geo_data['max_mind_city_location']) : print 'var/external/geoip/GeoLite2-City.mmdb' ?>" />
                                </div>
								
								<div class="row">
									<div class="col-6">
										<label><input type="radio" name="MaxMindDetectionType" value="country" <?php (isset($geo_data['max_mind_detection_type']) && $geo_data['max_mind_detection_type'] == 'country') ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','User country based detection, faster')?></label>
									</div>
									<div class="col-6">
				<?php if (file_exists("var/external/geoip/GeoLite2-Country.mmdb")) : ?> <span class="badge bg-success" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','File exists'); ?>">var/external/geoip/GeoLite2-Country.mmdb</span> <?php else : ?><span class="badge bg-danger" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','File does not exists'); ?>">var/external/geoip/GeoLite2-Country.mmdb</span><?php endif;?>
			</div>
								</div>
								<div class="row">
									<div class="col-6">
										<label><input type="radio" name="MaxMindDetectionType" value="city" <?php (isset($geo_data['max_mind_detection_type']) && $geo_data['max_mind_detection_type'] == 'city') ? print 'checked="checked"' : '' ?> <?php if (!file_exists(isset($geo_data['max_mind_city_location']) && ($geo_data['max_mind_city_location'] != '') ?  $geo_data['max_mind_city_location'] : 'var/external/geoip/GeoLite2-City.mmdb')) : ?> disabled <?php endif;?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','User city based detection, slower')?></label>
									</div>
									<div class="col-6">
				<?php if (file_exists(isset($geo_data['max_mind_city_location']) && ($geo_data['max_mind_city_location'] != '') ?  $geo_data['max_mind_city_location'] : 'var/external/geoip/GeoLite2-City.mmdb')) : ?> <span class="badge bg-success" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','File exists');?>"><?php isset($geo_data['max_mind_city_location']) && ($geo_data['max_mind_city_location'] != '') ?  print htmlspecialchars($geo_data['max_mind_city_location']) : print 'var/external/geoip/GeoLite2-City.mmdb' ?></span> <?php else : ?><span class="badge bg-danger" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','File does not exists')?>"><?php isset($geo_data['max_mind_city_location']) && ($geo_data['max_mind_city_location'] != '') ?  print htmlspecialchars($geo_data['max_mind_city_location']) : print 'var/external/geoip/GeoLite2-City.mmdb' ?></span><?php endif;?>
			</div>
								</div>
								
								<p>
									This product includes GeoLite2 data created by MaxMind, available from <a href="http://www.maxmind.com">http://www.maxmind.com</a>.
								</p>
												
						</div>

						<?php foreach ($geoHandlersList as $geoHandlerId => $geoHandler) :
							$isHandlerActive = ($activeService === $geoHandlerId);
							$isHandlerChecked = isset($geo_data['geo_detection_enabled'], $geo_data['geo_service_identifier']) && ($geo_data['geo_service_identifier'] == $geoHandlerId);
						?>
						<div role="tabpanel" class="tab-pane <?php $isHandlerActive ? print 'active' : ''?>" id="<?php echo htmlspecialchars($geoHandler['tab_id'])?>">
							<?php if (preg_match('/^[a-zA-Z0-9_]+$/', $geoHandlerId) && ($pathDynamic = erLhcoreClassDesign::designtpldynamic('lhchat/geoproviders/' . $geoHandlerId . '.tpl.php')) && $pathDynamic !== null) : ?>
								<?php include $pathDynamic;?>
							<?php endif; ?>
						</div>
						<?php endforeach; ?>

					</div>
				</div>
				
				<input type="submit" class="btn btn-secondary" name="StoreGeoIPConfiguration" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Save'); ?>" />

			</form>
		</div>
		
		<div role="tabpanel" class="tab-pane" id="mapoptions">
		    <p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Drag a marker where you want to have map centered by default. Zoom is also saved.')?></p>

		    <div class="form-group">
		      <label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Google Maps API key, saved automatically. After pasting the key, refresh the page.'); ?></label> 
		      <input class="form-control" type="text" id="id_GMapsAPIKey" value="<?php isset($geo_location_data['gmaps_api_key']) ? print $geo_location_data['gmaps_api_key'] : print '' ?>"> 
		    </div>

      		<div id="map_canvas" style="height:600px;width:100%;"></div>			
		</div>

        <div role="tabpanel" class="tab-pane" id="testgeo">

            <div class="form-group">
                <label>IP</label>
                <input id="test-ip" type="text" value="<?php echo erLhcoreClassIPDetect::getIP();?>" class="form-control form-control-sm" />
            </div>

            <button class="btn btn-secondary btn-sm" id="test-ip-button"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Test'); ?></button>

            <pre id="test-output">

            </pre>

        </div>

	</div>
</div>

<script>
var marker = null;
var map = null;

$('#test-ip-button').click(function() {
    $.postJSON('<?php echo erLhcoreClassDesign::baseurl('chat/geoconfiguration')?>/',{test_ip:$('#test-ip').val(),test_ip_button:1}, function(data){
        $('#test-output').text(data.result);
    });
});

function loadMapLocationChoosing(){

	$('#map-activator').click(function(){
		setTimeout(function(){
			google.maps.event.trigger(map, 'resize');
			map.setCenter(marker.getPosition());
		},500);
	});

	var mapOptions = {
		    zoom: <?php echo $geo_location_data['zoom'] ?>,
		    mapTypeId: google.maps.MapTypeId.ROADMAP,
		    disableDefaultUI: true,
	        options: {
	            zoomControl: true,
	            scrollwheel: true,
	            streetViewControl: true
	        },
		    center: new google.maps.LatLng(<?php echo $geo_location_data['lat'] ?>,<?php echo $geo_location_data['lng']?>)
		  };

	map = new google.maps.Map(document.getElementById('map_canvas'),mapOptions);

	var marker = new google.maps.Marker(
	{
	    map:map,
	    draggable:true,
	    animation: google.maps.Animation.DROP,
	    position: new google.maps.LatLng(<?php echo $geo_location_data['lat'] ?>,<?php echo $geo_location_data['lng']?>)
	});

	google.maps.event.addListener(map, 'zoom_changed', function() {
		 var pos = marker.getPosition();
		 $.postJSON('<?php echo erLhcoreClassDesign::baseurl('chat/geoconfiguration')?>/',{gmaps_api_key:$('#id_GMapsAPIKey').val(),zoom:map.getZoom(),store_map:1,csfr_token:confLH.csrf_token,lat:pos.lat().toFixed(4),lng:pos.lng().toFixed(4)}, function(data){

	     });
	});

	google.maps.event.addListener(marker, 'dragend', function(evt) {
	    $.postJSON('<?php echo erLhcoreClassDesign::baseurl('chat/geoconfiguration')?>/',{gmaps_api_key:$('#id_GMapsAPIKey').val(),zoom:map.getZoom(),store_map:1,csfr_token:confLH.csrf_token,lat:evt.latLng.lat().toFixed(4),lng:evt.latLng.lng().toFixed(4)}, function(data){

    	});
	});

	$('#id_GMapsAPIKey').keyup(function() {

		var pos = marker.getPosition();
		
		if (marker != null && map != null && typeof pos != 'undefined') {    		
    		$.postJSON('<?php echo erLhcoreClassDesign::baseurl('chat/geoconfiguration')?>/',{gmaps_api_key:$('#id_GMapsAPIKey').val(),zoom:map.getZoom(),store_map:1,csfr_token:confLH.csrf_token,lat:pos.lat().toFixed(4),lng:pos.lng().toFixed(4)}, function(data){
    		});
		} else {
			var pos = marker.getPosition();
    		$.postJSON('<?php echo erLhcoreClassDesign::baseurl('chat/geoconfiguration')?>/',{gmaps_api_key:$('#id_GMapsAPIKey').val(),store_map:1,csfr_token:confLH.csrf_token}, function(data){
    		});
		}
	});
};

$('#id_GeoDetectionEnabled').change(function(){
    if ($(this).is(':checked')){
        $('#settings-geo').removeClass('hide');
    } else {
        $('#settings-geo').addClass('hide');
    };   
});
</script>

<script async defer src="https://maps.googleapis.com/maps/api/js?<?php if (erConfigClassLhConfig::getInstance()->getSetting( 'site', 'maps_api_key', false)) {echo 'key=' , erConfigClassLhConfig::getInstance()->getSetting( 'site', 'maps_api_key', false) , '&';} elseif (isset($geo_location_data['gmaps_api_key'])) {echo 'key=' ,$geo_location_data['gmaps_api_key'], '&';}?>callback=loadMapLocationChoosing"></script>