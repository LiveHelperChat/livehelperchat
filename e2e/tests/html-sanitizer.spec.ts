import { test, expect, type Page } from '@playwright/test';

/**
 * Mobile HTML of a proactive invitation is written by one operator and its
 * preview is rendered in the back office of another one, so it goes through
 * `sanitizeHTML()` of `lhc_web/design/defaulttheme/js/svelte/src/lib/sanitize.js`.
 *
 * Nothing is saved, only the preview of a new invitation is used.
 *
 * Runs in the authenticated `chromium` project using the admin session
 * captured by `auth.setup.ts`.
 */
const HANDLER = '<img src="x" onerror="window.injected = 1">';

/**
 * In Safari an element named "body" is returned instead of the real
 * `document.body`, also in a document which is not shown. Chromium does it only
 * in shown documents, so without this the test would pass with a broken sanitizer.
 */
async function namedElementsLikeSafari(page: Page) {
    await page.addInitScript(() => {
        const body = Object.getOwnPropertyDescriptor(Document.prototype, 'body')!;
        Object.defineProperty(Document.prototype, 'body', {
            ...body,
            get(this: Document) {
                const named = this === document ? null : this.querySelector('iframe[name="body"], form[name="body"], img[name="body"], embed[name="body"], object[name="body"]');
                return named ?? body.get!.call(this);
            },
        });
    });
}

async function openPreview(page: Page) {
    await page.goto('/site_admin/abstract/new/ProactiveChatInvitation');
    await page.locator('.nav-tabs a[href="#design"]').click();

    const field = page.locator('[name="AbstractInput_mobile_html"]');
    const preview = page.locator('#lhc-mobile-invitation');

    return { preview, write: (html: string) => field.fill(html) };
}

test.describe('Preview of invitation HTML', () => {
    const NAMED = {
        iframe: `<iframe name="body">${HANDLER}</iframe>`,
        'two iframes': `<iframe name="body">${HANDLER}</iframe><iframe name="body">${HANDLER}</iframe>`,
        form: `<form name="body">${HANDLER}</form>`,
        image: `<img name="body">${HANDLER}`,
        embed: `<embed name="body">${HANDLER}`,
        object: `<object name="body">${HANDLER}</object>`,
    };

    for (const [name, html] of Object.entries(NAMED)) {
        test(`is sanitized if it has an element named "body": ${name}`, async ({ page }) => {
            const errors: string[] = [];
            page.on('pageerror', (error) => errors.push(error.message));

            await namedElementsLikeSafari(page);
            const { preview, write } = await openPreview(page);
            await write(`<p>Before</p>${html}<p>After</p>`);

            // Everything around of the named element is still shown
            await expect(preview.locator('p')).toHaveText(['Before', 'After']);
            await expect(preview.locator('[onerror], iframe, embed, object, form')).toHaveCount(0);
            expect(await page.evaluate(() => (window as any).injected)).toBeUndefined();
            expect(errors).toEqual([]);
        });
    }

    test('has no scripts, handlers and unsafe links', async ({ page }) => {
        const { preview, write } = await openPreview(page);
        await write(
            [
                '<div class="invite" style="color:red" onclick="window.injected = 1"><b>Hi</b></div>',
                '<a href="javascript:window.injected = 1">bad</a>',
                '<a href="https://example.com/a?b=1">good</a>',
                '<script>window.injected = 1</script>',
                '<svg><style><img src="x" onerror="window.injected = 1"></style></svg>',
                `<noembed>${HANDLER}</noembed>`,
                HANDLER,
            ].join('')
        );

        await expect(preview.locator('.invite b')).toHaveText('Hi');
        await expect(preview.locator('a')).toHaveCount(2);
        expect(await preview.locator('a').evaluateAll((links) => links.map((link) => link.getAttribute('href')))).toEqual([null, 'https://example.com/a?b=1']);
        await expect(preview.locator('[onclick], [onerror], [style], script, svg, noembed')).toHaveCount(0);
        expect(await page.evaluate(() => (window as any).injected)).toBeUndefined();
    });
});
