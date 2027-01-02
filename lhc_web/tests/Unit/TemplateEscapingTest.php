<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Values coming from the URL, visitors or other operators have to be printed as text. Back office pages do not evaluate
 * {{expression}} since AngularJS was removed, public forms still do - see FormRendererEscapingTest.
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

    #[DataProvider('notTrustedValues')]
    public function test_value_is_escaped(string $template, string $code)
    {
        $found = 0;
        $block = null;

        foreach (token_get_all(file_get_contents(self::TEMPLATES . $template)) as $token) {
            if (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO])) {
                $block = '';
            } elseif (is_array($token) && $token[0] === T_CLOSE_TAG) {
                // Only printed values, not conditions or assignments
                if (str_contains($block, $code) && preg_match('/^\s*(echo|print|print_r)\b/', $block)) {
                    $found++;
                    $this->assertStringContainsString('htmlspecialchars(', $block, $template . ' prints ' . $code . ' without htmlspecialchars()');
                }
                $block = null;
            } elseif ($block !== null) {
                $block .= is_array($token) ? $token[1] : $token;
            }
        }

        $this->assertGreaterThan(0, $found, $code . ' was not found in ' . $template);
    }

    /**
     * Only the public form page and the templates it prints support ng-* attributes, see formbindings.js
     */
    public function test_templates_do_not_depend_on_angular()
    {
        $allowed = [
            'lhkernel/alert_success.tpl.php',
            'lhkernel/validation_error.tpl.php',
            'pagelayouts/parts/page_footer_user.tpl.php',
            'pagelayouts/parts/page_head_logo.tpl.php',
        ];
        $found = [];
        $root = realpath(self::TEMPLATES);

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $template = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() === 'php' && !in_array($template, $allowed) && preg_match('/[\s"\']ng-[a-z]+|angular\.|require_angular/', file_get_contents($file->getPathname()), $match)) {
                $found[] = $template . ': ' . trim($match[0]);
            }
        }

        $this->assertSame([], $found);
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
