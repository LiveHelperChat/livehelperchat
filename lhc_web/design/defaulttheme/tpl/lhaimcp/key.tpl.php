<h1 class="attr-header"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','AI MCP Server');?></h1>

<?php if (!$mcp_enabled_in_settings && !$ai_help_enabled_in_settings && $mcp_settings_status['mode'] === 'disabled' && $ai_help_settings_status['mode'] === 'disabled') : ?>
<div class="alert alert-warning" ng-non-bindable>
	<strong><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','External MCP endpoint and AI Help are disabled in settings/settings.ini.php.');?></strong>
	<div class="small mt-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Everything under aimcp is disabled by default. Enable the parts you need by adding the following section under settings in settings/settings.ini.php:');?></div>
	<pre class="bg-light border rounded p-2 mt-2 mb-0 small">'ai' =&gt; [
    'mcp' =&gt; false, // External MCP endpoint. true, or IP/CIDR list and/or user IDs e.g. [1, '127.0.0.1']
    'ai_help' =&gt; true, // Built-in AI Help. true, or IP/CIDR list and/or user IDs e.g. [1, '127.0.0.1']
    'run_select' =&gt; false, // DB tools in AI Help. true for all, or IP/CIDR and/or user IDs e.g. '127.0.0.1,192.168.1.0/24', [1, 2], or [1, '127.0.0.1']
    'run_select_mcp' =&gt; false, // true exposes the DB tools on the external MCP endpoint as well
]</pre>
</div>
<?php endif; ?>

<?php if (isset($errors)) : ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/validation_error.tpl.php'));?>
<?php endif; ?>

<?php if (!empty($updated)) : $msg = erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Settings updated'); ?>
	<?php include(erLhcoreClassDesign::designtpl('lhkernel/alert_success.tpl.php'));?>
<?php endif; ?>

<form action="" method="post" autocomplete="off" ng-non-bindable>
<fieldset <?php if (!$mcp_enabled_in_settings && !$ai_help_enabled_in_settings) : ?>disabled="disabled"<?php endif; ?>>

	<h4 class="attr-header pt-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','External MCP Endpoint');?></h4>
	<?php if (!$mcp_enabled_in_settings) : ?>
	<div class="alert alert-warning small py-2">
		<?php if ($mcp_settings_status['mode'] !== 'disabled') : ?>
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key',"External MCP endpoint access is restricted in settings/settings.ini.php ('mcp'). Your current IP / user ID is not allowed.");?>
			<?php if (!empty($mcp_settings_status['current_ip'])) : ?>
				<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Your IP:');?> <code><?php echo htmlspecialchars($mcp_settings_status['current_ip'])?></code>
			<?php endif; ?>
			<?php if (!empty($mcp_settings_status['current_user_id'])) : ?>
				· <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Your user ID:');?> <code><?php echo (int)$mcp_settings_status['current_user_id']?></code>
			<?php endif; ?>
		<?php else : ?>
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key',"External MCP endpoint is disabled. Set 'ai' => ['mcp' => true] (or allowed IPs / user IDs) in settings/settings.ini.php to enable it.");?>
		<?php endif; ?>
	</div>
	<?php endif; ?>
	<fieldset <?php if (!$mcp_enabled_in_settings) : ?>disabled="disabled"<?php endif; ?>>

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
	</fieldset>

	<hr />

	<h4 class="attr-header pt-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Built-in AI Help Assistant');?></h4>
	<?php if (!$ai_help_enabled_in_settings) : ?>
	<div class="alert alert-warning small py-2">
		<?php if ($ai_help_settings_status['mode'] !== 'disabled') : ?>
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key',"AI Help access is restricted in settings/settings.ini.php ('ai_help'). Your current IP / user ID is not allowed.");?>
			<?php if (!empty($ai_help_settings_status['current_ip'])) : ?>
				<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Your IP:');?> <code><?php echo htmlspecialchars($ai_help_settings_status['current_ip'])?></code>
			<?php endif; ?>
			<?php if (!empty($ai_help_settings_status['current_user_id'])) : ?>
				· <?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Your user ID:');?> <code><?php echo (int)$ai_help_settings_status['current_user_id']?></code>
			<?php endif; ?>
		<?php else : ?>
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key',"AI Help is disabled. Set 'ai' => ['ai_help' => true] (or allowed IPs / user IDs) in settings/settings.ini.php to enable it.");?>
		<?php endif; ?>
	</div>
	<?php endif; ?>
	<fieldset <?php if (!$ai_help_enabled_in_settings) : ?>disabled="disabled"<?php endif; ?>>
	<p class="text-muted small"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Runs the MCP tools in-process inside Live Helper Chat and uses OpenAI, OpenRouter, Claude AI, or a local OpenAI-compatible server to answer operator troubleshooting questions.');?></p>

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
						<option value="<?php echo htmlspecialchars($providerKey)?>" data-default-model="<?php echo htmlspecialchars($providerMeta['default_model'])?>" data-placeholder="<?php echo htmlspecialchars($providerMeta['placeholder_model'])?>" data-default-api-mode="<?php echo htmlspecialchars($providerMeta['default_api_mode'])?>" data-supports-responses="<?php echo $providerMeta['responses_endpoint'] !== null ? '1' : '0'?>" data-supports-endpoint="<?php echo $providerKey === \LiveHelperChat\Mcp\AiClient::PROVIDER_LOCAL ? '1' : '0'?>" data-requires-api-key="<?php echo !empty($providerMeta['requires_api_key']) ? '1' : '0'?>" <?php if ($ai_provider === $providerKey) : ?>selected="selected"<?php endif; ?>>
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

	<div class="form-group" id="aimcp-ai-endpoint-wrap" <?php if ($ai_provider !== \LiveHelperChat\Mcp\AiClient::PROVIDER_LOCAL) : ?>style="display:none;"<?php endif; ?>>
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Local server URL');?></label>
		<input type="text" class="form-control form-control-sm" name="ai_endpoint" id="aimcp-ai-endpoint" value="<?php echo htmlspecialchars($ai_endpoint)?>" placeholder="http://127.0.0.1:8081" />
		<small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Loopback URL (127.0.0.1, localhost, ::1) or host allowlisted in settings.ini.php (site.aimcp_allowed_local_hosts). /v1/chat/completions is appended automatically if omitted.');?></small>
	</div>

	<div class="form-group">
		<label><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Provider API key');?> <span class="text-muted small font-weight-normal" id="aimcp-ai-apikey-optional" <?php if (!empty($ai_providers[$ai_provider]['requires_api_key'])) : ?>style="display:none;"<?php endif; ?>>(<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','optional for local');?>)</span></label>
		<input type="password" class="form-control form-control-sm" name="ai_api_key" id="aimcp-ai-api-key" value="" autocomplete="new-password" placeholder="<?php echo $ai_has_api_key ? erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','API key is configured (leave blank to keep current key)') : erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Enter API key');?>" />
		<?php if ($ai_has_api_key) : ?>
		<label class="mt-1 small text-muted">
			<input type="checkbox" name="ai_clear_api_key" value="1" />
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Clear stored API key');?>
		</label>
		<div><small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Changing the provider or the local server URL clears the stored API key unless a new key is entered.');?></small></div>
		<?php endif; ?>
	</div>

	</fieldset>

	<hr />

	<h4 class="attr-header pt-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Read-only Database Tools');?></h4>
	<div class="form-group">
		<label>
			<?php $dbSelectEditable = $run_select_settings_status['mode'] !== 'disabled' || !empty($run_select_mcp_enabled); ?>
			<input type="checkbox" name="ai_allow_db_select" value="1" <?php if ($ai_allow_db_select && $dbSelectEditable) : ?>checked="checked"<?php endif; ?> <?php if (!$dbSelectEditable) : ?>disabled="disabled"<?php endif; ?> />
			<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Allow read-only database SELECT queries (run_select)');?>
			<?php if ($run_select_settings_status['mode'] === 'disabled') : ?>
				<span class="badge bg-secondary ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Disabled in settings.ini.php');?></span>
			<?php elseif ($run_select_settings_status['mode'] === 'ip') : ?>
				<span class="badge <?php echo $run_select_settings_status['allowed'] ? 'bg-info text-dark' : 'bg-warning text-dark'; ?> ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','IP restricted in settings.ini.php');?></span>
			<?php elseif ($run_select_settings_status['mode'] === 'user') : ?>
				<span class="badge <?php echo $run_select_settings_status['allowed'] ? 'bg-info text-dark' : 'bg-warning text-dark'; ?> ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','User ID restricted in settings.ini.php');?></span>
			<?php elseif ($run_select_settings_status['mode'] === 'ip_or_user') : ?>
				<span class="badge <?php echo $run_select_settings_status['allowed'] ? 'bg-info text-dark' : 'bg-warning text-dark'; ?> ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','IP / User ID restricted in settings.ini.php');?></span>
			<?php else : ?>
				<span class="badge bg-success ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Allowed in settings.ini.php');?></span>
			<?php endif; ?>
			<?php if (!empty($run_select_mcp_enabled)) : ?>
				<span class="badge bg-warning text-dark ms-1" title="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','ai.run_select_mcp is true in settings.ini.php');?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Also exposed on MCP endpoint');?></span>
			<?php endif; ?>
		</label>
		<div><small class="text-muted"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Disabled by default. Allows ad-hoc read-only queries against non-secret LHC tables (secret/session/config tables are always blocked). Available in the built-in AI Help (operators also need the lhaimcp/run_select permission). Exposed on the external MCP endpoint only when \'run_select_mcp\' => true in settings.ini.php - then anyone holding the MCP token can use them.');?></small></div>
		<?php if ($ai_help_enabled_in_settings && $run_select_settings_status['mode'] === 'disabled' && empty($run_select_mcp_enabled)) : ?>
			<div><small class="text-warning"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key',"Requires 'ai' => ['run_select' => true] or allowed IPs/CIDRs and/or user IDs (e.g. '127.0.0.1,192.168.1.0/24', [1, 2], or [1, '127.0.0.1']) in settings/settings.ini.php.");?></small></div>
		<?php elseif (in_array($run_select_settings_status['mode'], array('ip', 'user', 'ip_or_user'), true)) : ?>
			<div>
				<small class="text-muted">
					<?php if (!empty($run_select_settings_status['ips'])) : ?>
						<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Allowed IPs:');?>
						<code><?php echo htmlspecialchars(implode(', ', $run_select_settings_status['ips']))?></code>
					<?php endif; ?>
					<?php if (!empty($run_select_settings_status['ips']) && !empty($run_select_settings_status['user_ids'])) : ?>
						·
					<?php endif; ?>
					<?php if (!empty($run_select_settings_status['user_ids'])) : ?>
						<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Allowed user IDs:');?>
						<code><?php echo htmlspecialchars(implode(', ', $run_select_settings_status['user_ids']))?></code>
					<?php endif; ?>
					—
					<?php if (!empty($run_select_settings_status['ips'])) : ?>
						<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Your IP:');?>
						<code><?php echo htmlspecialchars($run_select_settings_status['current_ip'])?></code>
					<?php endif; ?>
					<?php if (!empty($run_select_settings_status['ips']) && !empty($run_select_settings_status['user_ids'])) : ?>
						·
					<?php endif; ?>
					<?php if (!empty($run_select_settings_status['user_ids'])) : ?>
						<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Your user ID:');?>
						<code><?php echo $run_select_settings_status['current_user_id'] !== null ? (int)$run_select_settings_status['current_user_id'] : '-'?></code>
					<?php endif; ?>
					(<?php echo $run_select_settings_status['allowed']
						? erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','allowed')
						: erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','not allowed');?>)
				</small>
			</div>
		<?php endif; ?>
	</div>

	<?php include(erLhcoreClassDesign::designtpl('lhkernel/csfr_token.tpl.php'));?>

	<div class="btn-group">
		<input type="submit" class="btn btn-secondary" name="StoreOptions" value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('system/buttons','Save'); ?>" />
		<input type="submit" class="btn btn-secondary" name="GenerateToken" <?php if (!$mcp_enabled_in_settings) : ?>disabled="disabled"<?php endif; ?> value="<?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Generate new token'); ?>" />
		<button type="button" class="btn btn-outline-secondary" id="aimcp-test-ai-btn" <?php if (!$ai_help_enabled_in_settings) : ?>disabled="disabled"<?php endif; ?>><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Test AI connection'); ?></button>
		<?php if ($can_use_ai_help) : ?>
			<a class="btn btn-outline-primary" href="<?php echo erLhcoreClassDesign::baseurl('aimcp/help')?>"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','Open AI Help'); ?></a>
		<?php endif; ?>
	</div>

	<div id="aimcp-test-ai-result" class="mt-2" style="display:none;"></div>

</fieldset>
</form>

<script>
(function () {
	var providerEl = document.getElementById('aimcp-ai-provider');
	var apiModeWrapEl = document.getElementById('aimcp-ai-api-mode-wrap');
	var apiModeEl = document.getElementById('aimcp-ai-api-mode');
	var endpointWrapEl = document.getElementById('aimcp-ai-endpoint-wrap');
	var endpointEl = document.getElementById('aimcp-ai-endpoint');
	var apiKeyOptionalEl = document.getElementById('aimcp-ai-apikey-optional');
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
				var supportsEndpoint = selected.getAttribute('data-supports-endpoint') === '1';
				if (endpointWrapEl) {
					endpointWrapEl.style.display = supportsEndpoint ? '' : 'none';
				}
				var requiresApiKey = selected.getAttribute('data-requires-api-key') === '1';
				if (apiKeyOptionalEl) {
					apiKeyOptionalEl.style.display = requiresApiKey ? 'none' : '';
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
					ai_endpoint: endpointEl ? endpointEl.value : '',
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
				<?php if (!empty($tool['local_only'])) : ?>
					<span class="badge bg-warning text-dark ms-1"><?php echo erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key','run_select_mcp');?></span>
				<?php endif; ?>
				<div class="text-muted small"><?php echo htmlspecialchars($tool['handler'])?></div>
			</td>
			<td class="small"><?php echo htmlspecialchars($tool['description'])?></td>
		</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<?php endif; ?>
