<div>
	<label><input type="radio" name="UseGeoIP" value="ipapi" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use http://ip-api.com'); ?></label>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','API Key'); ?> (Optional)</label>
		<input class="form-control" type="text" name="ipapi_key" value="<?php isset($geo_data['ipapi_key']) ? print htmlspecialchars($geo_data['ipapi_key']) : print '' ?>">
	</div>
</div>
