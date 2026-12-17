import { test, expect, type Page } from '@playwright/test';

/**
 * A widget theme passed to the widget must be loaded instead of the default one.
 *
 * The demo page accepts `/(theme)/<id>` and hands it to the widget as
 * `LHC_API.args.theme` (the theme alias when it has one), exactly as a website
 * embedding the widget with a theme would.
 *
 * Fixture data (lhc_web/tests/fixtures/schema.sql):
 *   - theme 1 "Intro Bot"          - default theme (default_theme_id = 1)
 *   - theme 2 "E2E Provided Theme" - alias `e2e_theme`, custom need help texts,
 *                                    message placeholder and intro message
 *
 * Runs in the `chromium-anonymous` project via the E2E_SECRET demo page bypass.
 */
const demoSecret = process.env.E2E_SECRET;

const THEME_ID = 2;
const THEME_ALIAS = 'e2e_theme';
const NEED_HELP_HEADER = 'E2E theme help';
const NEED_HELP_TEXT = 'Provided widget theme is loaded';
const PLACEHOLDER = 'Ask the E2E theme...';
const INTRO_MESSAGE = 'Welcome from the E2E provided theme';

const demoUrl = (theme?: number) =>
    `/site_admin/chat/demo/(department)/1${theme ? `/(theme)/${theme}` : ''}?e2e_secret=${encodeURIComponent(demoSecret ?? '')}`;

/** Opens the demo page and returns the widget settings response. */
async function openDemo(page: Page, theme?: number) {
    const [settings] = await Promise.all([
        page.waitForResponse((resp) => resp.url().includes('/widgetrestapi/settings')),
        page.goto(demoUrl(theme), { waitUntil: 'domcontentloaded' }),
    ]);
    expect(settings.ok()).toBe(true);
    return settings;
}

test.describe('Widget theme', () => {
    test.beforeEach(() => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');
    });

    test('provided widget theme is loaded', async ({ page }) => {
        const settings = await openDemo(page, THEME_ID);

        // The widget requests its settings with the theme alias and the server resolves it.
        expect(new URL(settings.url()).searchParams.get('theme')).toBe(THEME_ALIAS);
        expect((await settings.json()).theme).toBe(THEME_ALIAS);

        // Need help bubble uses the theme texts.
        await expect(page.locator('#lhc_needhelp_widget_v2')).toBeVisible();
        const needHelp = page.frameLocator('#lhc_needhelp_widget_v2');
        await expect(needHelp.getByRole('heading', { name: NEED_HELP_HEADER })).toBeVisible();
        await expect(needHelp.getByText(NEED_HELP_TEXT)).toBeVisible();

        // Opened widget uses the theme start chat settings.
        await page.locator('#lhc_status_widget_v2').click();
        const widget = page.frameLocator('#lhc_widget_v2');
        await expect(widget.getByPlaceholder(PLACEHOLDER)).toBeVisible();
        await expect(widget.getByText(INTRO_MESSAGE)).toBeVisible();
    });

    test('default widget theme is used when no theme is provided', async ({ page }) => {
        const settings = await openDemo(page);

        // The demo page falls back to the default theme (default_theme_id = 1).
        expect(String((await settings.json()).theme)).toBe('1');

        const needHelp = page.frameLocator('#lhc_needhelp_widget_v2');
        await expect(needHelp.getByRole('heading', { name: /need help\?/i })).toBeVisible();
        await expect(needHelp.getByText(NEED_HELP_HEADER)).toHaveCount(0);
    });
});
