<?php

header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('POST request required.');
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
    if (isset($input['ai_provider']) && trim((string)$input['ai_provider']) !== '') {
        $testConfig['ai_provider'] = trim((string)$input['ai_provider']);
    }
    if (isset($input['ai_api_mode']) && trim((string)$input['ai_api_mode']) !== '') {
        $testConfig['ai_api_mode'] = trim((string)$input['ai_api_mode']);
    }
    if (isset($input['ai_model'])) {
        $testConfig['ai_model'] = trim((string)$input['ai_model']);
    }
    if (isset($input['ai_api_key']) && trim((string)$input['ai_api_key']) !== '') {
        $testConfig['ai_api_key'] = trim((string)$input['ai_api_key']);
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
