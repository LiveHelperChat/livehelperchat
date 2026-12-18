<?php

namespace Tests\Unit;

/**
 * Hardening added after reviewing attack traffic (loose hash comparisons, visitor ID validation,
 * autologin secrets, non interactive login guard).
 */
class SecurityHardeningTest extends LegacyTestCase
{
    public function test_safe_hash_equals_rejects_type_juggling()
    {
        $this->assertTrue(\erLhcoreClassChat::safeHashEquals('abc123', 'abc123'));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc123', 'abc124'));

        // Magic hashes. Loose comparison treats both as 0
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('0e462097431906509019562988736854', '0'));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('0e462097431906509019562988736854', '0e830400451993494058024219903391'));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('1000', '1e3'));

        // Non scalar and empty values
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc', ['abc']));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc', null));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('abc', true));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals('', ''));
        $this->assertFalse(\erLhcoreClassChat::safeHashEquals(null, ''));
    }

    public function test_visitor_id_validation()
    {
        $this->assertTrue(\erLhcoreClassModelChatOnlineUser::isValidVid(bin2hex(random_bytes(16))));
        $this->assertTrue(\erLhcoreClassModelChatOnlineUser::isValidVid('abc-DEF_123.x'));

        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid('"><svg onload=fetch(\'/index.php/aimcp/key\')>'));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid(''));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid(str_repeat('a', 51)));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::isValidVid(['abc']));
    }

    /**
     * widgetrestapi/getinvitation used `$onlineUser->vid != $payload['vid']` after fetching by numeric
     * `vid_id`. Payload `{"vid_id":206236352,"vid":true}` matched any visitor and returned its
     * invitation message, returning visitor nick and pending chat id + hash.
     */
    public function test_online_visitor_vid_match_rejects_type_juggling()
    {
        $vid = bin2hex(random_bytes(16));
        $onlineUser = new \erLhcoreClassModelChatOnlineUser();
        $onlineUser->vid = $vid;

        $this->assertTrue($onlineUser->matchesVid($vid));

        $this->assertFalse($onlineUser->matchesVid(true));
        $this->assertFalse($onlineUser->matchesVid(1));
        $this->assertFalse($onlineUser->matchesVid(0));
        $this->assertFalse($onlineUser->matchesVid('1'));
        $this->assertFalse($onlineUser->matchesVid(null));
        $this->assertFalse($onlineUser->matchesVid(''));
        $this->assertFalse($onlineUser->matchesVid([$vid]));
        $this->assertFalse($onlineUser->matchesVid(strtoupper($vid)));
        $this->assertFalse($onlineUser->matchesVid(substr($vid, 0, 31)));

        // Numeric looking vid must not match by numeric comparison
        $onlineUser->vid = '1000';
        $this->assertFalse($onlineUser->matchesVid('1e3'));

        // Record without vid never matches
        $onlineUser->vid = '';
        $this->assertFalse($onlineUser->matchesVid(''));
        $this->assertFalse($onlineUser->matchesVid(true));
    }

    public function test_fetch_by_vid_for_widget_requires_valid_vid()
    {
        // Rejected before any lookup, so no database is needed
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::fetchByVidForWidget(true, 206236352));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::fetchByVidForWidget(null, 206236352));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::fetchByVidForWidget('', '206236352'));
        $this->assertFalse(\erLhcoreClassModelChatOnlineUser::fetchByVidForWidget(['x'], 1));
    }

    /**
     * Embed option do_not_track_url: with `dnt=1` the visited page must not be taken from `l`/`r`
     * or from the HTTP Referer/Origin fallback (casino lobby URLs carried login tokens).
     */
    public function test_do_not_track_url_keeps_page_address_only()
    {
        $backupGet = $_GET;
        $backupPost = $_POST;
        $backupServer = $_SERVER;

        try {
            \erLhcoreClassChatValidator::setDoNotTrackUrl(null);
            $_GET = $_POST = [];
            $_SERVER['HTTP_REFERER'] = 'https://cdk.example.com/lobby/?login=jwf4115&token=59F34085';
            $_SERVER['HTTP_ORIGIN'] = 'https://cdk.example.com';

            // Tracking allowed: referer is used as before
            $this->assertFalse(\erLhcoreClassChatValidator::isDoNotTrackUrl());
            $this->assertSame('//cdk.example.com/lobby/?login=jwf4115&token=59F34085', \erLhcoreClassModelChatOnlineUser::getReferer());

            // Widget argument: page address only, query string dropped
            $_GET['dnt'] = '1';
            $this->assertTrue(\erLhcoreClassChatValidator::isDoNotTrackUrl());
            $this->assertSame('//cdk.example.com/lobby/', \erLhcoreClassModelChatOnlineUser::getReferer());

            // Origin fallback has no query string anyway
            unset($_SERVER['HTTP_REFERER']);
            $this->assertSame('//cdk.example.com', \erLhcoreClassModelChatOnlineUser::getReferer());

            // Hash, ;path parameters and URL-encoded separators are dropped too
            $this->assertSame('//pos.example.com/GSP-POS/deposit', \erLhcoreClassChatValidator::trackedUrl('//pos.example.com/GSP-POS/deposit?authToken=RS1-abc&dt=false'));
            $this->assertSame('//www.example.com/update-password', \erLhcoreClassChatValidator::trackedUrl('//www.example.com/update-password#key=secret'));
            $this->assertSame('//www.example.com/app', \erLhcoreClassChatValidator::trackedUrl('//www.example.com/app;jsessionid=ABC?x=1'));
            $this->assertSame('//www.example.com/app', \erLhcoreClassChatValidator::trackedUrl('//www.example.com/app%3FauthToken%3Dabc'));
            $this->assertSame('', \erLhcoreClassChatValidator::trackedUrl('javascript:alert(1)?x'));

            $_GET = ['dnt' => 'true'];
            $this->assertTrue(\erLhcoreClassChatValidator::isDoNotTrackUrl());

            $_GET = [];
            $_POST = ['dnt' => 1];
            $this->assertTrue(\erLhcoreClassChatValidator::isDoNotTrackUrl());

            // Only explicit true values count
            $_POST = ['dnt' => '0'];
            $this->assertFalse(\erLhcoreClassChatValidator::isDoNotTrackUrl());
            $_POST = ['dnt' => ['1']];
            $this->assertFalse(\erLhcoreClassChatValidator::isDoNotTrackUrl());

            // JSON payload endpoints (submitonline/submitoffline) set it explicitly
            $_POST = [];
            \erLhcoreClassChatValidator::setDoNotTrackUrl(true);
            $this->assertTrue(\erLhcoreClassChatValidator::isDoNotTrackUrl());
            $_SERVER['HTTP_REFERER'] = 'https://cdk.example.com/lobby/?login=jwf4115&token=59F34085';
            $this->assertSame('//cdk.example.com/lobby/', \erLhcoreClassModelChatOnlineUser::getReferer());

            // JS error reports: URLs inside message / stack keep the page address only
            $this->assertSame(
                'TypeError at https://www.example.com/lobby/:12 "//pos.example.com/deposit" end',
                \erLhcoreClassChatValidator::trackedUrlsInText('TypeError at https://www.example.com/lobby/?login=jwf4115&token=59F3:12 "//pos.example.com/deposit?authToken=RS1-abc" end')
            );

            // Without do_not_track_url the full URL is kept
            \erLhcoreClassChatValidator::setDoNotTrackUrl(false);
            $this->assertSame('at https://www.example.com/?token=1', \erLhcoreClassChatValidator::trackedUrlsInText('at https://www.example.com/?token=1'));
            $this->assertSame('//pos.example.com/deposit?authToken=abc', \erLhcoreClassChatValidator::trackedUrl('//pos.example.com/deposit?authToken=abc'));
        } finally {
            \erLhcoreClassChatValidator::setDoNotTrackUrl(null);
            $_GET = $backupGet;
            $_POST = $backupPost;
            $_SERVER = $backupServer;
        }
    }

    public function test_autologin_secret_validation()
    {
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid('please_change_me'));
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid(''));
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid(null));
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid('short'));

        // Existing installations with 10+ characters secret keep working
        $this->assertTrue(\erLhcoreClassUserUtils::isAutologinSecretValid('0123456789'));

        // New secrets have to be at least 32 characters
        $this->assertFalse(\erLhcoreClassUserUtils::isAutologinSecretValid('0123456789', true));
        $this->assertTrue(\erLhcoreClassUserUtils::isAutologinSecretValid(bin2hex(random_bytes(16)), true));
    }

    public function test_non_interactive_login_rejects_invalid_input()
    {
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive('', '', 'TEST'));
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive(['admin'], 'x', 'TEST'));
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive('admin', ['x'], 'TEST'));
        $this->assertFalse(\erLhcoreClassUserUtils::authenticateNonInteractive(null, null, 'TEST'));
    }

    /**
     * Paid chat used `$hashVerify == $params['uparams']['pvhash']` with `pvhash` from JSON payload
     * (widgetrestapi/onlinesettings, widgetrestapi/submitonline). Payload `{"phash":"x","pvhash":true}`
     * passed the signature check and for existing paid chat returned its chat id + hash.
     */
    public function test_paid_chat_signature_rejects_type_juggling()
    {
        $config = \erLhcoreClassModelChatConfig::fetch('paidchat_data');
        $originalValue = $config->value;

        try {
            // In memory only, the stored configuration is not changed
            $secret = 'paid_chat_test_secret';
            $config->value = serialize(array('paidchat_enabled' => 1, 'paidchat_secret_hash' => $secret));
            unset($config->data);

            $phash = 'paid_' . bin2hex(random_bytes(16));
            $validPvhash = sha1($secret . sha1($secret . $phash));

            $call = function ($uparams) {
                return \erLhcoreClassChatPaid::paidChatWorkflow(array('uparams' => $uparams, 'mode' => 'chat', 'output' => 'json'));
            };

            // Valid signature for not yet stored paid chat
            $this->assertSame(array('need_store' => true, 'hash' => $phash), $call(array('phash' => $phash, 'pvhash' => $validPvhash)));

            foreach (array(true, 1, 0, '0', '1', '', null, array($validPvhash), strtoupper($validPvhash)) as $pvhash) {
                $result = $call(array('phash' => $phash, 'pvhash' => $pvhash));
                $this->assertTrue(isset($result['error']), 'pvhash ' . var_export($pvhash, true) . ' must be rejected');
                $this->assertArrayNotHasKey('hash', $result);
            }

            // Non string phash
            $result = $call(array('phash' => array($phash), 'pvhash' => true));
            $this->assertTrue(isset($result['error']));
            $result = $call(array('phash' => true, 'pvhash' => sha1($secret . sha1($secret . '1'))));
            $this->assertTrue(isset($result['error']));
        } finally {
            $config->value = $originalValue;
            unset($config->data);
        }
    }
}
