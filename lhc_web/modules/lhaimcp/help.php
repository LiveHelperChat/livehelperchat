<?php

$tpl = erLhcoreClassTemplate::getInstance('lhaimcp/help.tpl.php');

$mcpOptions = erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
$data = (array)$mcpOptions->data;

$normalized = \LiveHelperChat\Mcp\AiClient::normalizeConfig($data);
$providers = \LiveHelperChat\Mcp\AiClient::providers();
$aiConfigured = !empty($data['ai_enabled']) && $normalized['api_key'] !== '';

$tpl->set('ai_configured', $aiConfigured);
$tpl->set('ai_provider_label', $providers[$normalized['provider']]['label']);
$tpl->set('ai_model', $normalized['model']);
$tpl->set('can_configure_ai', $currentUser->hasAccessTo('lhaimcp', 'use'));
$tpl->set('mcp_tools', \LiveHelperChat\Mcp\ServerFactory::tools());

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
