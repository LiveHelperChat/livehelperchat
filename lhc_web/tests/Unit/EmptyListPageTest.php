<?php

namespace Tests\Unit;

use LiveHelperChat\Models\mailConv\Archive;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A page after the last one has no records. Subjects of other records were assigned to not existing list items then,
 * "Attempt to assign property "subjects" on null".
 */
class EmptyListPageTest extends LegacyTestCase
{
    private const SUBJECT = 'Empty list page subject';
    private const RECORD = 'EmptyListPageRecord';

    private $remove = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->remove) as $callback) {
            $callback();
        }
        $this->remove = [];
        parent::tearDown();
    }

    private function save($object)
    {
        $object->saveThis();
        $table = $object::$dbTable;
        $id = (int)$object->id;
        $this->remove[] = function () use ($table, $id) {
            \ezcDbInstance::get()->query("DELETE FROM `{$table}` WHERE `id` = {$id}");
        };
        return $object;
    }

    /**
     * Creates a record with a subject, returns module arguments
     */
    private function createRecord(string $type): array
    {
        $subject = new \erLhAbstractModelSubject();
        $subject->name = self::SUBJECT;
        $this->save($subject);

        if ($type === 'chat') {
            $chat = new \erLhcoreClassModelChat();
            $chat->nick = self::RECORD;
            $chat->dep_id = 1;
            $chat->time = time();
            $this->save($chat);

            $chatSubject = new \erLhAbstractModelSubjectChat();
            $chatSubject->chat_id = $chat->id;
            $chatSubject->subject_id = $subject->id;
            $this->save($chatSubject);

            return ['module' => 'modules/lhchat/list.php'];
        }

        $params = [];

        if ($type === 'archive') {
            $archive = new Archive\Range();
            $archive->type = Archive\Range::ARCHIVE_TYPE_DEFAULT;
            $archive->range_from = 1;
            $archive->range_to = 2;
            $archive->createArchive();
            $archive->setTables();
            $this->remove[] = function () use ($archive) {
                $archive->setTables();
                $archive->removeThis();
            };
            $params = ['id' => $archive->id];

            $conversation = new Archive\Conversation();
            $conversation->id = 1;
            $messageSubject = new Archive\MessageSubject();
            $messageSubject->id = 1;
        } else {
            $conversation = new \erLhcoreClassModelMailconvConversation();
            $messageSubject = new \erLhcoreClassModelMailconvMessageSubject();
        }

        $conversation->dep_id = 1;
        $conversation->subject = self::RECORD;
        $this->save($conversation);

        $messageSubject->conversation_id = $conversation->id;
        $messageSubject->subject_id = $subject->id;
        $this->save($messageSubject);

        return [
            'module' => $type === 'archive' ? 'modules/lhmailarchive/listarchivemails.php' : 'modules/lhmailconv/conversations.php',
            'params' => ['user_parameters' => $params]
        ];
    }

    private function request(array $args, int $page): string
    {
        $args['params'] = ($args['params'] ?? []) + ['user_parameters' => []];
        $args['params']['user_parameters_unordered'] = array_fill_keys(['print', 'export', 'view'], null);
        $args += ['user_id' => 1, 'url_params' => ['page' => $page], 'print_result' => true];
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__) . '/fixtures/run_module.php', json_encode($args)])) . ' 2>&1', $output, $code);
        $output = implode("\n", $output);
        $this->assertSame(0, $code, mb_substr($output, -2000));
        return $output;
    }

    public static function lists(): array
    {
        return ['chats' => ['chat'], 'mails' => ['mail'], 'archived mails' => ['archive']];
    }

    #[DataProvider('lists')]
    public function test_page_without_records_is_rendered(string $type)
    {
        $args = $this->createRecord($type);

        $first = $this->request($args, 1);
        $last = $this->request($args, 100000);

        // assertTrue is used, so whole page is not printed on failure
        $this->assertTrue(str_contains($first, self::RECORD), 'Record is shown in the first page');
        $this->assertTrue(str_contains($last, '<table'), 'Page without records is rendered');
        $this->assertFalse(str_contains($last, self::RECORD), 'Page is empty');

        // Subject is also listed in the search panel of both pages
        $this->assertGreaterThan(substr_count($last, self::SUBJECT), substr_count($first, self::SUBJECT), 'Subject is shown next to the record');
    }
}
