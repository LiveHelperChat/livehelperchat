<div class="form-group">
	<label><input type="radio" name="UseGeoIP" value="freegeoip" <?php $isHandlerChecked ? print 'checked="checked"' : '' ?> /><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','Use this service'); ?></label>
</div>

<p>Get API Key from - <a href="https://ipstack.com">https://ipstack.com</a></p>

<div class="form-group">
	<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('chat/onlineusers','API Key'); ?></label>
	<input class="form-control" type="text" name="freegeoip_key" value="<?php isset($geo_data['freegeoip_key']) ? print htmlspecialchars($geo_data['freegeoip_key']) : print '' ?>">
</div>
