<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Operator can manage only canned messages of the departments they are assigned to.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CannedMsgPermissionsTest extends TestCase
{
    private const MANAGE = 'lhchat/administratecannedmsg';
    private const TEMPLATES = 'lhmailconv/rtemplates_manage';
    private const ALL = 'lhchat/explorecannedmsg_all';
    private const GLOBAL = 'lhcannedmsg/see_global';

    /** Message id => [department_id, individual departments]. Operator is assigned to departments 1 and 2. */
    private const MESSAGES = [
        11 => [1, []],
        12 => [3, []],
        13 => [-1, [1, 2]],
        14 => [-1, [1, 3]],
        15 => [-1, [3]],
        16 => [0, []],
        17 => [3, [1]],
    ];

    protected function setUp(): void
    {
        require_once __DIR__ . '/fixtures/department_permissions_stubs.php';
        $_POST = $_GET = [];
        $_SERVER['HTTP_REFERER'] = '/';
        $_SERVER['HTTP_X_CSRFTOKEN'] = 'valid';
    }

    private function operator(array $permissions, $departments): void
    {
        \erLhcoreClassUser::$permissions = $permissions;
        \erLhcoreClassUserDep::$deps = $departments;
        \erLhcoreClassModelMailconvResponseTemplate::$copied = \ezcDbInstance::$changes = [];
        \erLhcoreClassModelCannedMsg::$list = \erLhcoreClassModelCannedMsg::$updated = [];
        \erLhcoreClassModelCannedMsgSubject::$saved = 0;
        \erLhcoreClassModelCannedMsg::$stored = \erLhcoreClassModelCannedMsg::$removed = \erLhcoreClassModelCannedMsg::$saved = \erLhcoreClassModelCannedMsg::$filters = [];
        foreach (self::MESSAGES as $id => list($depId, $individual)) {
            $message = new \erLhcoreClassModelCannedMsg();
            $message->id = $id;
            $message->department_id = $depId;
            \erLhcoreClassModelCannedMsg::$stored[$id] = $message;
            \ezcDbInstance::$cannedDepartments[$id] = $individual;
        }
    }

    private function page(string $module, array $post = [], array $unordered = [], int $id = 0): string
    {
        $_POST = $post === [] ? [] : $post + ['csfr_token' => 'valid'];
        $code = file_get_contents(dirname(__DIR__, 2) . '/modules/' . $module . '.php');
        $code = preg_replace(['/^\s*<\?php/', '/\?>\s*$/', '/\bexit\s*;/', '/^\s*header\(.*$/m'], ['', '', 'return;', ''], $code);
        $run = function () use ($code, $unordered, $id) {
            $currentUser = \erLhcoreClassUser::instance();
            $Params = ['user_parameters' => ['id' => $id, 'canned_id' => $id], 'user_parameters_unordered' => $unordered + ['tab' => '', 'id' => '', 'action' => '', 'csfr' => 'valid', 'subject' => 1, 'status' => 'true']];
            eval($code);
            return $Result['content'] ?? '';
        };
        ob_start();
        $content = $run();
        return $content . ob_get_clean();
    }

    public static function operators(): array
    {
        return [
            'limited' => [[], [1, 2], [11, 13]],
            'limited with global' => [[self::GLOBAL], [1, 2], [11, 13, 16]],
            'without departments' => [[], [-1], []],
            'all canned messages' => [[self::ALL], [1, 2], [11, 12, 13, 14, 15, 16, 17]],
            'all departments' => [[], true, [11, 12, 13, 14, 15, 16, 17]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('operators')]
    public function test_only_accessible_messages_are_managed($permissions, $departments, $expected): void
    {
        $ids = array_keys(self::MESSAGES);
        $manage = array_merge($permissions, [self::MANAGE, self::TEMPLATES]);

        // Edit page
        $this->operator($manage, $departments);
        $opened = array_filter($ids, fn ($id) => $this->page('lhchat/cannedmsgedit', [], [], $id) === 'lhchat/cannedmsgedit.tpl.php');
        $this->assertSame($expected, array_values($opened), 'opened');

        foreach (['Save_action', 'Update_action'] as $action) {
            $this->operator($manage, $departments);
            foreach ($ids as $id) {
                $this->page('lhchat/cannedmsgedit', [$action => 1], [], $id);
            }
            $this->assertSame($expected, \erLhcoreClassModelCannedMsg::$saved, $action);
        }

        // Delete selected
        $this->operator($manage, $departments);
        $this->page('lhchat/cannedmsg', ['DeleteSelected' => 1, 'canned_id' => $ids]);
        $this->assertSame($expected, \erLhcoreClassModelCannedMsg::$removed, 'delete selected');

        // Delete one
        $this->operator($manage, $departments);
        foreach ($ids as $id) {
            $this->page('lhchat/cannedmsg', [], ['action' => 'delete', 'id' => $id]);
        }
        $this->assertSame($expected, \erLhcoreClassModelCannedMsg::$removed, 'delete');

        // Copy as e-mail templates
        $this->operator($manage, $departments);
        $this->page('lhchat/cannedmsg', ['CopyAsEmailTemplates' => 1, 'canned_id' => $ids]);
        $this->assertSame(array_map(fn ($id) => 'cnd-' . $id, $expected), \erLhcoreClassModelMailconvResponseTemplate::$copied, 'copied');
    }

    public function test_changes_require_administrate_permission(): void
    {
        $this->operator([self::ALL, self::TEMPLATES], true);
        $this->assertSame('lhchat/cannedmsgedit.tpl.php', $this->page('lhchat/cannedmsgedit', ['Save_action' => 1], [], 11), 'message can be seen');
        $this->page('lhchat/cannedmsgedit', ['Update_action' => 1], [], 11);
        $this->page('lhchat/cannedmsg', ['DeleteSelected' => 1, 'canned_id' => [11]]);
        $this->page('lhchat/cannedmsg', ['CopyAsEmailTemplates' => 1, 'canned_id' => [11]]);
        $this->page('lhchat/cannedmsg', [], ['action' => 'delete', 'id' => 11]);
        $this->assertSame([[], [], []], [\erLhcoreClassModelCannedMsg::$saved, \erLhcoreClassModelCannedMsg::$removed, \erLhcoreClassModelMailconvResponseTemplate::$copied]);
    }

    public function test_delete_all_is_limited_by_department(): void
    {
        $filters = function ($permissions, $departments, $post) {
            $this->operator(array_merge($permissions, [self::MANAGE]), $departments);
            $this->page('lhchat/cannedmsg', $post, ['export' => 4]);
            return array_map(fn ($filter) => implode(' AND ', $filter['customfilter']), \erLhcoreClassModelCannedMsg::$filters);
        };

        foreach ([[], ['start' => true]] as $post) {
            $limited = $filters([], [1, 2], $post);
            $this->assertCount($post === [] ? 1 : 2, $limited);
            foreach ($limited as $filter) {
                $this->assertStringContainsString('search AND ', $filter);
                $this->assertStringContainsString('WHERE `dep_id` IN (1,2)', $filter);
                $this->assertStringContainsString('WHERE `dep_id` NOT IN (1,2)', $filter);
                $this->assertStringContainsString('`department_id` IN (-1,1,2)', $filter);
            }
            $this->assertStringContainsString('`department_id` IN (-1,0,1,2)', $filters([self::GLOBAL], [1, 2], $post)[0]);
            $this->assertSame('search', $filters([self::ALL], [1, 2], $post)[0]);
            $this->assertSame('search', $filters([], true, $post)[0]);
        }
    }

    public function test_copy_requires_permission_to_manage_email_templates(): void
    {
        $this->operator([self::ALL, self::MANAGE], true);
        $this->page('lhchat/cannedmsg', ['CopyAsEmailTemplates' => 1, 'canned_id' => [11]]);
        $this->assertSame([], \erLhcoreClassModelMailconvResponseTemplate::$copied);
    }

    public function test_quick_actions_are_limited_by_department(): void
    {
        $quick = function (array $permissions, $departments, array $post) {
            $this->operator(array_merge($permissions, [self::MANAGE]), $departments);
            \erLhcoreClassModelCannedMsg::$list = [11 => \erLhcoreClassModelCannedMsg::$stored[11]];
            $_GET = ['quick_action' => 1];
            $content = $this->page('lhchat/cannedmsg', $post);
            return [strpos($content, 'errors') === false, count(\ezcDbInstance::$changes), count(\erLhcoreClassModelCannedMsg::$updated)];
        };

        foreach (['dep_id', 'dep_id_remove'] as $attribute) {
            $this->assertSame([true, 1, 0], $quick([], [1, 2], [$attribute => 2]), $attribute);
            $this->assertSame([false, 0, 0], $quick([], [1, 2], [$attribute => 3, 'disable_canned' => 'on']), 'nothing is changed');
            $this->assertSame([false, 0, 0], $quick([], [-1], [$attribute => 1]));
            $this->assertSame([true, 1, 0], $quick([self::ALL], [1, 2], [$attribute => 3]));
            $this->assertSame([true, 1, 0], $quick([], true, [$attribute => 3]));
        }

        // Every query has to select only messages operator can manage
        foreach ([[], ['dep_id' => 1, 'dep_id_remove' => 2, 'disable_canned' => 'on']] as $post) {
            $quick([], [1, 2], $post);
            $this->assertCount($post === [] ? 1 : 4, \erLhcoreClassModelCannedMsg::$filters);
            foreach (\erLhcoreClassModelCannedMsg::$filters as $filter) {
                $this->assertCount(4, $filter['customfilter']);
                $this->assertStringContainsString('`dep_id` NOT IN (1,2)', $filter['customfilter'][2]);
                $this->assertSame([0, false], [$filter['offset'], $filter['limit']]);
            }
        }
        $this->assertSame([[11, 1]], \erLhcoreClassModelCannedMsg::$updated);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('operators')]
    public function test_subjects($permissions, $departments, $expected): void
    {
        $subjects = function ($id, $post, $get = []) {
            $_GET = $get;
            \erLhcoreClassModelCannedMsgSubject::$saved = 0;
            $content = $this->page('lhcannedmsg/subject', $post, [], $id);
            return [$content, \erLhcoreClassModelCannedMsgSubject::$saved];
        };

        foreach (array_keys(self::MESSAGES) as $id) {
            $accessible = in_array($id, $expected);

            foreach ([true, false] as $manage) {
                $this->operator($manage ? array_merge($permissions, [self::MANAGE]) : $permissions, $departments);
                $allowed = $accessible && $manage;

                list($content, $saved) = $subjects($id, ['update' => 'true']);
                $this->assertSame([!$allowed, $allowed ? 1 : 0], [json_decode($content, true)['error'], $saved]);
                $this->assertSame($allowed ? 1 : 0, $subjects($id, ['update' => 'true'], ['getsubjects' => 1])[1], 'getsubjects does not bypass the check');
                $this->assertSame($allowed, $subjects($id, [])[0] === 'lhcannedmsg/subject.tpl.php');
                $this->assertSame($accessible, $subjects($id, [], ['getsubjects' => 1])[0] === 'lhcannedmsg/getsubjects.tpl.php');
            }
        }
    }
}
