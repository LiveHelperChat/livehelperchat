<div>
	<label><input type="radio" name="UseGeoIP" value="mod_geoip2" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use mod_geoip2'); ?></label>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Country code server variable'); ?></label>
		<input class="form-control" type="text" name="ServerVariableGEOIP_COUNTRY_CODE" value="<?php isset($geo_data['mod_geo_ip_country_code']) ? print htmlspecialchars($geo_data['mod_geo_ip_country_code']) : print 'GEOIP_COUNTRY_CODE' ?>">
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Country name server variable'); ?></label>
		<input class="form-control" type="text" name="ServerVariableGEOIP_COUNTRY_NAME" value="<?php isset($geo_data['mod_geo_ip_country_name']) ? print htmlspecialchars($geo_data['mod_geo_ip_country_name']) : print 'GEOIP_COUNTRY_NAME' ?>">
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','City name server variable'); ?></label>
		<input class="form-control" type="text" name="ServerVariableGEOIP_CITY" value="<?php isset($geo_data['mod_geo_ip_city_name']) ? print htmlspecialchars($geo_data['mod_geo_ip_city_name']) : print 'GEOIP_CITY' ?>">
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Region name server variable'); ?></label>
		<input class="form-control" type="text" name="ServerVariableGEOIP_REGION" value="<?php isset($geo_data['mod_geo_ip_region_name']) ? print htmlspecialchars($geo_data['mod_geo_ip_region_name']) : print 'GEOIP_REGION' ?>">
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Latitude variable'); ?></label>
		<input class="form-control" type="text" name="ServerVariableGEOIP_LATITUDE" value="<?php isset($geo_data['mod_geo_ip_latitude']) ? print htmlspecialchars($geo_data['mod_geo_ip_latitude']) : print 'GEOIP_LATITUDE' ?>">
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Longitude variable'); ?></label>
		<input class="form-control" type="text" name="ServerVariableGEOIP_LONGITUDE" value="<?php isset($geo_data['mod_geo_ip_longitude']) ? print htmlspecialchars($geo_data['mod_geo_ip_longitude']) : print 'GEOIP_LONGITUDE' ?>">
	</div>
</div>
