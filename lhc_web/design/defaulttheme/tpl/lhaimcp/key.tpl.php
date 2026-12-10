<h1 class="attr-header"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','AI MCP Server');?></h1>

<?php if (isset($updated)) : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Settings updated'); ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
<?php endif; ?>

<form action="" method="post" autocomplete="off" ng-non-bindable>

	<h4 class="attr-header pt-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','External MCP Endpoint');?></h4>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','MCP server name');?></label>
		<input type="text" class="form-control" name="server_name" value="<?php echo htmlspecialchars($mcp_server_name)?>" />
		<small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Name reported to the client during the initialize handshake. Default is Live Helper Chat.');?></small>
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','MCP endpoint URL');?></label>
		<input type="text" class="form-control" readonly value="<?php echo htmlspecialchars($mcp_endpoint)?>" />
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Access token');?></label>
		<input type="text" class="form-control" name="token" value="<?php echo htmlspecialchars($mcp_token)?>" autocomplete="off" />
		<small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','The external MCP endpoint is disabled until a token is set.');?></small>
	</div>

	<hr />

	<h4 class="attr-header pt-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Built-in AI Help Assistant');?></h4>
	<p class="text-muted small"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Runs the MCP tools in-process inside Live Helper Chat and uses your OpenAI, OpenRouter, or Claude AI API key to answer operator troubleshooting questions.');?></p>

	<div class="form-group">
		<label>
			<input type="checkbox" name="ai_enabled" value="1" <?php if ($ai_enabled) : ?>checked="checked"<?php endif; ?> />
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Enable built-in AI Help assistant');?>
		</label>
	</div>

	<div class="row">
		<div class="col-md-3">
			<div class="form-group">
				<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','AI Provider');?></label>
				<select class="form-control form-control-sm" name="ai_provider" id="aimcp-ai-provider">
					<?php foreach ($ai_providers as $providerKey => $providerMeta) : ?>
						<option value="<?php echo htmlspecialchars($providerKey)?>" data-default-model="<?php echo htmlspecialchars($providerMeta['default_model'])?>" data-placeholder="<?php echo htmlspecialchars($providerMeta['placeholder_model'])?>" data-default-api-mode="<?php echo htmlspecialchars($providerMeta['default_api_mode'])?>" data-supports-responses="<?php echo $providerMeta['responses_endpoint'] !== null ? '1' : '0'?>" <?php if ($ai_provider === $providerKey) : ?>selected="selected"<?php endif; ?>>
							<?php echo htmlspecialchars($providerMeta['label'])?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<div class="col-md-3" id="aimcp-ai-api-mode-wrap" <?php if ($ai_providers[$ai_provider]['responses_endpoint'] === null) : ?>style="display:none;"<?php endif; ?>>
			<div class="form-group">
				<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','API Endpoint');?></label>
				<select class="form-control form-control-sm" name="ai_api_mode" id="aimcp-ai-api-mode">
					<?php foreach ($ai_api_modes as $modeKey => $modeLabel) : ?>
						<option value="<?php echo htmlspecialchars($modeKey)?>" <?php if ($ai_api_mode === $modeKey) : ?>selected="selected"<?php endif; ?>>
							<?php echo htmlspecialchars($modeLabel)?>
						</option>
					<?php endforeach; ?>
				</select>
				<small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Use Responses API for GPT-5 / reasoning models with tools.');?></small>
			</div>
		</div>
		<div class="col-md-3">
			<div class="form-group">
				<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Model');?></label>
				<input type="text" class="form-control form-control-sm" name="ai_model" id="aimcp-ai-model" value="<?php echo htmlspecialchars($ai_model)?>" placeholder="<?php echo htmlspecialchars($ai_providers[$ai_provider]['placeholder_model'])?>" />
				<small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Leave empty to use the provider default model.');?></small>
			</div>
		</div>
		<div class="col-md-1">
			<div class="form-group">
				<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Timeout');?></label>
				<input type="number" min="10" max="180" class="form-control form-control-sm" name="ai_timeout" id="aimcp-ai-timeout" value="<?php echo (int)$ai_timeout?>" />
			</div>
		</div>
		<div class="col-md-2">
			<div class="form-group">
				<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Max tool steps');?></label>
				<input type="number" min="1" max="10" class="form-control form-control-sm" name="ai_max_steps" value="<?php echo (int)$ai_max_steps?>" />
			</div>
		</div>
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Provider API key');?></label>
		<input type="password" class="form-control form-control-sm" name="ai_api_key" id="aimcp-ai-api-key" value="" autocomplete="new-password" placeholder="<?php echo $ai_has_api_key ? erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','API key is configured (leave blank to keep current key)') : erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Enter API key');?>" />
		<?php if ($ai_has_api_key) : ?>
		<label class="mt-1 small text-muted">
			<input type="checkbox" name="ai_clear_api_key" value="1" />
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Clear stored API key');?>
		</label>
		<?php endif; ?>
	</div>

	<?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

	<div class="btn-group">
		<input type="submit" class="btn btn-secondary" name="StoreOptions" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />
		<input type="submit" class="btn btn-secondary" name="GenerateToken" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Generate new token'); ?>" />
		<button type="button" class="btn btn-outline-secondary" id="aimcp-test-ai-btn"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Test AI connection'); ?></button>
		<?php if ($can_use_ai_help) : ?>
			<a class="btn btn-outline-primary" href="<?php echo erLhcoreClassDesign::baseurl('aimcp/help')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Open AI Help'); ?></a>
		<?php endif; ?>
	</div>

	<div id="aimcp-test-ai-result" class="mt-2" style="display:none;"></div>

</form>

<script>
(function () {
	var providerEl = document.getElementById('aimcp-ai-provider');
	var apiModeWrapEl = document.getElementById('aimcp-ai-api-mode-wrap');
	var apiModeEl = document.getElementById('aimcp-ai-api-mode');
	var modelEl = document.getElementById('aimcp-ai-model');
	var apiKeyEl = document.getElementById('aimcp-ai-api-key');
	var timeoutEl = document.getElementById('aimcp-ai-timeout');
	var testBtn = document.getElementById('aimcp-test-ai-btn');
	var resultEl = document.getElementById('aimcp-test-ai-result');

	if (providerEl && modelEl) {
		providerEl.addEventListener('change', function () {
			var selected = providerEl.options[providerEl.selectedIndex];
			if (selected) {
				modelEl.placeholder = selected.getAttribute('data-placeholder') || '';
				var supportsResponses = selected.getAttribute('data-supports-responses') === '1';
				if (apiModeWrapEl) {
					apiModeWrapEl.style.display = supportsResponses ? '' : 'none';
				}
				if (apiModeEl && supportsResponses) {
					var defaultMode = selected.getAttribute('data-default-api-mode');
					if (defaultMode) {
						apiModeEl.value = defaultMode;
					}
				}
			}
		});
	}

	if (testBtn && resultEl) {
		testBtn.addEventListener('click', function () {
			var csrfInput = document.querySelector('input[name="csfr_token"]');
			var csrfToken = csrfInput ? csrfInput.value : '';

			testBtn.disabled = true;
			resultEl.style.display = 'block';
			resultEl.className = 'mt-2 alert alert-info py-2 px-3 small';
			resultEl.textContent = 'Testing connection...';

			fetch('<?php echo erLhcoreClassDesign::baseurl('aimcp/testai')?>', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-CSRFToken': csrfToken
				},
				body: JSON.stringify({
					ai_provider: providerEl ? providerEl.value : '',
					ai_api_mode: apiModeEl ? apiModeEl.value : '',
					ai_model: modelEl ? modelEl.value : '',
					ai_api_key: apiKeyEl ? apiKeyEl.value : '',
					ai_timeout: timeoutEl ? parseInt(timeoutEl.value, 10) || 60 : 60
				})
			})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (data && data.ok) {
					resultEl.className = 'mt-2 alert alert-success py-2 px-3 small';
					resultEl.textContent = data.message || 'Connection successful.';
				} else {
					resultEl.className = 'mt-2 alert alert-danger py-2 px-3 small';
					resultEl.textContent = (data && data.message) ? data.message : 'Connection failed.';
				}
			})
			.catch(function (err) {
				resultEl.className = 'mt-2 alert alert-danger py-2 px-3 small';
				resultEl.textContent = 'Request failed: ' + err.message;
			})
			.finally(function () {
				testBtn.disabled = false;
			});
		});
	}
})();
</script>

<?php if (!empty($mcp_tools)) : ?>
<h4 class="attr-header pt-3"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Tools exposed to the client');?></h4>

<table class="table table-sm table-hover" cellpadding="0" cellspacing="0" ng-non-bindable>
	<thead>
		<tr>
			<th width="30%"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Tool');?></th>
			<th><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Description');?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($mcp_tools as $tool) : ?>
		<tr>
			<td>
				<code><?php echo htmlspecialchars($tool['name'])?></code>
				<div class="text-muted small"><?php echo htmlspecialchars($tool['handler'])?></div>
			</td>
			<td class="small"><?php echo htmlspecialchars($tool['description'])?></td>
		</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<?php endif; ?>
