import { test, expect, type Page } from '@playwright/test';

/**
 * Every back office view loads only the Svelte bundles it uses.
 *
 * `main.js` is part of the layout. All other entries of
 * `lhc_web/design/defaulttheme/js/svelte/rollup.config.js` are included by the
 * views which need them, see `erLhcoreClassDesign::svelteComponent()`.
 *
 * Runs in the authenticated `chromium` project using the admin session
 * captured by `auth.setup.ts`.
 */
const VIEWS: Record<string, string[]> = {
    // Views with their own component
    'cannedmsg/newreplace': ['cannedreplace'],
    'genericbot/newcondition': ['conditionlist'],
    'abstract/new/ChatPriority': ['conditionlist'],
    'department/newbrand': ['brandmembers'],
    'webhooks/new': ['webhookconditions'],
    'mailconv/newmatchrule': ['webhookconditions'],
    'webhooks/newincoming': ['incomingwebhook'],
    'genericbot/newrestapi': ['restapi'],
    'genericbot/newtritem': ['translationtabs'],
    'chatsettings/startchatformsettings': ['startchatform'],
    'chatsettings/newstartsettings': ['startchatform'],
    'theme/personaltheme': ['bindings', 'themeresources'],
    'theme/adminnewtheme': ['bindings'],
    'abstract/new/WidgetTheme': ['bindings', 'translationtabs'],
    'abstract/new/Survey': ['bindings', 'translationtabs'],
    'abstract/new/ProactiveChatInvitation': ['invitation', 'translationtabs'],
    'translation/configuration': ['bindings'],
    'chat/geoadjustment': ['bindings'],
    'views/home': ['views'],

    // Views without a component
    'chat/list': [],
    'system/configuration': [],
    'department/new': [],
    'user/new': [],
    'abstract/new/Subject': ['bindings'],
    'abstract/list/WidgetTheme': [],
    'genericbot/list': [],
    'webhooks/configuration': [],
};

async function openView(page: Page, url: string) {
    const bundles = new Set<string>();
    const errors: string[] = [];

    page.on('pageerror', (error) => errors.push(error.message));
    page.on('request', (request) => {
        const match = request.url().match(/svelte\/public\/build\/([a-z]+)\.js(\?|$)/);
        if (match && match[1] !== 'main') {
            bundles.add(match[1]);
        }
    });

    const response = await page.goto(`/site_admin/${url}`);
    expect(response?.status()).toBe(200);
    await page.waitForLoadState('networkidle');

    return { bundles: [...bundles].sort(), errors };
}

test.describe('Svelte components of back office views', () => {
    for (const [url, expected] of Object.entries(VIEWS)) {
        test(`${url} loads ${expected.join(', ') || 'no component'}`, async ({ page }) => {
            const { bundles, errors } = await openView(page, url);

            expect(bundles).toEqual(expected);
            expect(errors).toEqual([]);

            // Components are registered and rendered
            await expect(page.locator('[data-lhc-loading]')).toHaveCount(0);
            expect(await page.evaluate(() => document.querySelectorAll(':not(:defined)').length)).toBe(0);
            expect(await page.evaluate(() => 'angular' in window)).toBe(false);
        });
    }
});

test('geo adjustment shows only the settings which are used', async ({ page }) => {
    await openView(page, 'chat/geoadjustment');

    const enabled = page.locator('input[name="use_geo_adjustment"]');
    const custom = page.locator('input[name="OtherCountries"][value="custom"]');

    await enabled.uncheck();
    await expect(custom).toBeHidden();

    await enabled.check();
    await custom.check();
    const countries = page.locator('input[type="text"][data-lhc-show*="other_countries"]');
    await expect(countries).toBeVisible();

    await page.locator('input[name="OtherCountries"][value="all"]').check();
    await expect(countries).toBeHidden();
});
