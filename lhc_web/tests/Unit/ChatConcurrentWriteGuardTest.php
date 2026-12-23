<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Endpoints which save an existing chat must not write back a stale copy over a concurrent
 * accept, close or transfer. Either the chat is loaded locked (`fetchAndLock` inside a
 * transaction) or only the changed columns are written (`updateThis(['update' => [...]])`).
 */
class ChatConcurrentWriteGuardTest extends TestCase
{
    public static function lockedEndpoints(): array
    {
        return [
            'operator transfer' => ['modules/lhchat/transferuser.php', true],
            // GET and DELETE load the chat unlocked, DELETE locks in `removeThis`
            'REST PUT chat' => ['modules/lhrestapi/chat.php', false],
            'REST update chat attributes' => ['modules/lhrestapi/updatechatattributes.php', true],
            'visitor close' => ['modules/lhrestapipublic/closechatasvisitor.php', true],
            // Survey endpoints are covered by SurveyChatLockTest
        ];
    }

    public static function columnUpdateEndpoints(): array
    {
        return [
            'XML transfer' => ['modules/lhxml/transferuser.php', '$Chat'],
            'XML chats synchro' => ['modules/lhxml/chatssynchro.php', '$Chat'],
            'send mail' => ['modules/lhchat/sendmail.php', '$chat'],
            'survey fill' => ['modules/lhsurvey/fillwidget.php', '$chat'],
            'visitor close' => ['modules/lhrestapipublic/closechatasvisitor.php', '$chat'],
            'survey back to chat' => ['modules/lhsurvey/backtochat.php', '$chat'],
        ];
    }

    private function source($file): string
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lockedEndpoints')]
    public function test_chat_is_locked_before_save(string $file, bool $noUnlockedFetch): void
    {
        $source = $this->source($file);

        $this->assertMatchesRegularExpression('/beginTransaction\(\)/', $source, $file . ' must use a transaction');
        $this->assertMatchesRegularExpression('/erLhcoreClassModelChat::fetchAndLock\(/', $source, $file . ' must lock the chat row');

        if ($noUnlockedFetch === true) {
            $this->assertDoesNotMatchRegularExpression('/erLhcoreClassModelChat::fetch\(|getSession\(\)->load\(\s*\'erLhcoreClassModelChat\'/', $source, $file . ' must not load the chat unlocked');
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('columnUpdateEndpoints')]
    public function test_only_changed_columns_are_written(string $file, string $variable): void
    {
        $source = $this->source($file);

        $this->assertStringNotContainsString($variable . '->saveThis()', $source, $file . ' must not save the whole chat');
        $this->assertDoesNotMatchRegularExpression('/' . preg_quote($variable, '/') . '->updateThis\(\)/', $source, $file . ' must not update every column');
    }
}
