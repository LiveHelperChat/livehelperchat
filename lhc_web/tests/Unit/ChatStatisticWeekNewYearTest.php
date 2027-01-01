<?php

namespace Tests\Unit;

use LiveHelperChat\Mcp\ChatStats;

/**
 * The week from Monday 2024-12-30 to Sunday 2025-01-05 belongs to one ISO week (2025-W01).
 */
class ChatStatisticWeekNewYearTest extends LegacyTestCase
{
    private const DEP_ID = 987654;

    protected function setUp(): void
    {
        parent::setUp();

        $this->removeChats();

        // One chat each day at noon, three full weeks and the first week of the previous January
        foreach (array('2024-01-01' => 7, '2024-12-23' => 21) as $start => $days) {
            for ($i = 0; $i < $days; $i++) {
                $chat = new \erLhcoreClassModelChat();
                $chat->nick = 'Visitor ' . $start . ' ' . $i;
                $chat->dep_id = self::DEP_ID;
                $chat->status = \erLhcoreClassModelChat::STATUS_CLOSED_CHAT;
                $chat->time = strtotime($start . ' 12:00:00 +' . $i . ' days');
                $chat->wait_time = 10;
                $chat->saveThis();
            }
        }
    }

    protected function tearDown(): void
    {
        $this->removeChats();
        parent::tearDown();
    }

    private function removeChats(): void
    {
        \ezcDbInstance::get()->query('DELETE FROM `lh_chat` WHERE `dep_id` = ' . self::DEP_ID);
    }

    public function test_weekly_charts_count_the_whole_week_around_new_year(): void
    {
        $monday = strtotime('2024-12-30 00:00:00');
        $filter = array(
            'filter' => array('dep_id' => self::DEP_ID),
            'filtergte' => array('time' => strtotime('2024-12-23 00:00:00')),
            'filterlte' => array('time' => strtotime('2025-01-12 23:59:59')),
        );

        $chats = \erLhcoreClassChatStatistic::getNumberOfChatsPerWeek($filter, array('charttypes' => array('total_chats')));
        $this->assertSame(array(7, 7, 7), array_column($chats, 'total_chats'));

        $unique = \erLhcoreClassChatStatistic::nickGroupingDateWeek($filter, array('group_field' => 'nick'));
        $this->assertSame(7, $unique[$monday]['unique']);
    }

    public function test_mcp_week_interval_keeps_the_week_around_new_year_together(): void
    {
        $interval = ChatStats::interval('week');
        $rows = ChatStats::grouped(
            array('filter' => array('dep_id' => self::DEP_ID)),
            $interval['expression'] . ' AS `bucket`, COUNT(*) AS `total`',
            $interval['expression'],
            '`bucket` ASC'
        );

        $weeks = array();
        foreach ($rows as $row) {
            $weeks[ChatStats::bucketLabel('week', $row['bucket'])] = (int)$row['total'];
        }

        $this->assertSame(array('2024-W01' => 7, '2024-W52' => 7, '2025-W01' => 7, '2025-W02' => 7), $weeks);
    }
}
