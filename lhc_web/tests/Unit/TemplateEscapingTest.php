<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Back office pages are AngularJS applications. HTML escaping does not stop {{expression}} evaluation, so values
 * coming from the URL, visitors or other operators have to be printed inside an element with ng-non-bindable.
 */
class TemplateEscapingTest extends LegacyTestCase
{
    private const TEMPLATES = __DIR__ . '/../../design/defaulttheme/tpl/';

    protected function setUp(): void
    {
        parent::setUp();

        // Translations are resolved relative to the site directory
        $sys = \erLhcoreClassSystem::instance();
        if (empty($sys->SiteDir) || !is_dir($sys->SiteDir . 'translations')) {
            $sys->SiteDir = self::$legacyBasePath . '/';
        }

        // designtpl() reads theme of the site access
        if (empty($sys->SiteAccess)) {
            $sys->SiteAccess = 'eng';
        }
    }

    public static function notTrustedValues(): array
    {
        return [
            'update password hash' => ['lhuser/updatepassword.tpl.php', '$hash'],
            'notification failure reason' => ['lhuser/menu_tabs_content/notifications_tab.tpl.php', "htmlspecialchars(is_string(\$_GET['notification_reason'])"],
            'blocked user test output' => ['lhchat/blockedusers.tpl.php', 'json_encode($is_blocked'],
            'server variables' => ['lhaudit/configuration.tpl.php', 'json_encode($_SERVER'],
            'running SQL query' => ['lhaudit/configuration.tpl.php', "\$row['info']"],
            'sent mail var1' => ['lhmailconv/sendemail.tpl.php', "htmlspecialchars(\$uparams['var1'])"],
            'sent mail var2' => ['lhmailconv/sendemail.tpl.php', "htmlspecialchars(\$uparams['var2'])"],
            'sent mail copy' => ['lhmailconv/sendemail.tpl.php', 'htmlspecialchars($copy_data)'],
            'online hours operator' => ['lhstatistic/onlinehours_report.tpl.php', '->user_name'],
            'team lead name' => ['lhuser/account.tpl.php', '$teamLead->name_official'],
        ];
    }

    /**
     * PHP blocks are replaced with markers, so position of the value in the document can be checked without rendering a page
     */
    #[DataProvider('notTrustedValues')]
    public function test_value_is_not_compiled_by_angular(string $template, string $code)
    {
        $markers = [];
        $html = '';

        foreach (token_get_all(file_get_contents(self::TEMPLATES . $template)) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $html .= $token[1];
            } elseif (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO])) {
                $markers[] = '';
                $html .= 'php' . (count($markers) - 1) . 'block';
            } else {
                $markers[count($markers) - 1] .= is_array($token) ? $token[1] : $token;
            }
        }

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        $xpath = new \DOMXPath($dom);
        $found = 0;

        foreach ($markers as $index => $block) {
            if (!str_contains($block, $code)) {
                continue;
            }

            $marker = "contains(., 'php{$index}block')";

            foreach ($xpath->query("//text()[{$marker}] | //@*[{$marker}]") as $node) {
                $found++;
                $this->assertGreaterThan(0, $xpath->query('ancestor-or-self::*[@ng-non-bindable]', $node instanceof \DOMAttr ? $node->ownerElement : $node->parentNode)->length, $template . ' prints ' . $code . ' without ng-non-bindable');
            }
        }

        $this->assertGreaterThan(0, $found, $code . ' was not found in ' . $template);
    }

    /**
     * Page is available without login and the form is printed even if hash is invalid
     */
    public function test_update_password_hash_is_escaped()
    {
        $hash = '"><img src=x onerror=alert(1)>';
        $userId = $ts = 1;
        $errors = ['Invalid hash!'];

        ob_start();
        try {
            include self::TEMPLATES . 'lhuser/updatepassword.tpl.php';
        } finally {
            $html = ob_get_clean();
        }

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('/user/updatepassword/1/1/' . htmlspecialchars($hash) . '"', $html);
    }
}
