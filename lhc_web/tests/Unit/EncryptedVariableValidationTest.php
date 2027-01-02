<?php

namespace Tests\Unit;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class EncryptedVariableValidationTest extends TestCase
{
    public function test_encrypted_variable_validation(): void
    {
        require_once __DIR__ . '/fixtures/encrypted_variable_stubs.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhexternal/lhsecurity.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhchat/lhchatvalidator.php';

$threwMissingKey = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig('plaintext_spoofed_value', []);
} catch (\Exception $e) {
    $threwMissingKey = true;
    Assert::assertSame('Encryption key is not configured', $e->getMessage(), 'Throws clear error when encryption key is missing');
}
Assert::assertTrue($threwMissingKey, 'Missing encryption key throws instead of returning plaintext');

$threwEmptyKey = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig('plaintext_spoofed_value', ['custom_fields_encryption' => '']);
} catch (\Exception $e) {
    $threwEmptyKey = true;
}
Assert::assertTrue($threwEmptyKey, 'Empty encryption key throws instead of returning plaintext');

$threwEmptyVal = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig('', ['custom_fields_encryption' => $globalKey]);
} catch (\Exception $e) {
    $threwEmptyVal = true;
}
Assert::assertTrue($threwEmptyVal, 'Empty encrypted value throws instead of succeeding');

$cipherText = \lhSecurity::encrypt('11200930', $globalKey);
Assert::assertTrue(strpos($cipherText, 'v2:') === 0, '\lhSecurity::encrypt produces v2: authenticated token');
Assert::assertTrue(strlen($cipherText) > 40, 'v2: token length exceeds 40 characters for try_decrypt compatibility');
Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($cipherText, ['custom_fields_encryption' => $globalKey]),
    'Valid v2 AES-256-GCM ciphertext decrypts cleanly'
);

$legacyCipherText = \lhSecurity::encryptLegacy('11200930', $globalKey);
Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyCipherText, ['custom_fields_encryption' => $globalKey]),
    'Previous configuration still decrypts legacy AES-256-CBC ciphertext'
);

// Legacy token of a different key can have a valid padding by accident, it is "decrypted" to random bytes then
$threwNotUtf8 = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig(\lhSecurity::encryptLegacy("\x84\xC7\xFA\xDD\xA9I", $globalKey), ['custom_fields_encryption' => $globalKey], 'lhc.email');
} catch (\Exception $e) {
    $threwNotUtf8 = true;
    Assert::assertSame('Decrypted value is not valid UTF-8', $e->getMessage(), 'Throws clear error when decrypted value is not a text');
}
Assert::assertTrue($threwNotUtf8, 'Decrypted value which is not valid UTF-8 is rejected');

Assert::assertSame(
    'Žemaitė 😀',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig(\lhSecurity::encryptLegacy('Žemaitė 😀', $globalKey), ['custom_fields_encryption' => $globalKey], 'lhc.nick'),
    'Multibyte UTF-8 value is still accepted'
);

// IV bit-flipping on v2 token must fail authentication
$v2Raw = base64_decode(substr($cipherText, 3), true);
$v2TamperedIv = $v2Raw;
$v2TamperedIv[0] = chr(ord($v2TamperedIv[0]) ^ 0x01);
$v2TamperedIvToken = 'v2:' . base64_encode($v2TamperedIv);
$threwTamperedIv = false;
try {
    \lhSecurity::decrypt($v2TamperedIvToken, $globalKey);
} catch (\Exception $e) {
    $threwTamperedIv = true;
}
Assert::assertTrue($threwTamperedIv, 'v2 token rejects IV bit-flip tampering');

// Ciphertext bit-flipping on v2 token must fail authentication
$v2TamperedCt = $v2Raw;
$v2TamperedCt[strlen($v2TamperedCt) - 1] = chr(ord($v2TamperedCt[strlen($v2TamperedCt) - 1]) ^ 0x01);
$v2TamperedCtToken = 'v2:' . base64_encode($v2TamperedCt);
$threwTamperedCt = false;
try {
    \lhSecurity::decrypt($v2TamperedCtToken, $globalKey);
} catch (\Exception $e) {
    $threwTamperedCt = true;
}
Assert::assertTrue($threwTamperedCt, 'v2 token rejects ciphertext bit-flip tampering');

// Non-strict base64 characters must be rejected
$threwBadBase64 = false;
try {
    \lhSecurity::decrypt('not valid base64!!!***', $globalKey, '', true);
} catch (\Exception $e) {
    $threwBadBase64 = true;
}
Assert::assertTrue($threwBadBase64, 'Strict base64_decode rejects malformed base64 characters');

// require_authenticated_encryption=true rejects legacy AES-256-CBC
$threwLegacyRejected = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyCipherText, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_authenticated_encryption' => true,
    ]);
} catch (\Exception $e) {
    $threwLegacyRejected = true;
}
Assert::assertTrue($threwLegacyRejected, 'require_authenticated_encryption rejects legacy AES-256-CBC token');

// Non-ChatVariable paths (empty $options) enforce custom_fields_require_auth_enc from start_chat_data
$threwLegacyCustomField = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyCipherText, [
        'custom_fields_encryption' => $globalKey,
        'custom_fields_require_auth_enc' => true,
    ], 'Bet ID 2');
} catch (\Exception $e) {
    $threwLegacyCustomField = true;
}
Assert::assertTrue($threwLegacyCustomField, 'custom_fields_require_auth_enc rejects legacy CBC on non-ChatVariable paths');

Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($cipherText, [
        'custom_fields_encryption' => $globalKey,
        'custom_fields_require_auth_enc' => true,
    ], 'Bet ID 2'),
    'custom_fields_require_auth_enc accepts valid v2 AES-256-GCM on non-ChatVariable paths'
);

// Explicit per-variable option (require_authenticated_encryption=false) still allows per-variable migration
Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyCipherText, [
        'custom_fields_encryption' => $globalKey,
        'custom_fields_require_auth_enc' => true,
    ], 'skin_id', [
        'require_authenticated_encryption' => false,
    ]),
    'Explicit per-variable option overrides custom_fields_require_auth_enc during migration'
);

Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($cipherText, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_authenticated_encryption' => true,
    ]),
    'require_authenticated_encryption accepts valid v2 AES-256-GCM token'
);

// require_varexp=true rejects tokens without __varex and accepts valid future __varex
$threwMissingVarexp = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($cipherText, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_varexp' => true,
    ]);
} catch (\Exception $e) {
    $threwMissingVarexp = true;
    Assert::assertSame('Encrypted value requires expiration timestamp', $e->getMessage(), 'require_varexp throws clear error when __varex is missing');
}
Assert::assertTrue($threwMissingVarexp, 'require_varexp rejects v2 token without __varex');

$threwLegacyMissingVarexp = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyCipherText, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_varexp' => true,
    ]);
} catch (\Exception $e) {
    $threwLegacyMissingVarexp = true;
}
Assert::assertTrue($threwLegacyMissingVarexp, 'require_varexp rejects legacy token without __varex');

$legacyWithFutureVarexp = \lhSecurity::encryptLegacy('11200930__varex' . (time() + 300), $globalKey);
Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyWithFutureVarexp, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_varexp' => true,
    ]),
    'require_varexp accepts legacy token with valid future __varex when legacy is allowed'
);

// Key-value binding (AAD) tests
$boundPidToken = \lhSecurity::encrypt('11200930__varex' . (time() + 300), $globalKey, 'pid');

// Bound token succeeds for matching variable identifier (both with and without require_key_binding)
Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($boundPidToken, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid'),
    'Key-bound v2 token decrypts for matching field identifier in default mode'
);
Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($boundPidToken, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_authenticated_encryption' => true,
        'require_varexp' => true,
        'require_key_binding' => true,
    ]),
    'Key-bound v2 token with __varex decrypts when all three strict options are enabled'
);

// Cross-variable swap: token bound to 'pid' MUST FAIL for 'email_id' even in default/migration mode!
$threwSwapMigration = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($boundPidToken, [
        'custom_fields_encryption' => $globalKey,
    ], 'email_id');
} catch (\Exception $e) {
    $threwSwapMigration = true;
}
Assert::assertTrue($threwSwapMigration, 'Cross-variable swap of AAD-bound token is rejected even when require_key_binding is false');

// require_key_binding=true rejects unbound v2 tokens and legacy CBC tokens
$threwUnboundV2 = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($cipherText, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_key_binding' => true,
    ]);
} catch (\Exception $e) {
    $threwUnboundV2 = true;
}
Assert::assertTrue($threwUnboundV2, 'require_key_binding rejects v2 token encrypted without variable identifier AAD');

$threwLegacyWithKeyBinding = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($legacyCipherText, [
        'custom_fields_encryption' => $globalKey,
    ], 'pid', [
        'require_key_binding' => true,
    ]);
} catch (\Exception $e) {
    $threwLegacyWithKeyBinding = true;
}
Assert::assertTrue($threwLegacyWithKeyBinding, 'require_key_binding rejects legacy AES-256-CBC token');

// End-to-end validateJSVarsChat: per-variable strict rules + per-variable legacy compatibility on same chat
\erLhcoreClassModelChatConfig::$mockData['start_chat_data'] = [
    'custom_fields_encryption' => $globalKey,
];
\erLhcoreClassModelChatStartSettings::$mockDepartmentSettings = null;
\erLhAbstractModelChatVariable::$mockList = [
    make_mock_jsvar(['id' => 1, 'js_variable' => 'lhc_var.pid', 'var_name' => 'PID', 'var_identifier' => 'pid', 'type' => 3, 'inv' => 1, 'persistent' => 1, 'require_auth_enc' => 1, 'require_varexp' => 1, 'require_key_binding' => 1]),
    make_mock_jsvar(['id' => 2, 'js_variable' => 'lhc_var.email_id', 'var_name' => 'Email ID', 'var_identifier' => 'email_id', 'type' => 3, 'inv' => 1, 'persistent' => 1, 'require_auth_enc' => 1, 'require_varexp' => 1, 'require_key_binding' => 1]),
    make_mock_jsvar(['id' => 3, 'js_variable' => 'lhc_var.skin_id', 'var_name' => 'Skin ID', 'var_identifier' => 'skin_id', 'type' => 3, 'inv' => 1, 'persistent' => 1, 'require_auth_enc' => 0, 'require_varexp' => 0, 'require_key_binding' => 0]),
];
$chatStrict = make_mock_chat();
\erLhcoreClassChatValidator::validateJSVarsChat($chatStrict, [
    1 => $boundPidToken,
    2 => $boundPidToken, // Swapped pid token into strict email_id -> must be rejected!
    3 => \lhSecurity::encryptLegacy('1', $globalKey), // Legacy CBC for non-strict skin_id -> still works!
], false, false);
Assert::assertSame('11200930', $chatStrict->chat_variables_array['pid'], 'Per-variable strict validateJSVarsChat accepts matching AAD + __varex v2 token for pid');
Assert::assertTrue(!empty($chatStrict->chat_variables_array['pid_secure']), 'Per-variable strict validateJSVarsChat marks pid_secure=true');
Assert::assertFalse(isset($chatStrict->chat_variables_array['email_id']), 'Per-variable strict validateJSVarsChat rejects pid token swapped into email_id');
Assert::assertFalse(isset($chatStrict->chat_variables_array['email_id_secure']), 'Per-variable strict validateJSVarsChat does not set email_id_secure on swapped token');
Assert::assertSame('1', $chatStrict->chat_variables_array['skin_id'], 'Non-strict variable on same chat still accepts legacy AES-256-CBC token');
Assert::assertTrue(!empty($chatStrict->chat_variables_array['skin_id_secure']), 'Non-strict variable on same chat marks skin_id_secure=true');
$futureCipher = \lhSecurity::encrypt('new_player__varex' . (time() + 300), $globalKey);
Assert::assertSame(
    'new_player',
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($futureCipher, ['custom_fields_encryption' => $globalKey]),
    'Valid __varex future token returns value without expiry suffix'
);

$expiredCipher = \lhSecurity::encrypt('new_player__varex' . (time() - 10), $globalKey);
$threwExpired = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig($expiredCipher, ['custom_fields_encryption' => $globalKey]);
} catch (\Exception $e) {
    $threwExpired = true;
    Assert::assertSame('Encrypted value has expired', $e->getMessage(), 'Expired __varex throws clear error');
}
Assert::assertTrue($threwExpired, 'Expired __varex token throws instead of returning empty string with secure=true');

$threwPlaintext = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalFieldWithConfig('daniel.clark.test8877@gmail.com', ['custom_fields_encryption' => $globalKey]);
} catch (\Exception $e) {
    $threwPlaintext = true;
}
Assert::assertTrue($threwPlaintext, 'Plaintext value fails decryption when encryption key is configured');
\erLhcoreClassModelChatConfig::$mockData['start_chat_data'] = ['custom_fields_encryption' => $globalKey];

$depSettingsWithKey = new \erLhcoreClassModelChatStartSettings();
$depSettingsWithKey->data_array = ['custom_fields_encryption' => $depKey];
\erLhcoreClassModelChatStartSettings::$mockDepartmentSettings = $depSettingsWithKey;

$visitorWithDep = (object)['dep_id' => 5];
$depCipher = \lhSecurity::encrypt('clokogml5521', $depKey);
Assert::assertSame(
    'clokogml5521',
    \erLhcoreClassChatValidator::decryptAdditionalField($depCipher, $visitorWithDep),
    'Uses department encryption key when department start settings define one'
);

$depSettingsEmptyKey = new \erLhcoreClassModelChatStartSettings();
$depSettingsEmptyKey->data_array = ['custom_fields_encryption' => ''];
\erLhcoreClassModelChatStartSettings::$mockDepartmentSettings = $depSettingsEmptyKey;

Assert::assertSame(
    '11200930',
    \erLhcoreClassChatValidator::decryptAdditionalField($cipherText, $visitorWithDep),
    'Falls back to global encryption key when department start settings leave key empty'
);

$threwOnDepEmptyKeyPlaintext = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalField('forged_plaintext', $visitorWithDep);
} catch (\Exception $e) {
    $threwOnDepEmptyKeyPlaintext = true;
}
Assert::assertTrue($threwOnDepEmptyKeyPlaintext, 'Rejects plaintext when department key is empty and global key is configured');

\erLhcoreClassModelChatConfig::$mockData['start_chat_data'] = ['custom_fields_encryption' => ''];
$threwWhenBothEmpty = false;
try {
    \erLhcoreClassChatValidator::decryptAdditionalField('forged_plaintext', $visitorWithDep);
} catch (\Exception $e) {
    $threwWhenBothEmpty = true;
}
Assert::assertTrue($threwWhenBothEmpty, 'Fails closed when neither department nor global key is configured');
$untrusted = [
    'username' => 'fake_user',
    'username_secure' => true,
    'email_id_secure' => true,
    'lhc.email_secure' => true,
    'secure' => true,
    'pid' => [
        'key' => 'PID',
        'identifier' => 'pid',
        'value' => '11200930',
        'secure' => true,
        'nested' => [
            'secure' => true,
            'foo_secure' => true,
            'bar' => 'ok',
        ],
    ],
];

$sanitizedNoNick = \erLhcoreClassChatValidator::sanitizeUntrustedOnlineAttr($untrusted, false);
Assert::assertFalse(isset($sanitizedNoNick['username']), 'Strips username when visitor nick is not allowed');
Assert::assertFalse(isset($sanitizedNoNick['username_secure']), 'Strips top-level username_secure');
Assert::assertFalse(isset($sanitizedNoNick['email_id_secure']), 'Strips top-level email_id_secure');
Assert::assertFalse(isset($sanitizedNoNick['lhc.email_secure']), 'Strips top-level lhc.email_secure');
Assert::assertFalse(isset($sanitizedNoNick['secure']), 'Strips top-level secure');
Assert::assertFalse(isset($sanitizedNoNick['pid']['secure']), 'Strips nested secure flag on attribute object');
Assert::assertFalse(isset($sanitizedNoNick['pid']['nested']['secure']), 'Strips deeply nested secure flag');
Assert::assertFalse(isset($sanitizedNoNick['pid']['nested']['foo_secure']), 'Strips deeply nested *_secure flag');
Assert::assertSame('11200930', $sanitizedNoNick['pid']['value'], 'Preserves non-secure attribute value');
Assert::assertSame('ok', $sanitizedNoNick['pid']['nested']['bar'], 'Preserves non-secure nested field');

$sanitizedWithNick = \erLhcoreClassChatValidator::sanitizeUntrustedOnlineAttr($untrusted, true);
Assert::assertSame('fake_user', $sanitizedWithNick['username'], 'Preserves username when visitor nick is allowed');
Assert::assertFalse(isset($sanitizedWithNick['username_secure']), 'Still strips username_secure when nick is allowed');
\erLhcoreClassModelChatConfig::$mockData['start_chat_data'] = ['custom_fields_encryption' => $globalKey];
\erLhcoreClassModelChatStartSettings::$mockDepartmentSettings = null;

\erLhAbstractModelChatVariable::$mockList = [
    make_mock_jsvar(['id' => 1, 'js_variable' => 'lhc_var.login', 'var_name' => 'Login', 'var_identifier' => 'lhc.nick', 'type' => 3, 'inv' => 1, 'persistent' => 1]),
    make_mock_jsvar(['id' => 2, 'js_variable' => 'lhc_var.pid', 'var_name' => 'PID', 'var_identifier' => 'pid', 'type' => 3, 'inv' => 1, 'persistent' => 0]),
    make_mock_jsvar(['id' => 3, 'js_variable' => 'lhc_var.roomName', 'var_name' => 'Room', 'var_identifier' => 'roomName', 'type' => 3, 'inv' => 0, 'persistent' => 1]),
];

// Existing verified chat receives bogus/expired tokens: must NOT overwrite values with error text or strip secure flags
$chatVerified = make_mock_chat([
    'nick' => 'real_player',
    'chat_variables_array' => ['nick_secure' => true, 'pid' => '11200930', 'pid_secure' => true],
    'additional_data_array' => [['identifier' => 'roomName', 'key' => 'Room', 'value' => 'VIP-1', 'secure' => true, 'h' => false]],
]);

\erLhcoreClassChatValidator::validateJSVarsChat($chatVerified, [
    1 => 'plaintext_fake_nick',
    2 => $expiredCipher,
    3 => 'plaintext_fake_room',
], false, false);

Assert::assertSame('real_player', $chatVerified->nick, 'Failed decryption does not overwrite verified chat nick');
Assert::assertTrue($chatVerified->chat_variables_array['nick_secure'], 'Failed decryption does not strip verified nick_secure');
Assert::assertSame('11200930', $chatVerified->chat_variables_array['pid'], 'Expired decryption does not overwrite verified pid with error message');
Assert::assertTrue($chatVerified->chat_variables_array['pid_secure'], 'Expired decryption preserves verified pid_secure');
Assert::assertSame('VIP-1', $chatVerified->additional_data_array[0]['value'], 'Failed decryption does not overwrite visible additional_data with error message');
Assert::assertTrue($chatVerified->additional_data_array[0]['secure'], 'Failed decryption preserves visible additional_data secure flag');

// Non-persistent variable omitted -> must remove BOTH pid AND pid_secure
\erLhcoreClassChatValidator::validateJSVarsChat($chatVerified, [
    1 => \lhSecurity::encrypt('real_player', $globalKey),
], false, false);
Assert::assertFalse(isset($chatVerified->chat_variables_array['pid']), 'Omitted non-persistent pid is removed');
Assert::assertFalse(isset($chatVerified->chat_variables_array['pid_secure']), 'Omitted non-persistent pid_secure is also removed');

// Same value upgraded from unencrypted -> encrypted must update secure flag even though value did not change
$chatUpgrade = make_mock_chat([
    'nick' => 'real_player',
    'chat_variables_array' => ['pid' => '11200930'],
    'additional_data_array' => [['identifier' => 'roomName', 'key' => 'Room', 'value' => 'VIP-1', 'secure' => false, 'h' => false]],
]);

\erLhcoreClassChatValidator::validateJSVarsChat($chatUpgrade, [
    1 => \lhSecurity::encrypt('real_player', $globalKey),
    2 => \lhSecurity::encrypt('11200930', $globalKey),
    3 => \lhSecurity::encrypt('VIP-1', $globalKey),
], false, false);

Assert::assertTrue(!empty($chatUpgrade->chat_variables_array['nick_secure']), 'Upgrades nick_secure=true even when nick string is unchanged');
Assert::assertTrue(!empty($chatUpgrade->chat_variables_array['pid_secure']), 'Upgrades pid_secure=true even when pid string is unchanged');
Assert::assertTrue($chatUpgrade->additional_data_array[0]['secure'], 'Upgrades additional_data secure=true even when value is unchanged');
$visitor = (object)[
    'online_attr_system_array' => [
        'username' => 'clokogml5521',
        'username_secure' => true,
        'pid' => '11200930',
        'pid_secure' => true,
    ],
    'additional_data_array' => [
        ['identifier' => 'roomName', 'key' => 'Room', 'value' => 'VIP-1', 'secure' => true],
    ],
];

$chatFromVisitor = make_mock_chat();
\erLhcoreClassChatValidator::copyVisitorJSVarsToChat($visitor, $chatFromVisitor);

Assert::assertSame('clokogml5521', $chatFromVisitor->nick, 'Copies pre-decrypted username to chat nick without double-decrypting');
Assert::assertTrue(!empty($chatFromVisitor->chat_variables_array['nick_secure']), 'Preserves nick_secure from visitor username_secure');
Assert::assertSame('11200930', $chatFromVisitor->chat_variables_array['pid'], 'Copies pre-decrypted pid without double-decrypting');
Assert::assertTrue(!empty($chatFromVisitor->chat_variables_array['pid_secure']), 'Preserves pid_secure from visitor online_attr_system');
Assert::assertSame('VIP-1', $chatFromVisitor->additional_data_array[0]['value'], 'Copies pre-decrypted additional_data item');
Assert::assertTrue($chatFromVisitor->additional_data_array[0]['secure'], 'Preserves secure flag on copied additional_data item');

// Unverified visitor values (missing *_secure) must NOT be accepted for type=3 variables
$unverifiedVisitor = (object)[
    'online_attr_system_array' => [
        'username' => 'spoofed_user',
        'pid' => '99999999',
    ],
    'additional_data_array' => [
        ['identifier' => 'roomName', 'key' => 'Room', 'value' => 'FakeRoom'],
    ],
];

$chatFromUnverified = make_mock_chat();
\erLhcoreClassChatValidator::copyVisitorJSVarsToChat($unverifiedVisitor, $chatFromUnverified);

Assert::assertSame('Visitor', $chatFromUnverified->nick, 'Rejects unverified visitor username for type=3 lhc.nick');
Assert::assertFalse(isset($chatFromUnverified->chat_variables_array['nick_secure']), 'Does not set nick_secure for unverified visitor username');
Assert::assertFalse(isset($chatFromUnverified->chat_variables_array['pid']), 'Rejects unverified visitor pid for type=3 variable');
Assert::assertFalse(isset($chatFromUnverified->chat_variables_array['pid_secure']), 'Does not set pid_secure for unverified visitor pid');
Assert::assertSame([], $chatFromUnverified->additional_data_array, 'Rejects unverified visitor additional_data for type=3 variable');

    }
}
