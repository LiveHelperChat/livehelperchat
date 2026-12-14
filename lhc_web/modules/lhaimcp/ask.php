<?php

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('POST request required.');
    }

    $currentUserId = $currentUser->isLogged() ? (int)$currentUser->getUserID() : null;
    if (!\LiveHelperChat\Mcp\ServerFactory::isAiHelpEnabledInSettings(null, $currentUserId)) {
        http_response_code(403);
        echo json_encode(array('error' => true, 'message' => 'AI Help is disabled or not allowed for this IP/user in settings/settings.ini.php (ai.ai_help).'));
        exit;
    }

    $csrfToken = isset($_SERVER['HTTP_X_CSRFTOKEN']) ? $_SERVER['HTTP_X_CSRFTOKEN'] : (isset($_POST['csfr_token']) ? $_POST['csfr_token'] : '');
    if ($csrfToken === '' || !$currentUser->validateCSFRToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(array('error' => true, 'message' => 'Invalid CSRF token.'));
        exit;
    }

    // Release PHP session lock early so LLM HTTP requests never block other back-office tabs.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $mcpOptions = erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
    $data = (array)$mcpOptions->data;

    if (empty($data['ai_enabled'])) {
        http_response_code(400);
        echo json_encode(array('error' => true, 'message' => 'AI Help is disabled. Enable it in MCP Setup first.'));
        exit;
    }

    $normalized = \LiveHelperChat\Mcp\AiClient::normalizeConfig($data);
    if (!\LiveHelperChat\Mcp\AiClient::isConfigured($normalized)) {
        http_response_code(400);
        $msg = !empty($normalized['requires_api_key'])
            ? 'AI Help API key is not configured. Set it in MCP Setup first.'
            : 'Local AI endpoint URL is invalid. Set it in MCP Setup first.';
        echo json_encode(array('error' => true, 'message' => $msg));
        exit;
    }

    $rawBody = file_get_contents('php://input');
    $input = json_decode((string)$rawBody, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $messages = array();
    if (isset($input['messages']) && is_array($input['messages'])) {
        $messages = $input['messages'];
    } elseif (isset($input['question']) && trim((string)$input['question']) !== '') {
        $messages[] = array('role' => 'user', 'content' => trim((string)$input['question']));
    }

    if (empty($messages)) {
        http_response_code(400);
        echo json_encode(array('error' => true, 'message' => 'Please enter a question.'));
        exit;
    }

    $data['referer'] = erLhcoreClassSystem::getHost();

    $canRunDbSelect = \LiveHelperChat\Mcp\ServerFactory::isRunSelectAllowedInSettings(null, $currentUserId)
        && !empty($data['ai_allow_db_select'])
        && $currentUser->hasAccessTo('lhaimcp', 'run_select');
    $excludedTools = $canRunDbSelect ? array() : array('run_select', 'list_tables', 'get_table_schema');

    $runner = new \LiveHelperChat\Mcp\ToolRunner($excludedTools);
    $client = new \LiveHelperChat\Mcp\AiClient();
    $result = $client->runConversation($messages, $runner, $data);

    $providers = \LiveHelperChat\Mcp\AiClient::providers();
    $providerLabel = isset($providers[$result['provider']]['label']) ? $providers[$result['provider']]['label'] : $result['provider'];

    echo json_encode(array(
        'error' => false,
        'answer' => $result['answer'],
        'tool_trace' => $result['tool_trace'],
        'provider' => $result['provider'],
        'provider_label' => $providerLabel,
        'model' => $result['model'],
        'steps' => $result['steps'],
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array(
        'error' => true,
        'message' => $e->getMessage(),
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

exit;
