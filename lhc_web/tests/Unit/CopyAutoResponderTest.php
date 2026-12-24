<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Copying of auto responder has to require the same permissions as editing does.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CopyAutoResponderTest extends TestCase
{
    private const MANAGE = 'lhchat/administrateresponder';
    private const ALL = 'lhautoresponder/exploreautoresponder_all';
    private const GLOBAL = 'lhautoresponder/see_global';

    protected function setUp(): void
    {
        require_once __DIR__ . '/fixtures/department_permissions_stubs.php';
        $_POST = [];
    }

    private function responder($depId, array $departments, array $permissions, $userDepartments)
    {
        \erLhcoreClassUser::$permissions = $permissions;
        \erLhcoreClassUserDep::$deps = $userDepartments;
        \ezcDbInstance::$responderDepartments = $departments;
        $responder = new \erLhAbstractModelAutoResponder();
        $responder->id = 5;
        $responder->dep_id = $depId;
        return $responder;
    }

    private function copy($responder, array $post = []): array
    {
        \erLhAbstractModelAutoResponder::$stored = $responder;
        \erLhAbstractModelAutoResponder::$saved = [];
        $_POST = $post;

        $run = function () {
            $currentUser = \erLhcoreClassUser::instance();
            $Params = ['user_parameters' => ['id' => 5]];
            include dirname(__DIR__, 2) . '/modules/lhabstract/copyautoresponder.php';
            return $Result['content'];
        };
        $content = $run();
        preg_match_all('/name="CopyDepartments\[\]" value="(\d+)"/', $content, $matches);

        return ['content' => $content, 'offered' => array_map('intval', $matches[1]), 'saved' => \erLhAbstractModelAutoResponder::$saved];
    }

    public function test_check_permission(): void
    {
        $allowed = fn (...$args) => $this->responder(...$args)->checkPermission() !== false;

        // Individual departments
        $this->assertTrue($allowed(-1, [1, 2], [], [1, 2]));
        $this->assertFalse($allowed(-1, [1, 3], [], [1, 2]));
        $this->assertTrue($allowed(-1, [1, 3], [self::ALL], [1, 2]));
        $this->assertTrue($allowed(-1, [1, 3], [], true));

        // Single department, that's how copies are stored
        $this->assertTrue($allowed(1, [], [], [1, 2]));
        $this->assertFalse($allowed(3, [], [], [1, 2]));
        $this->assertFalse($allowed(3, [], [], [-1]));

        // All departments
        $this->assertFalse($allowed(0, [], [], [1, 2]));
        $this->assertTrue($allowed(0, [], [self::GLOBAL], [1, 2]));
    }

    public function test_copy_is_refused_without_permission(): void
    {
        $post = ['CopyAction' => 1, 'csfr_token' => 'valid', 'CopyDepartments' => [2]];

        foreach ([
            [1, [], [], true],
            [1, [], [self::ALL], true],
            [3, [], [self::MANAGE], [1, 2]],
            [-1, [1, 3], [self::MANAGE], [1, 2]],
            [0, [], [self::MANAGE], [1, 2]],
        ] as $args) {
            foreach ([[], $post] as $request) {
                $result = $this->copy($this->responder(...$args), $request);
                $this->assertSame([[], []], [$result['offered'], $result['saved']], json_encode($args));
                $this->assertStringContainsString('alert-danger', $result['content']);
            }
        }

        $this->responder(1, [], [self::MANAGE], true);
        $this->assertSame([], $this->copy(false, $post)['saved'], 'auto responder does not exist');
    }

    public function test_copy_only_to_accessible_departments(): void
    {
        $copy = fn ($to, $permissions, $userDepartments) => $this->copy(
            $this->responder(1, [], array_merge([self::MANAGE], $permissions), $userDepartments),
            ['CopyAction' => 1, 'csfr_token' => 'valid', 'CopyDepartments' => $to]
        );

        $this->assertSame([1, 2], $copy([2], [], [1, 2])['offered']);
        $this->assertSame([2], $copy([2], [], [1, 2])['saved']);
        $this->assertSame([], $copy([2, 3], [], [1, 2])['saved'], 'nothing is copied if one department is not accessible');
        $this->assertSame([2, 3], $copy([2, 3], [self::ALL], [1, 2])['saved']);
        $this->assertSame([1, 2, 3], $copy([2, 3], [], true)['offered']);
        $this->assertSame([2, 3], $copy([2, 3], [], true)['saved']);

        foreach ([0, -1, 99] as $depId) {
            $this->assertSame([], $copy([$depId], [], [1, 2])['saved']);
            $this->assertSame([], $copy([$depId], [], true)['saved']);
        }
    }
}
