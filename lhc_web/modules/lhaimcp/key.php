<?php

$tpl = erLhcoreClassTemplate::getInstance('lhaimcp/key.tpl.php');

$mcpOptions = erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
$data = (array)$mcpOptions->data;

$currentUserId = $currentUser->isLogged() ? (int)$currentUser->getUserID() : null;
$mcpSettingsStatus = \LiveHelperChat\Mcp\ServerFactory::getMcpSettingsStatus(null, $currentUserId);
$mcpEnabledInSettings = $mcpSettingsStatus['allowed'];
$aiHelpSettingsStatus = \LiveHelperChat\Mcp\ServerFactory::getAiHelpSettingsStatus(null, $currentUserId);
$aiHelpEnabledInSettings = $aiHelpSettingsStatus['allowed'];
$runSelectSettingsStatus = \LiveHelperChat\Mcp\ServerFactory::getRunSelectSettingsStatus(null, $currentUserId);
$runSelectMcpEnabled = \LiveHelperChat\Mcp\ServerFactory::isRunSelectMcpEnabled(null, $currentUserId);

if (isset($_POST['StoreOptions']) || isset($_POST['GenerateToken'])) {

    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('aimcp/key');
        exit;
    }

    // Each section is saved only when its settings.ini.php switch allows it: `ai.mcp` for the external
    // endpoint, `ai.ai_help` for AI Help. Fields of a disabled section are not posted and keep their values.
    if (!$mcpEnabledInSettings && !$aiHelpEnabledInSettings) {
        $tpl->set('errors', array(
            erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key', 'External MCP endpoint and AI Help are disabled in settings/settings.ini.php.')
        ));
    } elseif (isset($_POST['GenerateToken']) && !$mcpEnabledInSettings) {
        $tpl->set('errors', array(
            erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key', 'External MCP endpoint is disabled in settings/settings.ini.php.')
        ));
    } else {

    $definition = array(
        'server_name' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'token' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'ai_enabled' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        ),
        'ai_allow_db_select' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        ),
        'ai_provider' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
        ),
        'ai_api_mode' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
        ),
        'ai_endpoint' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'ai_api_key' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'ai_clear_api_key' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'boolean'
        ),
        'ai_model' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'unsafe_raw'
        ),
        'ai_timeout' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 10, 'max_range' => 180)
        ),
        'ai_max_steps' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'int', array('min_range' => 1, 'max_range' => 10)
        ),
    );

    $form = new ezcInputForm( INPUT_POST, $definition );

    $tpl->set('updated', isset($_POST['GenerateToken']) ? 'generated' : 'done');

    if ($mcpEnabledInSettings) {
        $data['server_name'] = $form->hasValidData('server_name') ? trim($form->server_name) : '';

        if (isset($_POST['GenerateToken'])) {
            $data['token'] = bin2hex(random_bytes(32));
        } else {
            $data['token'] = $form->hasValidData('token') ? trim($form->token) : '';
        }
    }

    // Editable when DB tools are allowed for AI Help (`ai.run_select`) and/or the MCP endpoint (`ai.run_select_mcp`).
    if ($runSelectSettingsStatus['mode'] !== 'disabled' || $runSelectMcpEnabled) {
        $data['ai_allow_db_select'] = ($form->hasValidData('ai_allow_db_select') && $form->ai_allow_db_select == true) ? 1 : 0;
    } else {
        $data['ai_allow_db_select'] = !empty($data['ai_allow_db_select']) ? 1 : 0;
    }

    $Errors = array();

    if ($aiHelpEnabledInSettings) {
        $providers = \LiveHelperChat\Mcp\AiClient::providers();
        $provider = $form->hasValidData('ai_provider') ? strtolower(trim($form->ai_provider)) : \LiveHelperChat\Mcp\AiClient::PROVIDER_OPENAI;
        if (!isset($providers[$provider])) {
            $provider = \LiveHelperChat\Mcp\AiClient::PROVIDER_OPENAI;
        }

        $apiModes = \LiveHelperChat\Mcp\AiClient::apiModes();
        $apiMode = $form->hasValidData('ai_api_mode') ? strtolower(trim($form->ai_api_mode)) : $providers[$provider]['default_api_mode'];
        if (!isset($apiModes[$apiMode])) {
            $apiMode = $providers[$provider]['default_api_mode'];
        }

        $data['ai_enabled'] = ($form->hasValidData('ai_enabled') && $form->ai_enabled == true) ? 1 : 0;
        // Remember the stored provider/endpoint so a stored API key is never forwarded to a different
        // provider or a changed local endpoint (see the API key handling below).
        $previousProvider = isset($data['ai_provider']) && trim((string)$data['ai_provider']) !== ''
            ? strtolower(trim((string)$data['ai_provider']))
            : \LiveHelperChat\Mcp\AiClient::PROVIDER_OPENAI;
        $previousEndpoint = isset($data['ai_endpoint']) ? trim((string)$data['ai_endpoint']) : '';

        $data['ai_provider'] = $provider;
        $data['ai_api_mode'] = $apiMode;
        $data['ai_endpoint'] = $form->hasValidData('ai_endpoint') ? trim($form->ai_endpoint) : '';
        $data['ai_model'] = $form->hasValidData('ai_model') ? trim($form->ai_model) : '';
        $data['ai_timeout'] = $form->hasValidData('ai_timeout') ? (int)$form->ai_timeout : 60;
        $data['ai_max_steps'] = $form->hasValidData('ai_max_steps') ? (int)$form->ai_max_steps : 6;

        if ($provider === \LiveHelperChat\Mcp\AiClient::PROVIDER_LOCAL && \LiveHelperChat\Mcp\AiClient::resolveLocalEndpoint($data['ai_endpoint']) === '') {
            $Errors[] = erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key', 'Local server URL must be a valid loopback http:// or https:// URL (127.0.0.1, localhost, ::1) or an allowlisted host in settings.ini.php.');
        }
    }

    if (empty($Errors)) {
        if ($aiHelpEnabledInSettings) {
            $providerChanged = $provider !== $previousProvider;
            // Compare resolved URLs, so an empty stored endpoint equals the default the form shows.
            $localEndpointChanged = $provider === \LiveHelperChat\Mcp\AiClient::PROVIDER_LOCAL
                && \LiveHelperChat\Mcp\AiClient::resolveLocalEndpoint($data['ai_endpoint']) !== \LiveHelperChat\Mcp\AiClient::resolveLocalEndpoint($previousEndpoint);

            if ($form->hasValidData('ai_clear_api_key') && $form->ai_clear_api_key == true) {
                $data['ai_api_key'] = '';
            } elseif ($form->hasValidData('ai_api_key') && trim($form->ai_api_key) !== '') {
                $data['ai_api_key'] = \LiveHelperChat\Mcp\AiClient::encryptApiKey($form->ai_api_key);
            } elseif ($providerChanged || $localEndpointChanged) {
                // Never forward a stored API key to a different provider or a changed local endpoint.
                $data['ai_api_key'] = '';
            } elseif (!empty($data['ai_api_key']) && !\LiveHelperChat\Mcp\AiClient::isEncryptedApiKey($data['ai_api_key'])) {
                // Migrate any legacy plaintext API key to encrypted storage on save.
                $data['ai_api_key'] = \LiveHelperChat\Mcp\AiClient::encryptApiKey($data['ai_api_key']);
            }
        }

        // Prevent erLhcoreClassModelChatConfig::saveThis() from logging raw serialized secrets to lh_audits.
        $mcpOptions->explain = 'ignore';
        $mcpOptions->type = 0;
        $mcpOptions->hidden = 1;
        $mcpOptions->identifier = 'ai_mcp_options';
        $mcpOptions->value = serialize($data);
        $mcpOptions->saveThis();
    } else {
        $tpl->set('errors', $Errors);
        $tpl->set('updated', null);
    }
    }
}

$tpl->set('mcp_server_name', isset($data['server_name']) ? (string)$data['server_name'] : '');
$mcpToken = isset($data['token']) ? trim((string)$data['token']) : '';
$tpl->set('mcp_token', $mcpToken);

$mcpEndpoint = erLhcoreClassSystem::getHost() . erLhcoreClassDesign::baseurldirect('aimcp/mcp');
if ($mcpToken !== '') {
    $mcpEndpoint .= '?token=' . rawurlencode($mcpToken);
}

$tpl->set('mcp_endpoint', $mcpEndpoint);

$normalizedAi = \LiveHelperChat\Mcp\AiClient::normalizeConfig($data);
$tpl->set('ai_providers', \LiveHelperChat\Mcp\AiClient::providers());
$tpl->set('ai_api_modes', \LiveHelperChat\Mcp\AiClient::apiModes());
$tpl->set('ai_enabled', !empty($data['ai_enabled']));
$tpl->set('ai_allow_db_select', !empty($data['ai_allow_db_select']));
$tpl->set('ai_provider', $normalizedAi['provider']);
$tpl->set('ai_api_mode', $normalizedAi['api_mode']);
$tpl->set('ai_endpoint', isset($data['ai_endpoint']) && trim((string)$data['ai_endpoint']) !== '' ? (string)$data['ai_endpoint'] : \LiveHelperChat\Mcp\AiClient::DEFAULT_LOCAL_ENDPOINT);
$tpl->set('ai_has_api_key', $normalizedAi['api_key'] !== '');
$tpl->set('ai_model', isset($data['ai_model']) ? (string)$data['ai_model'] : '');
$tpl->set('ai_timeout', $normalizedAi['timeout']);
$tpl->set('ai_max_steps', $normalizedAi['max_steps']);
$tpl->set('can_use_ai_help', $aiHelpEnabledInSettings && $currentUser->hasAccessTo('lhaimcp', 'use_ai_help'));
$tpl->set('mcp_enabled_in_settings', $mcpEnabledInSettings);
$tpl->set('mcp_settings_status', $mcpSettingsStatus);
$tpl->set('ai_help_enabled_in_settings', $aiHelpEnabledInSettings);
$tpl->set('ai_help_settings_status', $aiHelpSettingsStatus);
$tpl->set('run_select_settings_status', $runSelectSettingsStatus);
$tpl->set('run_select_mcp_enabled', $runSelectMcpEnabled);

// Read from the `#[McpTool]` attributes, so the page cannot drift away from what `tools/list` answers.
$mcpTools = \LiveHelperChat\Mcp\ServerFactory::tools();

$tpl->set('mcp_tools', $mcpTools);

$Result['content'] = $tpl->fetch();

$Result['path'] = array(
    array(
        'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key', 'AI MCP Server')
    )
);

?>
