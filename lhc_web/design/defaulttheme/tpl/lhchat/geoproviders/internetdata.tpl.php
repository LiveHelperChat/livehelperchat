<div>
	<label><input type="radio" name="UseGeoIP" value="internetdata" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use https://internetdata.io'); ?></label>

	<p>Works without an API key. City and coordinates come with a paid key.</p>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','API Key'); ?> (Optional)</label>
		<input class="form-control" type="text" name="internetdata_key" value="<?php isset($geo_data['internetdata_key']) ? print htmlspecialchars($geo_data['internetdata_key']) : print '' ?>">
	</div>
</div>
