<?php

namespace Tests\Unit;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class SurveyAliasTest extends TestCase
{
    private function load(): void
    {
        require_once __DIR__ . '/fixtures/encrypted_variable_stubs.php';
        require_once __DIR__ . '/fixtures/survey_alias_stubs.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhexternal/lhsecurity.php';
        require_once dirname(__DIR__, 2) . '/lib/core/lhchat/lhchatvalidator.php';

        \erLhAbstractModelSurvey::$items = [
            1 => \erLhAbstractModelSurvey::make(1, ''),
            2 => \erLhAbstractModelSurvey::make(2, 'secret-survey'),
            3 => \erLhAbstractModelSurvey::make(3, 'department-survey'),
            4 => \erLhAbstractModelSurvey::make(4, 'theme-survey'),
        ];
        \erLhAbstractModelWidgetTheme::$items = [7 => (object)['id' => 7, 'widget_survey' => 4]];
    }

    private function chat(array $attributes = []): object
    {
        return (object)array_merge([
            'status_sub_arg' => '',
            'chat_variables_array' => [],
            'department' => null,
            'theme_id' => 0,
        ], $attributes);
    }

    public function test_extract_survey_works_like_theme_alias(): void
    {
        $this->load();
        Assert::assertSame(1, \erLhcoreClassChatValidator::extractSurvey(1));
        Assert::assertSame(1, \erLhcoreClassChatValidator::extractSurvey('1'));
        Assert::assertFalse(\erLhcoreClassChatValidator::extractSurvey(2), 'Survey with alias can not be passed by ID');
        Assert::assertSame(2, \erLhcoreClassChatValidator::extractSurvey('secret-survey'));
        Assert::assertFalse(\erLhcoreClassChatValidator::extractSurvey('unknown'));
        Assert::assertFalse(\erLhcoreClassChatValidator::extractSurvey('bad/alias'));
        Assert::assertFalse(\erLhcoreClassChatValidator::extractSurvey(''));
        Assert::assertFalse(\erLhcoreClassChatValidator::extractSurvey(99));
    }

    public function test_survey_for_chat_by_alias_and_id(): void
    {
        $this->load();
        $chat = $this->chat();
        Assert::assertSame(1, \erLhcoreClassChatValidator::getSurveyForChat($chat, '1')->id);
        Assert::assertSame(2, \erLhcoreClassChatValidator::getSurveyForChat($chat, 'secret-survey')->id);
        Assert::assertNull(\erLhcoreClassChatValidator::getSurveyForChat($chat, '2'), 'Aliased survey can not be guessed by ID');
        Assert::assertNull(\erLhcoreClassChatValidator::getSurveyForChat($chat, '99'));
        Assert::assertNull(\erLhcoreClassChatValidator::getSurveyForChat($chat, ''));
    }

    public function test_aliased_survey_by_id_when_chosen_by_system(): void
    {
        $this->load();

        // Chat variable lhc_ds (set by bot)
        Assert::assertSame(2, \erLhcoreClassChatValidator::getSurveyForChat($this->chat(['chat_variables_array' => ['lhc_ds' => 2]]), 2)->id);

        // Survey sent by operator
        Assert::assertSame(2, \erLhcoreClassChatValidator::getSurveyForChat($this->chat(['status_sub_arg' => json_encode(['survey_id' => 2])]), 2)->id);

        // Department survey
        $department = new \erLhcoreClassModelDepartament();
        $department->bot_configuration_array = ['survey_id' => 3];
        Assert::assertSame(3, \erLhcoreClassChatValidator::getSurveyForChat($this->chat(['department' => $department]), 3)->id);
        Assert::assertNull(\erLhcoreClassChatValidator::getSurveyForChat($this->chat(['department' => $department]), 2));

        // Theme survey
        Assert::assertSame(4, \erLhcoreClassChatValidator::getSurveyForChat($this->chat(['theme_id' => 7]), 4)->id);
        Assert::assertNull(\erLhcoreClassChatValidator::getSurveyForChat($this->chat(['theme_id' => 7]), 2));
    }
}
