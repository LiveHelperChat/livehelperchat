<?php

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('POST request required.');
    }

    $currentUserId = $currentUser->isLogged() ? (int)$currentUser->getUserID() : null;
    if (!\LiveHelperChat\Mcp\ServerFactory::isAiHelpEnabledInSettings(null, $currentUserId)) {
        http_response_code(403);
        echo json_encode(array('ok' => false, 'message' => 'AI Help is disabled or not allowed for this IP/user in settings/settings.ini.php (ai.ai_help).'));
        exit;
    }

    $csrfToken = isset($_SERVER['HTTP_X_CSRFTOKEN']) ? $_SERVER['HTTP_X_CSRFTOKEN'] : (isset($_POST['csfr_token']) ? $_POST['csfr_token'] : '');
    if ($csrfToken === '' || !$currentUser->validateCSFRToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(array('ok' => false, 'message' => 'Invalid CSRF token.'));
        exit;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $mcpOptions = erLhcoreClassModelChatConfig::fetch('ai_mcp_options');
    $stored = (array)$mcpOptions->data;

    $rawBody = file_get_contents('php://input');
    $input = json_decode((string)$rawBody, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $testConfig = $stored;
    $storedProvider = isset($stored['ai_provider']) ? strtolower(trim((string)$stored['ai_provider'])) : \LiveHelperChat\Mcp\AiClient::PROVIDER_OPENAI;
    $storedEndpoint = isset($stored['ai_endpoint']) ? trim((string)$stored['ai_endpoint']) : '';

    if (isset($input['ai_provider']) && trim((string)$input['ai_provider']) !== '') {
        $testConfig['ai_provider'] = trim((string)$input['ai_provider']);
    }
    if (isset($input['ai_api_mode']) && trim((string)$input['ai_api_mode']) !== '') {
        $testConfig['ai_api_mode'] = trim((string)$input['ai_api_mode']);
    }
    if (isset($input['ai_endpoint'])) {
        $testConfig['ai_endpoint'] = trim((string)$input['ai_endpoint']);
    }
    if (isset($input['ai_model'])) {
        $testConfig['ai_model'] = trim((string)$input['ai_model']);
    }

    $requestedProvider = isset($testConfig['ai_provider']) ? strtolower(trim((string)$testConfig['ai_provider'])) : \LiveHelperChat\Mcp\AiClient::PROVIDER_OPENAI;
    $requestedEndpoint = isset($testConfig['ai_endpoint']) ? trim((string)$testConfig['ai_endpoint']) : '';
    $explicitApiKey = isset($input['ai_api_key']) ? trim((string)$input['ai_api_key']) : '';

    if ($explicitApiKey !== '') {
        $testConfig['ai_api_key'] = $explicitApiKey;
    } elseif ($requestedProvider !== $storedProvider || ($requestedProvider === \LiveHelperChat\Mcp\AiClient::PROVIDER_LOCAL && \LiveHelperChat\Mcp\AiClient::resolveLocalEndpoint($requestedEndpoint) !== \LiveHelperChat\Mcp\AiClient::resolveLocalEndpoint($storedEndpoint))) {
        // Never forward a stored provider API key to a different provider or modified local endpoint.
        $testConfig['ai_api_key'] = '';
    }
    if (isset($input['ai_timeout']) && (int)$input['ai_timeout'] > 0) {
        $testConfig['ai_timeout'] = (int)$input['ai_timeout'];
    }
    $testConfig['referer'] = erLhcoreClassSystem::getHost();

    $client = new \LiveHelperChat\Mcp\AiClient();
    $result = $client->testConnection($testConfig);

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(array(
        'ok' => false,
        'message' => $e->getMessage(),
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

exit;
