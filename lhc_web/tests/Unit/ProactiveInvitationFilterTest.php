<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ProactiveInvitationFilterTest extends TestCase
{
    private function createTestPdo(): PDO
    {
        $dsn = getenv('LHC_TEST_DSN');
        $user = getenv('LHC_TEST_USER') ?: null;
        $password = getenv('LHC_TEST_PASSWORD') ?: null;

        if ($dsn === false || $dsn === '') {
            $host = getenv('LHC_DB_HOST') ?: '';
            $database = getenv('LHC_DB_DATABASE') ?: '';
            $port = getenv('LHC_DB_PORT') ?: '3306';
            $user = getenv('LHC_DB_USERNAME') ?: $user;
            $password = getenv('LHC_DB_PASSWORD') ?: $password;

            if ($host === '' || $database === '') {
                $settingsPath = dirname(__DIR__, 2) . '/settings/settings.ini.php';
                if (file_exists($settingsPath)) {
                    $settings = require $settingsPath;
                    $dbCfg = $settings['settings']['db'] ?? [];
                    $host = $dbCfg['host'] ?? '';
                    $database = $dbCfg['database'] ?? '';
                    $port = (string)($dbCfg['port'] ?? '3306');
                    $user = $dbCfg['user'] ?? $user;
                    $password = $dbCfg['password'] ?? $password;
                }
            }

            if ($host !== '' && $database !== '') {
                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', $host, $port, $database);
            }
        }

        if ($dsn === false || $dsn === '') {
            $this->markTestSkipped('Set LHC_TEST_DSN or LHC_DB_* / settings.ini.php to run MySQL temporary table tests.');
        }

        return new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    public function test_proactive_invitation_department_filter(): void
    {
        $db = $this->createTestPdo();

        $db->exec('CREATE TEMPORARY TABLE lh_abstract_proactive_chat_invitation (id INT PRIMARY KEY, dep_id INT NOT NULL)');
        $db->exec('CREATE TEMPORARY TABLE lh_abstract_proactive_chat_invitation_dep (invitation_id INT NOT NULL, dep_id INT NOT NULL)');
        $db->exec('INSERT INTO lh_abstract_proactive_chat_invitation VALUES (1, 2), (2, 0), (3, 0), (4, 4), (5, 2), (6, 3)');
        $db->exec('INSERT INTO lh_abstract_proactive_chat_invitation_dep VALUES (2, 3), (3, 4), (5, 3), (5, 2)');

        eval('
            class erLhcoreClassUserDep
            {
                public static $filter = [];

                public static function conditionalDepartmentFilter($userId = false, $column = "id")
                {
                    return self::$filter;
                }
            }
        ');

        $cases = [
            ['no selection', [], [], [1, 2, 3, 4, 5, 6]],
            ['direct department', [2], [], [1, 5]],
            ['related department', [3], [], [2, 5, 6]],
            ['multiple departments', [2, 3], [], [1, 2, 5, 6]],
            ['no matches', [9], [], []],
            ['permissions with multiple departments', [2, 3], [2], [1, 5]],
            ['permissions with related department', [3], [2], [5]],
            ['permissions exclude matches', [3], [4], []],
        ];

        foreach ($cases as [$name, $selected, $allowed, $expected]) {
            \erLhcoreClassUserDep::$filter = $allowed ? ['filterin' => ['dep_id' => $allowed]] : [];
            $filter = \erLhAbstractModelProactiveChatInvitation::getFilter((object)['dep_id' => $selected]);
            $this->assertSame(\erLhcoreClassUserDep::$filter['filterin'] ?? null, $filter['filterin'] ?? null, $name . ': permissions preserved');

            $conditions = $filter['filter_custom'] ?? [];
            if ($allowed) {
                $conditions[] = '`dep_id` IN (' . implode(',', $allowed) . ')';
            }
            $from = ' FROM lh_abstract_proactive_chat_invitation' . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '');
            $actual = array_map('intval', $db->query('SELECT id' . $from . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

            $this->assertSame($expected, $actual, $name . ': results');
            $this->assertSame(count($expected), (int)$db->query('SELECT COUNT(*)' . $from)->fetchColumn(), $name . ': count');
            $this->assertSame(
                array_slice($expected, 1, 2),
                array_map('intval', $db->query('SELECT id' . $from . ' ORDER BY id LIMIT 2 OFFSET 1')->fetchAll(PDO::FETCH_COLUMN)),
                $name . ': pagination'
            );
        }
    }
}
