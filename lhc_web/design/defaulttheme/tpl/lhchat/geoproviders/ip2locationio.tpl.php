<div>
	<label><input type="radio" name="UseGeoIP" value="ip2locationio" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use https://www.ip2location.io'); ?></label>

	<p>Requires an API key. A free plan includes 50,000 lookups per month, and you can get a key at https://www.ip2location.io/sign-up</p>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','API Key'); ?></label>
		<input class="form-control" type="text" name="ip2locationio_key" value="<?php isset($geo_data['ip2locationio_key']) ? print htmlspecialchars($geo_data['ip2locationio_key']) : print '' ?>">
	</div>
</div>
