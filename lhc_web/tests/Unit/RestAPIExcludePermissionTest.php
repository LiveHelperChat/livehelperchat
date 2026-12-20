<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * REST API permission checks must honour `ex_perm` (exclude permission) entries
 * exactly like erLhcoreClassUser::hasAccessTo does for the web back office.
 */
class RestAPIExcludePermissionTest extends TestCase
{
    private function check(array $access, $module, $functions, $returnLimitation = false)
    {
        return \erLhcoreClassRestAPIHandler::hasAccessToByAccessArray($access, $module, $functions, $returnLimitation);
    }

    public function test_global_wildcard_is_restricted_by_exclude_permission(): void
    {
        $access = [
            '*' => ['*' => true],
            'ex_perm' => ['lhuser' => ['userlist' => '']],
        ];

        $this->assertFalse($this->check($access, 'lhuser', 'userlist'), 'ex_perm denies a *,* grant');
        $this->assertFalse($this->check($access, 'lhuser', ['userlist']), 'ex_perm denies array form');
        $this->assertFalse($this->check($access, 'lhuser', 'userlist', true), 'ex_perm denies with limitation');
        $this->assertTrue($this->check($access, 'lhuser', 'editdepartaments'), 'other functions still granted');
        $this->assertTrue($this->check($access, 'lhchat', 'use'), 'other modules still granted');
    }

    public function test_module_wildcard_is_restricted_by_exclude_permission(): void
    {
        $access = [
            'lhchat' => ['*' => true],
            'ex_perm' => ['lhchat' => ['allowopenremotechat' => '']],
        ];

        $this->assertFalse($this->check($access, 'lhchat', 'allowopenremotechat'));
        $this->assertTrue($this->check($access, 'lhchat', 'use'));
    }

    public function test_explicit_grant_overrides_exclude_permission(): void
    {
        $access = [
            '*' => ['*' => true],
            'lhuser' => ['userlist' => true],
            'ex_perm' => ['lhuser' => ['userlist' => '']],
        ];

        $this->assertTrue($this->check($access, 'lhuser', 'userlist'));
        $this->assertTrue($this->check($access, 'lhuser', ['userlist']));
    }

    public function test_explicit_limitation_wins_over_global_wildcard(): void
    {
        $access = [
            '*' => ['*' => true],
            'lhchat' => ['use' => 'limited'],
        ];

        $this->assertSame('limited', $this->check($access, 'lhchat', 'use', true));
        $this->assertTrue($this->check($access, 'lhchat', 'use'));
    }

    public function test_regular_grants_and_denials_are_unchanged(): void
    {
        $access = [
            'lhchat' => ['use' => true, 'allowopenremotechat' => true],
            'lhuser' => ['userlist' => 'dep=1'],
        ];

        $this->assertTrue($this->check($access, 'lhchat', 'use'));
        $this->assertTrue($this->check($access, 'lhchat', ['use', 'allowopenremotechat']));
        $this->assertFalse($this->check($access, 'lhchat', ['use', 'missing']));
        $this->assertFalse($this->check($access, 'lhchat', 'missing'));
        $this->assertFalse($this->check($access, 'lhuser', 'missing'));
        $this->assertSame('dep=1', $this->check($access, 'lhuser', 'userlist', true));
        $this->assertTrue($this->check($access, 'lhchat', []));
        $this->assertFalse($this->check([], 'lhchat', 'use'));
    }
}
