<?php

$tpl = erLhcoreClassTemplate::getInstance('lhaimcp/key.tpl.php');

$mcpOptions = erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
$data = (array)$mcpOptions->data;

if (isset($_POST['StoreOptions']) || isset($_POST['GenerateToken'])) {

    if (!isset($_POST['csfr_token']) || !$currentUser->validateCSFRToken($_POST['csfr_token'])) {
        erLhcoreClassModule::redirect('aimcp/key');
        exit;
    }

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
        'ai_provider' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
        ),
        'ai_api_mode' => new ezcInputFormDefinitionElement(
            ezcInputFormDefinitionElement::OPTIONAL, 'string'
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

    $data['server_name'] = $form->hasValidData('server_name') ? trim($form->server_name) : '';

    if (isset($_POST['GenerateToken'])) {
        $data['token'] = bin2hex(random_bytes(32));
        $tpl->set('updated', 'generated');
    } else {
        $data['token'] = $form->hasValidData('token') ? trim($form->token) : '';
        $tpl->set('updated', 'done');
    }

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
    $data['ai_provider'] = $provider;
    $data['ai_api_mode'] = $apiMode;
    $data['ai_model'] = $form->hasValidData('ai_model') ? trim($form->ai_model) : '';
    $data['ai_timeout'] = $form->hasValidData('ai_timeout') ? (int)$form->ai_timeout : 60;
    $data['ai_max_steps'] = $form->hasValidData('ai_max_steps') ? (int)$form->ai_max_steps : 6;

    if ($form->hasValidData('ai_clear_api_key') && $form->ai_clear_api_key == true) {
        $data['ai_api_key'] = '';
    } elseif ($form->hasValidData('ai_api_key') && trim($form->ai_api_key) !== '') {
        $data['ai_api_key'] = \LiveHelperChat\Mcp\AiClient::encryptApiKey($form->ai_api_key);
    } elseif (!empty($data['ai_api_key']) && !\LiveHelperChat\Mcp\AiClient::isEncryptedApiKey($data['ai_api_key'])) {
        // Migrate any legacy plaintext API key to encrypted storage on save.
        $data['ai_api_key'] = \LiveHelperChat\Mcp\AiClient::encryptApiKey($data['ai_api_key']);
    }

    // Prevent erLhcoreClassModelChatConfig::saveThis() from logging raw serialized secrets to lh_audits.
    $mcpOptions->explain = 'ignore';
    $mcpOptions->type = 0;
    $mcpOptions->hidden = 1;
    $mcpOptions->identifier = 'ai_mcp_options';
    $mcpOptions->value = serialize($data);
    $mcpOptions->saveThis();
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
$tpl->set('ai_provider', $normalizedAi['provider']);
$tpl->set('ai_api_mode', $normalizedAi['api_mode']);
$tpl->set('ai_has_api_key', $normalizedAi['api_key'] !== '');
$tpl->set('ai_model', isset($data['ai_model']) ? (string)$data['ai_model'] : '');
$tpl->set('ai_timeout', $normalizedAi['timeout']);
$tpl->set('ai_max_steps', $normalizedAi['max_steps']);
$tpl->set('can_use_ai_help', $currentUser->hasAccessTo('lhaimcp', 'use_ai_help'));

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
