<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Content of a public form can have ng-* attributes and {{expression}}, formbindings.js evaluates them. Values from the request
 * and collected data have to be printed as data only - not as HTML, expression, JavaScript or form syntax.
 */
class FormRendererEscapingTest extends LegacyTestCase
{
    private const EXPRESSION = "{{constructor.constructor('document.body.textContent=7351')()}}";

    private array $get;
    private array $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->get = $_GET;
        $this->server = $_SERVER;
        \erLhcoreClassFormRenderer::setCollectedInformation([]);
    }

    protected function tearDown(): void
    {
        $_GET = $this->get;
        $_SERVER = $this->server;
        \erLhcoreClassFormRenderer::setCollectedInformation([]);
        parent::tearDown();
    }

    private function input(string $html, string $name): \DOMElement
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');

        foreach ((new \DOMXPath($dom))->query('//input|//textarea') as $element) {
            if ($element->getAttribute('name') === $name) {
                return $element;
            }
        }

        $this->fail('Field ' . $name . ' was not found in ' . $html);
    }

    private function render(string $content): string
    {
        $form = new \erLhAbstractModelForm();
        $form->content = $content;

        return \erLhcoreClassFormRenderer::renderForm($form);
    }

    private function renderTemplate(array $vars): string
    {
        $form = new \erLhAbstractModelForm();
        $form->id = 1;
        $form->name = 'Form';
        $content = '<button name="SubmitForm"></button>';
        extract($vars);
        ob_start();
        include self::$legacyBasePath . '/design/defaulttheme/tpl/lhform/fill.tpl.php';

        return ob_get_clean();
    }

    public function test_hidden_fields_are_not_compiled_and_keep_value()
    {
        $html = $this->renderTemplate([
            'jsVars' => ['poc' => self::EXPRESSION, 'nested' => ['a']],
            'custom_fields' => [['name' => self::EXPRESSION]],
            'hash' => self::EXPRESSION,
        ]);

        foreach (['jsvar[poc]', 'custom_fields', 'hash'] as $name) {
            $this->assertTrue($this->input($html, $name)->hasAttribute('ng-non-bindable'), $name);
        }

        $this->assertSame(self::EXPRESSION, $this->input($html, 'jsvar[poc]')->getAttribute('value'));
        $this->assertSame([['name' => self::EXPRESSION]], json_decode($this->input($html, 'custom_fields')->getAttribute('value'), true));
        $this->assertStringNotContainsString('jsvar&#91;nested', $html);
    }

    public function test_jsvar_key_is_escaped()
    {
        $html = $this->renderTemplate(['jsVars' => ['"><img src=x onerror=alert(1)>' => '1']]);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertSame('1', $this->input($html, 'jsvar["><img src=x onerror=alert(1)>]')->getAttribute('value'));
    }

    public function test_identifier_and_prefill()
    {
        $_GET = ['identifier' => self::EXPRESSION, 'prefill' => ['h' => self::EXPRESSION]];
        $html = $this->render('[[input||type=hidden||name=h||value=prefill|h]]');

        foreach (['identifier', 'h'] as $name) {
            $this->assertTrue($this->input($html, $name)->hasAttribute('ng-non-bindable'), $name);
            $this->assertSame(self::EXPRESSION, $this->input($html, $name)->getAttribute('value'));
        }

        $_GET = [];
        $_SERVER['HTTP_REFERER'] = 'https://example.com/?' . self::EXPRESSION;
        $this->assertTrue($this->input($this->render(''), 'identifier')->hasAttribute('ng-non-bindable'));
    }

    public function test_value_is_not_parsed_as_form_syntax()
    {
        $value = '[[input||name=injected]] {args.form.name} {key__text}';
        $_GET = ['prefill' => ['h' => $value]];
        $html = $this->render('[[json_content{"type":"hidden","name":"h","value":"prefill|h"}]]');

        $this->assertSame($value, $this->input($html, 'h')->getAttribute('value'));
        $this->assertSame(1, substr_count($html, 'name="h"'));
        $this->assertStringNotContainsString('name="injected"', $html);
    }

    public function test_field_with_binding_attributes_stays_bindable()
    {
        \erLhcoreClassFormRenderer::setCollectedInformation(['a' => ['value' => '{{{1}}}']]);
        $input = $this->input($this->render('[[input||type=text||name=a||ng-model=m]]'), 'a');

        $this->assertFalse($input->hasAttribute('ng-non-bindable'));
        $this->assertSame('m', $input->getAttribute('ng-model'));
        $this->assertStringNotContainsString('{{', $input->getAttribute('value'));
    }

    public function test_default_value_of_form_author_is_unchanged()
    {
        $input = $this->input($this->render('[[input||type=text||name=a||value={{model}}]]'), 'a');

        $this->assertFalse($input->hasAttribute('ng-non-bindable'));
        $this->assertSame('{{model}}', $input->getAttribute('value'));
    }

    public function test_range_prints_only_numbers_as_code()
    {
        $range = '[[range||name=r||min=1||max=9||usejquislider=true]]';

        \erLhcoreClassFormRenderer::setCollectedInformation(['rFrom' => ['value' => 'alert(1)'], 'rTill' => ['value' => '7']]);
        $html = $this->render($range);
        $this->assertStringContainsString('ng-init="ngrFrom=1;ngrTill=7"', $html);
        $this->assertStringContainsString('values: [ 1, 7 ]', $html);

        \erLhcoreClassFormRenderer::setCollectedInformation(['rFrom' => ['value' => '2.5'], 'rTill' => ['value' => '7']]);
        $this->assertStringContainsString('values: [ 2.5, 7 ]', $this->render($range));
    }

    public static function formContents(): array
    {
        return [
            'plain form' => ['<input type="text" name="a">', false],
            'only not trusted values' => ['<input type="hidden" ng-non-bindable name="a" value="1">', false],
            'text which looks like an attribute' => ['<p>Meeting-room and long-term</p>', false],
            'attribute' => ['<div ng-show="a">1</div>', true],
            'attribute on a new line' => ["<div class=\"a\"\nng-if=\"a\">1</div>", true],
            'model' => ['<input ng-model="a">', true],
            'expression' => ['<p>{{a}}</p>', true],
        ];
    }

    #[DataProvider('formContents')]
    public function test_bindings_script_is_loaded_only_if_form_needs_it(string $content, bool $expected)
    {
        $this->assertSame($expected, str_contains(\erLhcoreClassFormRenderer::getBindingsScript($content), 'formbindings'));
    }
}
