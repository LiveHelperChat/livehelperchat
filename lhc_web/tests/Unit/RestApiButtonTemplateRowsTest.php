<?php

namespace Tests\Unit;

/**
 * Tests for adaptive multi-column row packing in REST API button templates:
 * {button_template__rows__<maxCols>[__<maxChars>]}...{/button_template}
 * and {button_template_generic__rows__<maxCols>[__<maxChars>]}...{/button_template_generic}.
 */
class RestApiButtonTemplateRowsTest extends LegacyTestCase
{
    public function test_pack_button_template_rows_fixed_columns()
    {
        $buttons = [
            ['rendered' => '{"text":"A","callback_data":"1"}', 'title' => 'A'],
            ['rendered' => '{"text":"B","callback_data":"2"}', 'title' => 'B'],
            ['rendered' => '{"text":"C","callback_data":"3"}', 'title' => 'C'],
            ['rendered' => '{"text":"D","callback_data":"4"}', 'title' => 'D'],
        ];

        $packed = \erLhcoreClassGenericBotActionRestapi::packButtonTemplateRows($buttons, 2, 0);
        $decoded = json_decode('[' . $packed . ']', true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertCount(2, $decoded);
        $this->assertSame(['A', 'B'], array_column($decoded[0], 'text'));
        $this->assertSame(['C', 'D'], array_column($decoded[1], 'text'));

        // Odd count yields 2 + 1
        $odd = \erLhcoreClassGenericBotActionRestapi::packButtonTemplateRows(array_slice($buttons, 0, 3), 2, 0);
        $decodedOdd = json_decode('[' . $odd . ']', true);
        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertCount(2, $decodedOdd);
        $this->assertSame(['A', 'B'], array_column($decodedOdd[0], 'text'));
        $this->assertSame(['C'], array_column($decodedOdd[1], 'text'));
    }

    public function test_pack_button_template_rows_max_chars_utf8_and_flushing()
    {
        $buttons = [
            ['rendered' => '{"text":"🔑 Подписка и тест","callback_data":"1"}', 'title' => '🔑 Подписка и тест'],
            ['rendered' => '{"text":"📥 Программы и гайды","callback_data":"2"}', 'title' => '📥 Программы и гайды'],
            ['rendered' => '{"text":"💳 Оплата","callback_data":"3"}', 'title' => '💳 Оплата'],
            ['rendered' => '{"text":"X-DIAG / ProDiag / X-PRO5","callback_data":"4"}', 'title' => 'X-DIAG / ProDiag / X-PRO5'],
            ['rendered' => '{"text":"📦 Статус заказа","callback_data":"5"}', 'title' => '📦 Статус заказа'],
            ['rendered' => '{"text":"📋 Меню","callback_data":"6"}', 'title' => '📋 Меню'],
        ];

        $packed = \erLhcoreClassGenericBotActionRestapi::packButtonTemplateRows($buttons, 2, 20);
        $decoded = json_decode('[' . $packed . ']', true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertCount(4, $decoded);
        $this->assertSame(['🔑 Подписка и тест', '📥 Программы и гайды'], array_column($decoded[0], 'text'));
        // Partial row flushed before long (>20 char) button
        $this->assertSame(['💳 Оплата'], array_column($decoded[1], 'text'));
        $this->assertSame(['X-DIAG / ProDiag / X-PRO5'], array_column($decoded[2], 'text'));
        $this->assertSame(['📦 Статус заказа', '📋 Меню'], array_column($decoded[3], 'text'));
    }

    public function test_pack_button_template_rows_preserves_legacy_prewrapped_row_array()
    {
        $buttons = [
            ['rendered' => '{"text":"One","callback_data":"1"}', 'title' => 'One'],
            ['rendered' => '[{"text":"Row","callback_data":"2"}]', 'title' => 'Row'],
            ['rendered' => '{"text":"Three","callback_data":"3"}', 'title' => 'Three'],
            ['rendered' => '{"text":"Four","callback_data":"4"}', 'title' => 'Four'],
        ];

        $packed = \erLhcoreClassGenericBotActionRestapi::packButtonTemplateRows($buttons, 2, 0);
        $decoded = json_decode('[' . $packed . ']', true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertCount(3, $decoded);
        $this->assertSame(['One'], array_column($decoded[0], 'text'));
        $this->assertSame(['Row'], array_column($decoded[1], 'text'));
        $this->assertSame(['Three', 'Four'], array_column($decoded[2], 'text'));
    }

    public function test_pack_button_template_rows_clamps_max_cols()
    {
        $buttons = [
            ['rendered' => '{"text":"A"}', 'title' => 'A'],
            ['rendered' => '{"text":"B"}', 'title' => 'B'],
        ];

        $packed = \erLhcoreClassGenericBotActionRestapi::packButtonTemplateRows($buttons, 0, 0);
        $decoded = json_decode('[' . $packed . ']', true);

        $this->assertSame(JSON_ERROR_NONE, json_last_error());
        $this->assertCount(2, $decoded);
        $this->assertSame(['A'], array_column($decoded[0], 'text'));
        $this->assertSame(['B'], array_column($decoded[1], 'text'));
    }

    public function test_end_to_end_template_rendering_with_rows_regex_and_backward_compat()
    {
        $msg = new \stdClass();
        $msg->id = 42;
        $msg->meta_msg_array = [
            'content' => [
                'quick_replies' => [
                    ['type' => 'trigger', 'content' => ['name' => 'Цена $100 \\1', 'payload' => '101']],
                    ['type' => 'trigger', 'content' => ['name' => 'Меню', 'payload' => '102']],
                    ['type' => 'url', 'content' => ['name' => 'Очень длинное название кнопки', 'payload' => 'https://example.com']],
                ],
            ],
        ];

        $rowsBody = '{"inline_keyboard":[{button_template__rows__2__20}{"text":{{button_title}},"{is_url}url{/is_url}{is_button}callback_data{/is_button}":{{button_payload}}}{/button_template}]}';
        $legacyBody = '{"inline_keyboard":[{button_template}[{"text":{{button_title}},"{is_url}url{/is_url}{is_button}callback_data{/is_button}":{{button_payload}}}]{/button_template}]}';

        $render = static function (string $bodyRaw) use ($msg): array {
            $pattern = '/\{button_template(?:__rows__([1-9][0-9]*)(?:__([1-9][0-9]*))?)?\}(.*?)\{\/button_template\}/is';
            $matchCycles = [];
            preg_match_all($pattern, $bodyRaw, $matchCycles);
            $maxCols = isset($matchCycles[1][0]) && $matchCycles[1][0] !== '' ? (int)$matchCycles[1][0] : 0;
            $maxChars = isset($matchCycles[2][0]) && $matchCycles[2][0] !== '' ? (int)$matchCycles[2][0] : 0;
            $buttonsArray = [];
            $buttonItems = [];
            foreach ($msg->meta_msg_array['content']['quick_replies'] as $btn) {
                $tpl = $matchCycles[3][0];
                if ($btn['type'] === 'url') {
                    $tpl = preg_replace('/\{is_button\}(.*?)\{\/is_button\}/ms', '', $tpl);
                    $tpl = trim(str_replace(['{is_url}', '{/is_url}'], '', $tpl));
                    $payload = $btn['content']['payload'];
                } else {
                    $tpl = preg_replace('/\{is_url\}(.*?)\{\/is_url\}/ms', '', $tpl);
                    $tpl = trim(str_replace(['{is_button}', '{/is_button}'], '', $tpl));
                    $payload = 'trigger__' . substr(md5($btn['content']['payload']), 0, 16) . '__' . substr(md5($btn['content']['name']), 0, 16) . '__' . $msg->id;
                }
                $rendered = str_replace(['{{button_payload}}', '{{button_title}}'], [json_encode($payload), json_encode($btn['content']['name'])], $tpl);
                $buttonsArray[] = $rendered;
                $buttonItems[] = ['rendered' => $rendered, 'title' => (string)$btn['content']['name']];
            }
            $out = $maxCols > 0 ? \erLhcoreClassGenericBotActionRestapi::packButtonTemplateRows($buttonItems, $maxCols, $maxChars) : implode(',', $buttonsArray);
            $json = preg_replace_callback($pattern, static function () use ($out) {
                return $out;
            }, $bodyRaw);
            $decoded = json_decode($json, true);
            \PHPUnit\Framework\Assert::assertSame(JSON_ERROR_NONE, json_last_error());
            return $decoded['inline_keyboard'];
        };

        $rowsKeyboard = $render($rowsBody);
        $this->assertCount(2, $rowsKeyboard);
        $this->assertSame(['Цена $100 \\1', 'Меню'], array_column($rowsKeyboard[0], 'text'));
        $this->assertSame(['Очень длинное название кнопки'], array_column($rowsKeyboard[1], 'text'));
        $this->assertSame('https://example.com', $rowsKeyboard[1][0]['url']);

        $legacyKeyboard = $render($legacyBody);
        $this->assertCount(3, $legacyKeyboard);
        $this->assertSame('Цена $100 \\1', $legacyKeyboard[0][0]['text']);
        $this->assertSame('Меню', $legacyKeyboard[1][0]['text']);
        $this->assertSame('Очень длинное название кнопки', $legacyKeyboard[2][0]['text']);
    }
}
