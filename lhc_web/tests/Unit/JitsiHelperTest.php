<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class JitsiHelperTest extends TestCase
{
    private function base64UrlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder !== 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'));
    }

    public function test_domain_normalization_and_xss_injection_protection(): void
    {
        $this->assertSame('meet.jit.si', \erLhcoreClassJitsi::normalizeDomain('meet.jit.si'), 'Plain domain passes');
        $this->assertSame('meet.jit.si', \erLhcoreClassJitsi::normalizeDomain('https://Meet.Jit.Si/some/room'), 'URL scheme, casing, and path normalized');
        $this->assertSame('jitsi.example.com:8443', \erLhcoreClassJitsi::normalizeDomain('http://jitsi.example.com:8443/'), 'Domain with valid port passes');
        $this->assertSame('', \erLhcoreClassJitsi::normalizeDomain(''), 'Empty domain rejected');
        $this->assertSame('', \erLhcoreClassJitsi::normalizeDomain('meet.jit.si:99999'), 'Out-of-range port rejected');
        $this->assertSame('', \erLhcoreClassJitsi::normalizeDomain('meet.jit.si"><script>alert(1)</script>'), 'XSS payload in domain rejected');
        $this->assertSame('', \erLhcoreClassJitsi::normalizeDomain('user@meet.jit.si'), 'Userinfo in domain rejected');
        $this->assertSame('', \erLhcoreClassJitsi::normalizeDomain('meet.jit.si?foo=1'), 'Query string in domain rejected');
        $this->assertSame('', \erLhcoreClassJitsi::normalizeDomain('meet jit.si'), 'Whitespace in domain rejected');
    }

    public function test_room_generation_jaas_prefixing_and_external_api_urls(): void
    {
        $room1 = \erLhcoreClassJitsi::generateRoomName(42, 'lhc_!@#');
        $room2 = \erLhcoreClassJitsi::generateRoomName(42, 'lhc_!@#');
        $this->assertTrue((bool)preg_match('/^lhc_42_[a-f0-9]{16}$/', $room1), 'Generated room matches sanitized prefix + chatId + 16 hex chars');
        $this->assertNotSame($room1, $room2, 'Consecutive room names are cryptographically distinct');

        $stdConfig = array_merge(\erLhcoreClassJitsi::getDefaultConfig(), [
            'enabled' => true,
            'domain' => 'jitsi.example.org',
            'jwt_mode' => \erLhcoreClassJitsi::JWT_MODE_NONE,
        ]);
        $this->assertSame($room1, \erLhcoreClassJitsi::getFullRoomName($room1, $stdConfig), 'Standard mode keeps room name unprefixed');
        $this->assertSame('https://jitsi.example.org/external_api.js', \erLhcoreClassJitsi::getExternalApiUrl($stdConfig), 'Standard External API URL');
        $this->assertSame('https://jitsi.example.org/' . $room1, \erLhcoreClassJitsi::getDirectRoomUrl($room1, $stdConfig), 'Standard direct room URL');

        $jaasConfig = array_merge(\erLhcoreClassJitsi::getDefaultConfig(), [
            'enabled' => true,
            'domain' => '8x8.vc',
            'jwt_mode' => \erLhcoreClassJitsi::JWT_MODE_JAAS_RS256,
            'jaas_app_id' => 'vpaas-magic-cookie-abc123',
        ]);
        $this->assertSame('vpaas-magic-cookie-abc123/' . $room1, \erLhcoreClassJitsi::getFullRoomName($room1, $jaasConfig), 'JaaS mode prefixes room with tenant app ID');
        $this->assertSame('https://8x8.vc/vpaas-magic-cookie-abc123/external_api.js', \erLhcoreClassJitsi::getExternalApiUrl($jaasConfig), 'JaaS External API URL');
    }

    public function test_jwt_generation_and_cryptographic_signature_verification(): void
    {
        $room1 = \erLhcoreClassJitsi::generateRoomName(42, 'lhc_');
        $stdConfig = array_merge(\erLhcoreClassJitsi::getDefaultConfig(), [
            'enabled' => true,
            'domain' => 'jitsi.example.org',
            'jwt_mode' => \erLhcoreClassJitsi::JWT_MODE_NONE,
        ]);
        $this->assertNull(\erLhcoreClassJitsi::generateJwt($stdConfig, $room1, ['id' => '1', 'name' => 'Alice'], true), 'JWT mode none returns null');

        // HS256 (self-hosted Jitsi Prosody)
        $hsConfig = array_merge(\erLhcoreClassJitsi::getDefaultConfig(), [
            'enabled' => true,
            'domain' => 'jitsi.internal.local',
            'jwt_mode' => \erLhcoreClassJitsi::JWT_MODE_HS256,
            'jwt_ttl' => 1800,
            'jwt_app_id' => 'my_lhc_app',
            'jwt_app_secret' => 'super_secret_key_12345',
        ]);
        $fixedNow = 1764148800;
        $hsToken = \erLhcoreClassJitsi::generateJwt($hsConfig, 'room_test_1', ['id' => 'op_7', 'name' => 'Agent Jane', 'email' => 'jane@example.com'], true, $fixedNow);
        $hsParts = explode('.', (string)$hsToken);
        $this->assertCount(3, $hsParts, 'HS256 JWT has 3 segments');
        $hsHeader = json_decode($this->base64UrlDecode($hsParts[0]), true);
        $hsPayload = json_decode($this->base64UrlDecode($hsParts[1]), true);
        $hsExpectedSig = \erLhcoreClassJitsi::base64UrlEncode(hash_hmac('sha256', $hsParts[0] . '.' . $hsParts[1], 'super_secret_key_12345', true));
        $this->assertSame('HS256', $hsHeader['alg'] ?? '', 'HS256 header alg');
        $this->assertSame('my_lhc_app', $hsPayload['iss'] ?? '', 'HS256 payload iss');
        $this->assertSame('jitsi.internal.local', $hsPayload['sub'] ?? '', 'HS256 payload sub');
        $this->assertSame('room_test_1', $hsPayload['room'] ?? '', 'HS256 payload room');
        $this->assertSame(true, $hsPayload['moderator'] ?? false, 'HS256 operator moderator flag');
        $this->assertSame($fixedNow + 1800, $hsPayload['exp'] ?? 0, 'HS256 payload exp');
        $this->assertSame('Agent Jane', $hsPayload['context']['user']['name'] ?? '', 'HS256 payload user name');
        $this->assertTrue(hash_equals($hsExpectedSig, $hsParts[2]), 'HS256 signature verifies');

        // RS256 (8x8 JaaS) with ephemeral test RSA keypair
        $rsaResource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($rsaResource, $rsaPrivatePem);
        $rsaDetails = openssl_pkey_get_details($rsaResource);
        $rsaPublicPem = $rsaDetails['key'];

        $jaasJwtConfig = array_merge(\erLhcoreClassJitsi::getDefaultConfig(), [
            'enabled' => true,
            'domain' => '8x8.vc',
            'jwt_mode' => \erLhcoreClassJitsi::JWT_MODE_JAAS_RS256,
            'jaas_app_id' => 'vpaas-magic-cookie-abc123',
            'jaas_kid' => 'vpaas-magic-cookie-abc123/key-99',
            'jaas_private_key' => $rsaPrivatePem,
            'jwt_ttl' => 3600,
        ]);
        $rsToken = \erLhcoreClassJitsi::generateJwt($jaasJwtConfig, 'room_jaas_1', ['id' => 'vi_10', 'name' => 'Visitor Bob'], false, $fixedNow);
        $rsParts = explode('.', (string)$rsToken);
        $this->assertCount(3, $rsParts, 'JaaS RS256 JWT has 3 segments');
        $rsHeader = json_decode($this->base64UrlDecode($rsParts[0]), true);
        $rsPayload = json_decode($this->base64UrlDecode($rsParts[1]), true);
        $this->assertSame('RS256', $rsHeader['alg'] ?? '', 'JaaS header alg');
        $this->assertSame('vpaas-magic-cookie-abc123/key-99', $rsHeader['kid'] ?? '', 'JaaS header kid');
        $this->assertSame('jitsi', $rsPayload['aud'] ?? '', 'JaaS payload aud');
        $this->assertSame('chat', $rsPayload['iss'] ?? '', 'JaaS payload iss');
        $this->assertSame('vpaas-magic-cookie-abc123', $rsPayload['sub'] ?? '', 'JaaS payload sub');
        $this->assertSame(false, $rsPayload['context']['user']['moderator'] ?? true, 'JaaS visitor moderator is false');
        $rsVerify = openssl_verify($rsParts[0] . '.' . $rsParts[1], $this->base64UrlDecode($rsParts[2]), $rsaPublicPem, OPENSSL_ALGO_SHA256);
        $this->assertSame(1, $rsVerify, 'JaaS RS256 signature cryptographically verifies');
    }

    public function test_client_config_overwrite_options_and_display_modes(): void
    {
        $opVideoClientCfg = \erLhcoreClassJitsi::buildClientConfig([
            'video_enabled' => true,
            'screenshare_enabled' => true,
            'skip_prejoin' => true,
            'disable_deep_linking' => true,
        ], 'video', true);
        $this->assertSame(false, $opVideoClientCfg['configOverwrite']['startAudioOnly'], 'Operator video mode does not force audio only');
        $this->assertSame(false, $opVideoClientCfg['configOverwrite']['startWithVideoMuted'], 'Operator video mode starts with video unmuted');
        $this->assertSame(false, $opVideoClientCfg['configOverwrite']['disableInitialGUM'], 'Initial getUserMedia is not deferred');
        $this->assertSame(false, $opVideoClientCfg['configOverwrite']['startSilent'], 'startSilent is disabled');
        $this->assertSame(false, $opVideoClientCfg['configOverwrite']['prejoinPageEnabled'], 'skip_prejoin disables prejoin');
        $this->assertSame(true, $opVideoClientCfg['configOverwrite']['disableDeepLinking'], 'disable_deep_linking propagated');
        $this->assertContains('camera', $opVideoClientCfg['configOverwrite']['toolbarButtons'], 'Operator video mode includes camera button');
        $this->assertContains('desktop', $opVideoClientCfg['configOverwrite']['toolbarButtons'], 'Screenshare enabled includes desktop button');
        $this->assertContains('settings', $opVideoClientCfg['configOverwrite']['toolbarButtons'], 'Operator keeps settings button');

        $visitorVideoClientCfg = \erLhcoreClassJitsi::buildClientConfig([
            'video_enabled' => true,
            'screenshare_enabled' => true,
            'skip_prejoin' => true,
            'disable_deep_linking' => true,
        ], 'video', false);
        $this->assertNotContains('settings', $visitorVideoClientCfg['configOverwrite']['toolbarButtons'], 'Visitor toolbar hides settings button');
        $this->assertNotContains('raisehand', $visitorVideoClientCfg['configOverwrite']['toolbarButtons'], 'Visitor toolbar hides raisehand button');
        $this->assertContains('microphone', $visitorVideoClientCfg['configOverwrite']['toolbarButtons'], 'Visitor toolbar keeps microphone');
        $this->assertContains('camera', $visitorVideoClientCfg['configOverwrite']['toolbarButtons'], 'Visitor video toolbar keeps camera');
        $this->assertNotContains('hangup', $visitorVideoClientCfg['configOverwrite']['toolbarButtons'], 'Visitor toolbar hides Jitsi hangup button by default');
        $this->assertNotContains('hangup', $opVideoClientCfg['configOverwrite']['toolbarButtons'], 'Operator toolbar hides Jitsi hangup button by default');
        $this->assertSame(['devices'], $visitorVideoClientCfg['interfaceConfigOverwrite']['SETTINGS_SECTIONS'], 'Visitor settings sections restricted to devices only');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['disableProfile'], 'Visitor profile editing disabled');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['disableShortcuts'], 'Visitor keyboard shortcuts disabled');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['disableRemoteMute'], 'Visitor cannot remote mute operator');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['remoteVideoMenu']['disableGrantModerator'], 'Visitor cannot grant moderator');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['participantsPane']['hideModeratorSettingsTab'], 'Visitor moderator settings tab hidden');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['hideConferenceSubject'], 'Conference title hidden by default');
        $this->assertFalse(isset($visitorVideoClientCfg['configOverwrite']['hideConferenceTimer']), 'Jitsi timer not hidden by default');
        $this->assertSame(false, $visitorVideoClientCfg['interfaceConfigOverwrite']['SHOW_JITSI_WATERMARK'], 'Jitsi watermark hidden by default');
        $this->assertSame(false, $visitorVideoClientCfg['interfaceConfigOverwrite']['SHOW_BRAND_WATERMARK'], 'Brand watermark hidden by default');
        $this->assertSame('', $visitorVideoClientCfg['configOverwrite']['defaultLogoUrl'], 'Default logo URL cleared when hiding Jitsi logo');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['gravatar']['disabled'], 'Gravatar disabled by default');
        $this->assertSame(true, $visitorVideoClientCfg['configOverwrite']['disableThirdPartyRequests'], 'Third-party avatar requests disabled by default');
        $this->assertSame(true, \erLhcoreClassJitsi::shouldHideProfilePic(\erLhcoreClassJitsi::getDefaultConfig(), true), 'Operator profile pic hidden by default');
        $this->assertSame(true, \erLhcoreClassJitsi::shouldHideProfilePic(\erLhcoreClassJitsi::getDefaultConfig(), false), 'Visitor profile pic hidden by default');

        $audioClientCfg = \erLhcoreClassJitsi::buildClientConfig([
            'video_enabled' => false,
            'screenshare_enabled' => false,
            'skip_prejoin' => false,
            'disable_deep_linking' => false,
        ], 'video', false);
        $this->assertSame(true, $audioClientCfg['configOverwrite']['startAudioOnly'], 'Disabling video coerces video request to audio-only');
        $this->assertSame(true, $audioClientCfg['configOverwrite']['startWithVideoMuted'], 'Audio-only mutes video');
        $this->assertSame(true, $audioClientCfg['configOverwrite']['prejoinPageEnabled'], 'Prejoin enabled when skip_prejoin is false');
        $this->assertNotContains('camera', $audioClientCfg['configOverwrite']['toolbarButtons'], 'Audio-only hides camera button');
        $this->assertNotContains('desktop', $audioClientCfg['configOverwrite']['toolbarButtons'], 'Screenshare disabled hides desktop button');

        $customRoleCfg = array_merge(\erLhcoreClassJitsi::getDefaultConfig(), [
            'video_enabled' => true,
            'screenshare_enabled' => true,
            'operator_options' => array_merge(\erLhcoreClassJitsi::getDefaultRoleOptions(true), [
                'toolbar_buttons' => ['microphone', 'camera', 'recording', 'hangup'],
                'settings_sections' => ['devices', 'moderator'],
                'start_with_audio_muted' => true,
                'hide_jitsi_hangup' => false,
                'custom_config_json' => '{"hideConferenceSubject": true}',
            ]),
            'visitor_options' => array_merge(\erLhcoreClassJitsi::getDefaultRoleOptions(false), [
                'toolbar_buttons' => ['microphone', 'chat', 'hangup'],
                'settings_sections' => [],
                'skip_prejoin' => false,
                'start_with_video_muted' => true,
                'disable_reactions' => false,
                'hide_jitsi_hangup' => false,
                'custom_config_json' => '{"hideConferenceTimer": true}',
            ]),
        ]);
        $customOp = \erLhcoreClassJitsi::buildClientConfig($customRoleCfg, 'video', true);
        $customVi = \erLhcoreClassJitsi::buildClientConfig($customRoleCfg, 'video', false);
        $this->assertSame(['microphone', 'camera', 'recording', 'hangup'], $customOp['configOverwrite']['toolbarButtons'], 'Operator custom toolbar buttons respected');
        $this->assertSame(['devices', 'moderator'], $customOp['interfaceConfigOverwrite']['SETTINGS_SECTIONS'], 'Operator custom settings sections respected');
        $this->assertSame(true, $customOp['configOverwrite']['startWithAudioMuted'], 'Operator start_with_audio_muted respected');
        $this->assertSame(true, $customOp['configOverwrite']['hideConferenceSubject'], 'Operator custom_config_json merged');
        $this->assertSame(['microphone', 'chat', 'hangup'], $customVi['configOverwrite']['toolbarButtons'], 'Visitor custom toolbar buttons respected');
        $this->assertSame([], $customVi['interfaceConfigOverwrite']['SETTINGS_SECTIONS'], 'Visitor empty settings sections respected');
        $this->assertSame(true, $customVi['configOverwrite']['prejoinPageEnabled'], 'Visitor per-role skip_prejoin=false enables prejoin');
        $this->assertSame(true, $customVi['configOverwrite']['startWithVideoMuted'], 'Visitor start_with_video_muted respected');
        $this->assertFalse(isset($customVi['configOverwrite']['disableReactions']), 'Visitor disable_reactions=false does not disable reactions');
        $this->assertSame(true, $customVi['configOverwrite']['hideConferenceTimer'], 'Visitor custom_config_json merged');

        $defaultCfg = \erLhcoreClassJitsi::getDefaultConfig();
        $this->assertSame('popup', $defaultCfg['visitor_call_mode'], 'Default visitor call mode is popup');
        $this->assertSame(220, $defaultCfg['widget_audio_height'], 'Default docked voice panel height is 220');
        $this->assertSame(680, $defaultCfg['widget_video_width'], 'Default video desktop expand width is 680');
        $this->assertSame(620, $defaultCfg['widget_video_height'], 'Default video desktop expand height is 620');

        $this->assertFalse(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'popup']), 'audio'), 'Popup mode does not embed audio');
        $this->assertFalse(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'popup']), 'video'), 'Popup mode does not embed video');
        $this->assertTrue(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'widget_audio', 'video_enabled' => true]), 'audio'), 'widget_audio embeds audio calls');
        $this->assertFalse(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'widget_audio', 'video_enabled' => true]), 'video'), 'widget_audio keeps video calls in popup');
        $this->assertTrue(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'widget_audio', 'video_enabled' => false]), 'video'), 'widget_audio embeds coerced audio call when global video is disabled');
        $this->assertTrue(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'widget', 'video_enabled' => true]), 'audio'), 'widget mode embeds audio calls');
        $this->assertTrue(\erLhcoreClassJitsi::shouldUseWidgetForVisitor(array_merge($defaultCfg, ['visitor_call_mode' => 'widget', 'video_enabled' => true]), 'video'), 'widget mode embeds video calls');

        $this->assertTrue($defaultCfg['widget_audio_minimal'], 'Minimalistic in-card voice UI enabled by default');
        $this->assertFalse(\erLhcoreClassJitsi::shouldUseMinimalWidgetAudio(array_merge($defaultCfg, ['visitor_call_mode' => 'popup']), 'audio'), 'Popup mode does not use minimal in-card audio');
        $this->assertTrue(\erLhcoreClassJitsi::shouldUseMinimalWidgetAudio(array_merge($defaultCfg, ['visitor_call_mode' => 'widget_audio', 'widget_audio_minimal' => true]), 'audio'), 'widget_audio uses minimal in-card UI for voice calls');
        $this->assertFalse(\erLhcoreClassJitsi::shouldUseMinimalWidgetAudio(array_merge($defaultCfg, ['visitor_call_mode' => 'widget_audio', 'widget_audio_minimal' => false]), 'audio'), 'Disabling widget_audio_minimal falls back to docked panel');
        $this->assertFalse(\erLhcoreClassJitsi::shouldUseMinimalWidgetAudio(array_merge($defaultCfg, ['visitor_call_mode' => 'widget', 'widget_audio_minimal' => true, 'video_enabled' => true]), 'video'), 'Video calls never use headless minimal audio mode');
    }

    public function test_call_state_machine_transitions(): void
    {
        $baseMeta = [
            'room' => 'lhc_10_abc',
            'mode' => 'video',
            'status' => \erLhcoreClassJitsi::STATUS_INVITED,
            'op_joined' => false,
            'vi_joined' => false,
            'invited_at' => 1000,
        ];

        $t1 = \erLhcoreClassJitsi::applyStateTransition($baseMeta, 'accept', 'visitor', 1010);
        $this->assertNull($t1['error'], 'Visitor accept succeeds');
        $this->assertTrue($t1['changed'], 'Visitor accept marks changed');
        $this->assertSame('accepted', $t1['meta']['status'], 'Status becomes accepted');
        $this->assertSame(1010, $t1['meta']['accepted_at'], 'accepted_at recorded');
        $this->assertSame('accepted:0:0', \erLhcoreClassJitsi::getStateKey($t1['meta']), 'State key reflects accepted waiting for operator');
        $this->assertFalse(\erLhcoreClassJitsi::canVisitorJoinRoom($t1['meta']), 'Visitor cannot enter Jitsi room before operator joins');

        $blockedJoin = \erLhcoreClassJitsi::applyStateTransition($t1['meta'], 'joined', 'visitor', 1012);
        $this->assertNotNull($blockedJoin['error'], 'Visitor joined transition rejected before operator joins');
        $this->assertFalse($blockedJoin['meta']['vi_joined'], 'vi_joined stays false when blocked');

        $t2 = \erLhcoreClassJitsi::applyStateTransition($t1['meta'], 'joined', 'operator', 1015);
        $this->assertNull($t2['error'], 'Operator joined transition succeeds');
        $this->assertTrue($t2['meta']['op_joined'], 'Operator joined flag set');
        $this->assertSame(1015, $t2['meta']['started_at'], 'started_at recorded on first join');
        $this->assertSame('accepted:1:0', \erLhcoreClassJitsi::getStateKey($t2['meta']), 'State key reflects operator joined');
        $this->assertTrue(\erLhcoreClassJitsi::canVisitorJoinRoom($t2['meta']), 'Visitor can enter Jitsi room once operator has joined');

        $t3 = \erLhcoreClassJitsi::applyStateTransition($t2['meta'], 'joined', 'visitor', 1020);
        $this->assertNull($t3['error'], 'Visitor joined transition succeeds after operator joined');
        $this->assertTrue($t3['meta']['vi_joined'], 'Visitor joined flag set');
        $this->assertSame(1015, $t3['meta']['started_at'], 'started_at stays at initial join time');

        $t4 = \erLhcoreClassJitsi::applyStateTransition($t3['meta'], 'left', 'visitor', 1100);
        $this->assertSame('accepted', $t4['meta']['status'], 'Call stays accepted while operator is still in room');
        $this->assertFalse($t4['meta']['vi_joined'], 'Visitor joined cleared');

        $t5 = \erLhcoreClassJitsi::applyStateTransition($t4['meta'], 'left', 'operator', 1135);
        $this->assertSame('ended', $t5['meta']['status'], 'Call ends when last participant leaves');
        $this->assertSame(1135, $t5['meta']['ended_at'], 'ended_at recorded');
        $this->assertSame('operator', $t5['meta']['ended_by'], 'ended_by recorded');
        $this->assertSame(120, \erLhcoreClassJitsi::getDurationSeconds($t5['meta']), 'Duration computed accurately (1135 - 1015 = 120s)');
        $this->assertFalse(\erLhcoreClassJitsi::canVisitorJoinRoom($t5['meta']), 'Visitor cannot join an ended call');

        // Deny path + terminal state guard
        $d1 = \erLhcoreClassJitsi::applyStateTransition($baseMeta, 'deny', 'visitor', 1005);
        $this->assertSame('denied', $d1['meta']['status'], 'Visitor deny sets denied');
        $this->assertSame('visitor', $d1['meta']['ended_by'], 'Deny records visitor as ended_by');

        $d2 = \erLhcoreClassJitsi::applyStateTransition($d1['meta'], 'accept', 'visitor', 1008);
        $this->assertNotNull($d2['error'], 'Cannot accept after deny');
        $this->assertSame('denied', $d2['meta']['status'], 'Status remains denied');

        // Cancel path + terminal state guard
        $c1 = \erLhcoreClassJitsi::applyStateTransition($baseMeta, 'cancel', 'operator', 1006);
        $this->assertSame('canceled', $c1['meta']['status'], 'Operator cancel sets canceled');
        $c2 = \erLhcoreClassJitsi::applyStateTransition($c1['meta'], 'accept', 'visitor', 1009);
        $this->assertNotNull($c2['error'], 'Visitor cannot accept canceled invitation');

        // Authorization guard: operator cannot accept or deny
        $badOp = \erLhcoreClassJitsi::applyStateTransition($baseMeta, 'accept', 'operator', 1007);
        $this->assertNotNull($badOp['error'], 'Operator cannot trigger accept event');
    }
}
