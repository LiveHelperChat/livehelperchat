<div>
	<label><input type="radio" name="UseGeoIP" value="abstractapi" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use https://www.abstractapi.com/ip-geolocation-api'); ?></label>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','API Key'); ?></label>
		<input class="form-control" type="text" name="abstractapi_key" value="<?php isset($geo_data['abstractapi_key']) ? print htmlspecialchars($geo_data['abstractapi_key']) : print '' ?>">
	</div>
</div>
