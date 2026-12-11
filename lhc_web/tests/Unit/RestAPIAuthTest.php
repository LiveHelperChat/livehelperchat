<?php

namespace Tests\Unit;

use LiveHelperChat\Helpers\Bot\Validator;
use PHPUnit\Framework\TestCase;

class RestAPIAuthTest extends TestCase
{
    private array $storedParams;
    private string $existingJson;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storedParams = [
            [
                'id' => 'temp1',
                'name' => 'Basic auth call',
                'authorization' => 'basicauth',
                'auth_username' => 'api_user',
                'auth_password' => 'super-secret-password',
                'clear_auth_password' => true,
            ],
            [
                'id' => 'temp2',
                'name' => 'Bearer call',
                'authorization' => 'bearer',
                'auth_bearer' => 'tok_live_12345',
            ],
            [
                'id' => 'temp3',
                'name' => 'API key call',
                'authorization' => 'apikey',
                'api_key_location' => 'header',
                'auth_api_key_name' => 'X-API-Key',
                'auth_api_key_key' => '0',
            ],
            [
                'id' => 'temp4',
                'name' => 'No auth call',
                'authorization' => '',
            ],
        ];

        $this->existingJson = json_encode([
            'host' => 'https://api.example.com',
            'parameters' => $this->storedParams,
        ]);
    }

    public function test_sanitize_rest_api_parameters_hides_auth_secrets_and_exposes_configured_flags(): void
    {
        $sanitized = Validator::sanitizeRestAPIParametersForForm($this->storedParams);

        $this->assertSame('api_user', $sanitized[0]['auth_username'], 'auth_username remains visible');
        $this->assertSame('', $sanitized[0]['auth_password'], 'auth_password is not exposed');
        $this->assertTrue($sanitized[0]['has_auth_password'], 'has_auth_password is true when stored');
        $this->assertFalse(isset($sanitized[0]['clear_auth_password']), 'clear_auth_password is stripped on normal render');

        $this->assertSame('', $sanitized[1]['auth_bearer'], 'auth_bearer is not exposed');
        $this->assertTrue($sanitized[1]['has_auth_bearer'], 'has_auth_bearer is true when stored');
        $this->assertFalse($sanitized[1]['has_auth_password'], 'unrelated has_auth_password is false');

        $this->assertSame('X-API-Key', $sanitized[2]['auth_api_key_name'], 'auth_api_key_name remains visible');
        $this->assertSame('', $sanitized[2]['auth_api_key_key'], 'auth_api_key_key is not exposed');
        $this->assertTrue($sanitized[2]['has_auth_api_key_key'], 'string "0" is recognized as configured');

        $this->assertFalse($sanitized[3]['has_auth_password'], 'empty param has_auth_password is false');
        $this->assertFalse($sanitized[3]['has_auth_bearer'], 'empty param has_auth_bearer is false');
        $this->assertFalse($sanitized[3]['has_auth_api_key_key'], 'empty param has_auth_api_key_key is false');

        $jsonOutput = json_encode($sanitized);
        $this->assertStringNotContainsString('super-secret-password', $jsonOutput, 'serialized JSON does not contain auth_password');
        $this->assertStringNotContainsString('tok_live_12345', $jsonOutput, 'serialized JSON does not contain auth_bearer');
    }

    public function test_sanitize_rest_api_parameters_validation_error_uses_stored_parameters_for_flags(): void
    {
        $unsavedParams = [
            [
                'id' => 'temp4',
                'name' => 'No auth call edited',
                'authorization' => 'bearer',
                'auth_bearer' => 'unsaved-new-token',
            ],
        ];

        $sanitizedAfterError = Validator::sanitizeRestAPIParametersForForm($unsavedParams, $this->storedParams);
        $this->assertSame('', $sanitizedAfterError[0]['auth_bearer'], 'unsaved auth_bearer is not echoed back');
        $this->assertFalse($sanitizedAfterError[0]['has_auth_bearer'], 'has_auth_bearer reflects DB state (false) rather than unsaved input');

        $sanitizedNewFormError = Validator::sanitizeRestAPIParametersForForm($unsavedParams, []);
        $this->assertSame('', $sanitizedNewFormError[0]['auth_bearer'], 'new rest api form error does not echo auth_bearer');
        $this->assertFalse($sanitizedNewFormError[0]['has_auth_bearer'], 'new rest api form error marks has_auth_bearer false');
    }

    public function test_merge_rest_api_auth_configuration_preserves_secrets_on_save(): void
    {
        $submittedUnchanged = json_encode([
            'host' => 'https://api.example.com',
            'parameters' => [
                [
                    'id' => 'temp1',
                    'name' => 'Basic auth call updated',
                    'authorization' => 'basicauth',
                    'auth_username' => 'api_user_new',
                    'auth_password' => '',
                    'has_auth_password' => true,
                    '$$hashKey' => 'object:12',
                ],
                [
                    'id' => 'temp2',
                    'name' => 'Bearer call',
                    'authorization' => 'bearer',
                    'auth_bearer' => '',
                    'has_auth_bearer' => true,
                ],
                [
                    'id' => 'temp3',
                    'name' => 'API key call',
                    'authorization' => 'apikey',
                    'api_key_location' => 'header',
                    'auth_api_key_name' => 'X-API-Key',
                    'auth_api_key_key' => '',
                    'has_auth_api_key_key' => true,
                ],
            ],
        ]);

        $mergedJson = Validator::mergeRestAPIAuthConfiguration($submittedUnchanged, $this->existingJson);
        $merged = json_decode($mergedJson, true);

        $this->assertSame('api_user_new', $merged['parameters'][0]['auth_username'], 'updated username is saved');
        $this->assertSame('super-secret-password', $merged['parameters'][0]['auth_password'], 'blank auth_password preserves existing password');
        $this->assertFalse(isset($merged['parameters'][0]['has_auth_password']), 'has_auth_password helper flag is stripped before save');
        $this->assertFalse(isset($merged['parameters'][0]['clear_auth_password']), 'clear_auth_password helper flag is stripped before save');
        $this->assertFalse(isset($merged['parameters'][0]['$$hashKey']), '$$hashKey is stripped');

        $this->assertSame('tok_live_12345', $merged['parameters'][1]['auth_bearer'], 'blank auth_bearer preserves existing token');
        $this->assertSame('0', $merged['parameters'][2]['auth_api_key_key'], 'blank auth_api_key_key preserves existing "0" API key');
    }

    public function test_merge_rest_api_auth_configuration_replaces_or_clears_secrets(): void
    {
        $submittedUpdateAndClear = json_encode([
            'host' => 'https://api.example.com',
            'parameters' => [
                [
                    'id' => 'temp1',
                    'authorization' => 'basicauth',
                    'auth_username' => 'api_user',
                    'auth_password' => 'rotated-password',
                    'has_auth_password' => true,
                ],
                [
                    'id' => 'temp2',
                    'authorization' => 'bearer',
                    'auth_bearer' => '',
                    'has_auth_bearer' => true,
                    'clear_auth_bearer' => true,
                ],
                [
                    'id' => 'temp3',
                    'authorization' => 'apikey',
                    'api_key_location' => 'header',
                    'auth_api_key_name' => 'X-API-Key',
                    'auth_api_key_key' => 'ignored-when-clear-checked',
                    'has_auth_api_key_key' => true,
                    'clear_auth_api_key_key' => true,
                ],
            ],
        ]);

        $mergedUpdateClear = json_decode(Validator::mergeRestAPIAuthConfiguration($submittedUpdateAndClear, $this->existingJson), true);

        $this->assertSame('rotated-password', $mergedUpdateClear['parameters'][0]['auth_password'], 'non-empty submitted password replaces stored password');
        $this->assertSame('', $mergedUpdateClear['parameters'][1]['auth_bearer'], 'clear_auth_bearer explicitly clears stored bearer token');
        $this->assertSame('', $mergedUpdateClear['parameters'][2]['auth_api_key_key'], 'clear_auth_api_key_key takes precedence and clears stored API key');
    }

    public function test_merge_rest_api_auth_configuration_cloned_tab_and_deleted_tab_isolation(): void
    {
        $submittedCloneAndDelete = json_encode([
            'host' => 'https://api.example.com',
            'parameters' => [
                // temp1 was deleted; this brand new param sits at index 0 and must NOT inherit temp1's password
                [
                    'id' => 'temp_new_0',
                    'authorization' => 'basicauth',
                    'auth_username' => 'fresh_user',
                    'auth_password' => '',
                ],
                // cloned from temp2 without modifying token
                [
                    'id' => 'temp_clone_2',
                    'cloned_from_id' => 'temp2',
                    'authorization' => 'bearer',
                    'auth_bearer' => '',
                    'has_auth_bearer' => true,
                ],
                // cloned from temp2 with explicit clear
                [
                    'id' => 'temp_clone_2_cleared',
                    'cloned_from_id' => 'temp2',
                    'authorization' => 'bearer',
                    'auth_bearer' => '',
                    'has_auth_bearer' => true,
                    'clear_auth_bearer' => true,
                ],
            ],
        ]);

        $mergedCloneDelete = json_decode(Validator::mergeRestAPIAuthConfiguration($submittedCloneAndDelete, $this->existingJson), true);

        $this->assertSame('', $mergedCloneDelete['parameters'][0]['auth_password'], 'new param at deleted index does not inherit deleted param secret');
        $this->assertSame('tok_live_12345', $mergedCloneDelete['parameters'][1]['auth_bearer'], 'cloned param inherits stored secret from cloned_from_id');
        $this->assertFalse(isset($mergedCloneDelete['parameters'][1]['cloned_from_id']), 'cloned_from_id is stripped before save');
        $this->assertSame('', $mergedCloneDelete['parameters'][2]['auth_bearer'], 'cloned param with clear flag clears secret');
    }

    public function test_model_configuration_array_cache_invalidation(): void
    {
        $model = new \erLhcoreClassModelGenericBotRestAPI();
        $model->configuration = $this->existingJson;
        $before = $model->configuration_array;
        $this->assertSame('super-secret-password', $before['parameters'][0]['auth_password'], 'initial configuration_array decodes existing config');

        $model->configuration = json_encode([
            'host' => 'https://updated.example.com',
            'parameters' => [],
        ]);
        if (isset($model->configuration_array)) {
            unset($model->configuration_array);
        }
        $after = $model->configuration_array;
        $this->assertSame('https://updated.example.com', $after['host'], 'configuration_array reflects updated configuration after unset');
    }
}
