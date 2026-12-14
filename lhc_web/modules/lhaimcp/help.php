<?php

$tpl = erLhcoreClassTemplate::getInstance('lhaimcp/help.tpl.php');

$mcpOptions = erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
$data = (array)$mcpOptions->data;

$currentUserId = $currentUser->isLogged() ? (int)$currentUser->getUserID() : null;
$aiHelpSettingsStatus = \LiveHelperChat\Mcp\ServerFactory::getAiHelpSettingsStatus(null, $currentUserId);
$aiHelpEnabledInSettings = $aiHelpSettingsStatus['allowed'];
$runSelectSettingsStatus = \LiveHelperChat\Mcp\ServerFactory::getRunSelectSettingsStatus(null, $currentUserId);
$canRunDbSelect = $runSelectSettingsStatus['allowed']
    && !empty($data['ai_allow_db_select'])
    && $currentUser->hasAccessTo('lhaimcp', 'run_select');

$normalized = \LiveHelperChat\Mcp\AiClient::normalizeConfig($data);
$providers = \LiveHelperChat\Mcp\AiClient::providers();
$aiConfigured = $aiHelpEnabledInSettings && !empty($data['ai_enabled']) && \LiveHelperChat\Mcp\AiClient::isConfigured($normalized);

// Include AI Help only `#[LocalTool]` tools (run_select, list_tables, get_table_schema).
$allTools = \LiveHelperChat\Mcp\ServerFactory::tools(true);
$excludedDbTools = array('run_select', 'list_tables', 'get_table_schema');
$availableTools = $canRunDbSelect
    ? $allTools
    : array_values(array_filter($allTools, function ($t) use ($excludedDbTools) {
        return !in_array($t['name'], $excludedDbTools, true);
    }));

$tpl->set('ai_help_enabled_in_settings', $aiHelpEnabledInSettings);
$tpl->set('ai_help_settings_status', $aiHelpSettingsStatus);
$tpl->set('run_select_settings_status', $runSelectSettingsStatus);
$tpl->set('can_run_db_select', $canRunDbSelect);
$tpl->set('ai_configured', $aiConfigured);
$tpl->set('ai_provider_label', $providers[$normalized['provider']]['label']);
$tpl->set('ai_model', $normalized['model']);
$tpl->set('can_configure_ai', $currentUser->hasAccessTo('lhaimcp', 'use'));
$tpl->set('mcp_tools', $availableTools);
$tpl->set('ai_system_prompt', \LiveHelperChat\Mcp\AiClient::systemPrompt());

$Result['content'] = $tpl->fetch();

$Result['path'] = array(
    array(
        'url' => erLhcoreClassDesign::baseurl('aimcp/key'),
        'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/key', 'AI MCP Server')
    ),
    array(
        'title' => erTranslationClassLhTranslation::getInstance()->getTranslation('lhaimcp/help', 'AI Help')
    )
);

?>
