<?php

namespace Tests\Unit;

/**
 * erLhcoreClassIPDetect::isPublicIP() guards server side requests (SSRF) to user influenced URLs
 * (incoming webhook attachments, bot REST API calls, external image zoom).
 */
class PublicIpValidationTest extends LegacyTestCase
{
    public function test_public_addresses_are_allowed()
    {
        foreach (['8.8.8.8', '1.1.1.1', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(\erLhcoreClassIPDetect::isPublicIP($ip), $ip . ' should be public');
        }
    }

    public function test_internal_and_special_addresses_are_blocked()
    {
        $blocked = [
            '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '0.0.0.0',
            '169.254.169.254',  // AWS/GCP/Azure metadata
            '100.100.100.200',  // Alibaba Cloud metadata (100.64.0.0/10)
            '100.64.0.1',       // CGNAT
            '192.0.0.192',      // Oracle Cloud legacy metadata
            '198.18.0.1', '224.0.0.1', '255.255.255.255',
            '::1', 'fe80::1', 'fd00:ec2::254', '::ffff:127.0.0.1', '64:ff9b::7f00:1',
            'not-an-ip', '',
        ];
        foreach ($blocked as $ip) {
            $this->assertFalse(\erLhcoreClassIPDetect::isPublicIP($ip), $ip . ' should be blocked');
        }
    }
}
