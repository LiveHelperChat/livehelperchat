<div class="form-group">
	<p><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Requests will be comming from');?> - <?php echo htmlspecialchars((string)erLhcoreClassIPDetect::getServerAddress()); ?></p>

	<label class="inline"><input type="radio" name="UseGeoIP" value="ipinfodbcom" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use this service'); ?></label>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','API Key'); ?></label>
		<input class="form-control" type="text" name="ipinfodbAPIKey" value="<?php isset($geo_data['ipinfodbcom_api_key']) ? print htmlspecialchars($geo_data['ipinfodbcom_api_key']) : print '' ?>">
	</div>
</div>
