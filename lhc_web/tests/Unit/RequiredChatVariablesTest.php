<?php

namespace Tests\Unit;

/**
 * Department "Required chat variables" (department edit -> Miscellaneous).
 *
 * A department can require that a chat is started only if valid data is passed for at
 * least one of the checked chat variables. Encrypted variables count only if they were
 * passed encrypted and decrypted successfully.
 *
 * Relies on fixture data from tests/fixtures/schema.sql:
 *   - department 2 "Required chat variables" with bot_configuration.required_chat_vars = [1, 2]
 *   - chat variable 1 `req_plain`  (string, department 2)
 *   - chat variable 2 `req_secure` (encrypted, AES-256-GCM + key binding required, department 2)
 *   - chat variable 3 `opt_note`   (string, department 2, not required)
 *   - lh_chat_start_settings for department 2 with the encryption key below
 */
class RequiredChatVariablesTest extends LegacyTestCase
{
    private const DEP_ID = 2;
    private const VAR_PLAIN = 1;
    private const VAR_SECURE = 2;
    private const VAR_OPTIONAL = 3;
    private const ENCRYPTION_KEY = 'e2e-required-chat-vars-encryption-key-0123456789';

    /** @var array<\erLhAbstractModelChatVariable> */
    private array $createdVariables = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$legacyBasePath) {
            chdir(self::$legacyBasePath);

            $sys = \erLhcoreClassSystem::instance();
            if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
                $sys->SiteDir = self::$legacyBasePath . '/';
            }
            if (empty($sys->Language)) {
                $sys->Language = 'en_EN';
            }
            if (empty($sys->SiteAccess)) {
                $sys->SiteAccess = \erConfigClassLhConfig::getInstance()->getSetting('site', 'default_site_access');
            }
        }

        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $_SERVER['HTTP_USER_AGENT'] = $_SERVER['HTTP_USER_AGENT'] ?? 'PHPUnit';

        $department = \erLhcoreClassModelDepartament::fetch(self::DEP_ID);
        if (!($department instanceof \erLhcoreClassModelDepartament) || empty($department->bot_configuration_array['required_chat_vars'])) {
            $this->markTestSkipped('Fixture department ' . self::DEP_ID . ' with required chat variables is missing. Run composer test:reset-db.');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->createdVariables as $variable) {
            if (!empty($variable->id)) {
                $variable->removeThis();
            }
        }
        $this->createdVariables = [];

        parent::tearDown();
    }

    public function test_fixture_department_requires_variables(): void
    {
        $this->assertSame(
            [self::VAR_PLAIN, self::VAR_SECURE],
            \erLhcoreClassChatValidator::getRequiredChatVariableIds(\erLhcoreClassModelDepartament::fetch(self::DEP_ID))
        );
        $this->assertSame([], \erLhcoreClassChatValidator::getRequiredChatVariableIds(\erLhcoreClassModelDepartament::fetch(1)), 'default department has no requirement');
        $this->assertSame([], \erLhcoreClassChatValidator::getRequiredChatVariableIds(false), 'no department');
    }

    public function test_filter_required_chat_variables_keeps_only_applicable(): void
    {
        $this->assertSame(
            [self::VAR_PLAIN, self::VAR_SECURE, self::VAR_OPTIONAL],
            \LiveHelperChat\Validators\DepartmentValidator::filterRequiredChatVariables([self::VAR_OPTIONAL, self::VAR_SECURE, self::VAR_PLAIN, self::VAR_PLAIN, 999999, 0, -5, 'abc'], self::DEP_ID),
            'unknown, invalid and duplicate ids are dropped, result is sorted'
        );

        $this->assertSame([], \LiveHelperChat\Validators\DepartmentValidator::filterRequiredChatVariables([self::VAR_PLAIN, self::VAR_SECURE], 1), 'variables of another department are not accepted');
        $this->assertSame([], \LiveHelperChat\Validators\DepartmentValidator::filterRequiredChatVariables([], self::DEP_ID));

        // Variable applicable to all departments is accepted for any department
        $globalVariable = $this->createVariable(['var_identifier' => 'phpunit_global', 'dep_id' => 0]);
        $this->assertSame([(int)$globalVariable->id], \LiveHelperChat\Validators\DepartmentValidator::filterRequiredChatVariables([$globalVariable->id, self::VAR_PLAIN], 1));
        $this->assertSame([self::VAR_PLAIN, (int)$globalVariable->id], \LiveHelperChat\Validators\DepartmentValidator::filterRequiredChatVariables([$globalVariable->id, self::VAR_PLAIN], self::DEP_ID));
    }

    public function test_is_chat_variable_data_valid(): void
    {
        $plain = $this->variableStub(0);
        $integer = $this->variableStub(1);
        $encrypted = $this->variableStub(3);
        $tryDecrypt = $this->variableStub(0, 1);

        $this->assertTrue(\erLhcoreClassChatValidator::isChatVariableDataValid($plain, 'value', false, false));
        $this->assertTrue(\erLhcoreClassChatValidator::isChatVariableDataValid($integer, 0, false, false), 'zero integer is valid data');
        $this->assertFalse(\erLhcoreClassChatValidator::isChatVariableDataValid($plain, '', false, false), 'empty string');
        $this->assertFalse(\erLhcoreClassChatValidator::isChatVariableDataValid($plain, null, false, false), 'null, e.g. missing JWT content field');
        $this->assertFalse(\erLhcoreClassChatValidator::isChatVariableDataValid($plain, 'value', true, false), 'processing failed');

        $this->assertTrue(\erLhcoreClassChatValidator::isChatVariableDataValid($encrypted, 'value', false, true), 'decrypted');
        $this->assertFalse(\erLhcoreClassChatValidator::isChatVariableDataValid($encrypted, 'value', false, false), 'encrypted variable passed as plain value');
        $this->assertFalse(\erLhcoreClassChatValidator::isChatVariableDataValid($encrypted, 'error', true, false), 'decryption failed');

        $this->assertTrue(\erLhcoreClassChatValidator::isChatVariableDataValid($tryDecrypt, 'value', false, true), 'try decrypt variable decrypted');
        $this->assertFalse(\erLhcoreClassChatValidator::isChatVariableDataValid($tryDecrypt, 'value', false, false), 'try decrypt variable passed as plain value');
    }

    public function test_is_required_chat_variables_satisfied(): void
    {
        $department = \erLhcoreClassModelDepartament::fetch(self::DEP_ID);

        $this->assertFalse(\erLhcoreClassChatValidator::isRequiredChatVariablesSatisfied($department, []));
        $this->assertFalse(\erLhcoreClassChatValidator::isRequiredChatVariablesSatisfied($department, [self::VAR_OPTIONAL]), 'not required variable does not count');
        $this->assertTrue(\erLhcoreClassChatValidator::isRequiredChatVariablesSatisfied($department, [self::VAR_PLAIN]), 'one of required is enough');
        $this->assertTrue(\erLhcoreClassChatValidator::isRequiredChatVariablesSatisfied($department, ['2']), 'string id');
        $this->assertTrue(\erLhcoreClassChatValidator::isRequiredChatVariablesSatisfied(\erLhcoreClassModelDepartament::fetch(1), []), 'department without requirement');
        $this->assertTrue(\erLhcoreClassChatValidator::isRequiredChatVariablesSatisfied(false, []), 'no department');
    }

    public function test_start_chat_without_variables_is_rejected(): void
    {
        $this->assertTrue($this->hasRequiredVariablesError($this->validateStartChat([])));
    }

    public function test_start_chat_with_only_optional_variable_is_rejected(): void
    {
        $this->assertTrue($this->hasRequiredVariablesError($this->validateStartChat([self::VAR_OPTIONAL => 'note'])));
    }

    public function test_start_chat_with_required_plain_variable_is_accepted(): void
    {
        $this->assertFalse($this->hasRequiredVariablesError($this->validateStartChat([self::VAR_PLAIN => 'customer-42'])));
    }

    public function test_start_chat_with_encrypted_variable(): void
    {
        $this->assertTrue(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => 'customer-42'])),
            'plain value for encrypted variable'
        );

        $this->assertTrue(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => \lhSecurity::encrypt('customer-42', 'wrong-key-wrong-key-wrong-key-wrong-key-0000', 'req_secure')])),
            'encrypted with a wrong key'
        );

        $this->assertTrue(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => \lhSecurity::encrypt('customer-42', self::ENCRYPTION_KEY, 'req_plain')])),
            'encrypted for another variable identifier'
        );

        $this->assertTrue(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => \lhSecurity::encrypt('customer-42', self::ENCRYPTION_KEY)])),
            'key binding is required for this variable'
        );

        $this->assertTrue(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => \lhSecurity::encrypt('customer-42__varex' . (time() - 60), self::ENCRYPTION_KEY, 'req_secure')])),
            'expired encrypted value'
        );

        $this->assertTrue(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => \lhSecurity::encryptLegacy('customer-42', self::ENCRYPTION_KEY)])),
            'legacy AES-256-CBC value while authenticated encryption is required'
        );

        $chat = null;
        $this->assertFalse(
            $this->hasRequiredVariablesError($this->validateStartChat([self::VAR_SECURE => \lhSecurity::encrypt('customer-42', self::ENCRYPTION_KEY, 'req_secure')], [], $chat)),
            'valid encrypted value'
        );

        $secureItem = null;
        foreach ($chat->additional_data_array as $item) {
            if (isset($item['identifier']) && $item['identifier'] === 'req_secure') {
                $secureItem = $item;
            }
        }
        $this->assertNotNull($secureItem, 'decrypted variable is stored in additional data');
        $this->assertSame('customer-42', $secureItem['value']);
        $this->assertTrue($secureItem['secure']);
    }

    public function test_start_chat_with_invalid_secure_and_valid_plain_is_accepted(): void
    {
        $this->assertFalse($this->hasRequiredVariablesError($this->validateStartChat([
            self::VAR_SECURE => 'not-encrypted',
            self::VAR_PLAIN => 'customer-42',
        ])));
    }

    public function test_offline_request_is_not_restricted(): void
    {
        $this->assertFalse($this->hasRequiredVariablesError($this->validateStartChat([], ['offline' => true])));
    }

    public function test_department_without_requirement_is_not_restricted(): void
    {
        $this->assertFalse($this->hasRequiredVariablesError($this->validateStartChat([], [], $chat, 1)));
    }

    /**
     * Runs chat start validation the same way widgetrestapi/submitonline does.
     */
    private function validateStartChat(array $jsVars, array $additionalParams = [], &$chat = null, int $depId = self::DEP_ID): array
    {
        $chat = new \erLhcoreClassModelChat();

        $inputData = new \stdClass();
        $inputData->chatprefill = '';
        $inputData->email = '';
        $inputData->username = '';
        $inputData->phone = '';
        $inputData->product_id = '';
        $inputData->bot_id = '';
        $inputData->trigger_id = '';
        $inputData->validate_start_chat = false;
        $inputData->priority = false;
        $inputData->only_bot_online = 0;
        $inputData->vid = '';
        $inputData->skip_bot = false;
        $inputData->departament_id = $depId;

        $startDataFields = \erLhcoreClassChatValidator::getStartChatSettingsByDepartment($depId);

        $payload = ['DepartamentID' => $depId, 'Question' => 'Hello'];
        if (!empty($jsVars)) {
            $payload['jsvar'] = $jsVars;
        }

        $additionalParams = array_merge(['payload_data' => $payload, 'ignore_captcha' => true], $additionalParams);

        return \erLhcoreClassChatValidator::validateStartChat($inputData, $startDataFields, $chat, $additionalParams);
    }

    private function hasRequiredVariablesError(array $errors): bool
    {
        $message = \erTranslationClassLhTranslation::getInstance()->getTranslation('chat/startchat', 'Chat cannot be started because required information is missing or invalid.');
        // Reported as blocked_user so the widget aborts start chat and shows the message
        return isset($errors['blocked_user']) && $errors['blocked_user'] === htmlspecialchars($message);
    }

    private function variableStub(int $type, int $tryDecrypt = 0): \erLhAbstractModelChatVariable
    {
        $variable = new \erLhAbstractModelChatVariable();
        $variable->type = $type;
        $variable->try_decrypt = $tryDecrypt;
        return $variable;
    }

    private function createVariable(array $attributes): \erLhAbstractModelChatVariable
    {
        $variable = new \erLhAbstractModelChatVariable();
        $variable->var_name = 'PHPUnit variable';
        $variable->js_variable = 'lhc_var.phpunit';
        foreach ($attributes as $attribute => $value) {
            $variable->{$attribute} = $value;
        }
        $variable->saveThis();
        $this->createdVariables[] = $variable;
        return $variable;
    }
}
