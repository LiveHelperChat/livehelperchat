import { test, expect, type BrowserContext, type FrameLocator, type Page } from '@playwright/test';

/**
 * Which `postMessage` senders the visitor app obeys
 * (react-app/src/store/chatWidgetListener.js, `isMessageAllowed`).
 *
 *   - Widget: the app runs in an about:blank iframe, so it shares the origin of the
 *     embedding page. Only that page and the chat installation may control it, and
 *     that has to hold before the wrapper has sent `lhc_init` too.
 *   - Popup: `/chat/start` runs on the chat installation origin. The opener can be
 *     any website, so it may send only a fixed list of events, also when it is the
 *     referer of the popup.
 *
 * Messages are harmless markers. A message is "obeyed" when its event reaches the
 * app event emitter, or for `lhc_init` when `window.lhcChat` is created.
 *
 * Runs in the `chromium-anonymous` project. The widget tests use the E2E_SECRET
 * demo page bypass, the popup page is public.
 */
const demoSecret = process.env.E2E_SECRET;

const demoUrl = () =>
    `/site_admin/chat/demo/(department)/1?e2e_secret=${encodeURIComponent(demoSecret ?? '')}`;

const FOREIGN_ORIGIN = 'https://foreign.test';
const EMBEDDING_ORIGIN = 'http://embedding.test';

const MARKER = { attr: ['e2e_marker'], data: 'marker' };
const lhcEvent = (name: string, args: unknown[]) => `lhc_event:${name}::${JSON.stringify(args)}`;

/** Events the test listens for. */
const WATCHED = [
    'attr_set', 'attr_rem', 'dispatch_direct', 'dispatch_event', 'ext_modules',
    'extensionExecute', 'reopenNotification', 'subcribedEvent', 'jsVars', 'focus_changed',
];

/** Events which change arbitrary state, load scripts, switch a chat or subscribe to its notifications. */
const REFUSED_FROM_OPENER: Record<string, unknown[]> = {
    attr_set: [MARKER],
    attr_rem: [{ attr: ['e2e_marker'] }],
    dispatch_direct: [{ type: 'e2e_noop', data: 'marker' }],
    dispatch_event: [{ func: 'e2e_noop' }],
    ext_modules: [{}],
    extensionExecute: ['e2e_noop', []],
    reopenNotification: [{ id: 0, hash: 'marker' }],
    subcribedEvent: [{ payload: 'marker' }],
};

/* eslint-disable @typescript-eslint/no-explicit-any */

test.describe('Widget postMessage origin', () => {
    test.beforeEach(async ({ page }) => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');

        // Hold the "ready" message of the app, so the wrapper does not send `lhc_init` until the test wants it
        await page.addInitScript(() => {
            if (window.top !== window) return;
            const w = window as any;
            const hold = (e: MessageEvent) => {
                if (typeof e.data === 'string' && e.data.startsWith('lhc::ready::')) {
                    e.stopImmediatePropagation();
                    w.e2eRelease = () => {
                        window.removeEventListener('message', hold, true);
                        window.dispatchEvent(new MessageEvent('message', { data: e.data, origin: e.origin, source: e.source }));
                    };
                }
            };
            window.addEventListener('message', hold, true);
        });

        await page.goto(demoUrl(), { waitUntil: 'domcontentloaded' });
        await page.locator('#lhc_status_widget_v2').click();
        await page.waitForFunction(() => typeof (window as any).e2eRelease === 'function');
    });

    /** Delivers a message to the widget as if it was sent from `origin`, returns watched events it caused. */
    const deliver = (page: Page, origin: string, data: string) =>
        page.evaluate(({ origin, data, watched }) => {
            const app = (document.getElementById('lhc_widget_v2') as HTMLIFrameElement).contentWindow as any;
            const seen: string[] = [];
            const listeners = watched.map((name) => [name, () => { seen.push(name); }] as const);
            listeners.forEach(([name, cb]) => app.lhcHelperfunctions.eventEmitter.addListener(name, cb));
            app.dispatchEvent(new app.MessageEvent('message', { data, origin }));
            listeners.forEach(([name, cb]) => app.lhcHelperfunctions.eventEmitter.removeListener(name, cb));
            return seen;
        }, { origin, data, watched: WATCHED });

    const domainLhc = (page: Page) =>
        page.evaluate(() => ((document.getElementById('lhc_widget_v2') as HTMLIFrameElement).contentWindow as any).lhcChat?.domain_lhc);

    test('foreign origin is refused before the widget is initialized', async ({ page }) => {
        const init = {
            base_url: '/', mode: 'widget', domain_lhc: 'foreign.test', static_chat: {},
            staticJS: { chunk_js: '/design/defaulttheme/js/widgetv2' },
        };

        await deliver(page, FOREIGN_ORIGIN, `lhc_init:${JSON.stringify(init)}`);
        expect(await domainLhc(page)).toBeUndefined();
        expect(await deliver(page, FOREIGN_ORIGIN, lhcEvent('attr_set', [MARKER]))).toEqual([]);

        // The wrapper is still able to initialize the widget and the visitor can use it
        await page.evaluate(() => (window as any).e2eRelease());
        await expect(page.frameLocator('#lhc_widget_v2').locator('#messages-scroll')).toBeVisible();
        expect(await domainLhc(page)).toBe(new URL(page.url()).host);
    });

    test('only embedding page and chat installation control initialized widget', async ({ page }) => {
        await page.evaluate(() => (window as any).e2eRelease());
        await expect(page.frameLocator('#lhc_widget_v2').locator('#messages-scroll')).toBeVisible();

        const message = lhcEvent('attr_set', [MARKER]);

        expect(await deliver(page, FOREIGN_ORIGIN, message)).toEqual([]);
        expect(await deliver(page, FOREIGN_ORIGIN, lhcEvent('jsVars', [{}]))).toEqual([]);
        expect(await deliver(page, new URL(page.url()).origin, message)).toEqual(['attr_set']);

        // The demo page and the installation share a host, so pretend that the installation is elsewhere
        await page.evaluate(() => {
            ((document.getElementById('lhc_widget_v2') as HTMLIFrameElement).contentWindow as any).lhcChat.domain_lhc = 'installation.test:8443';
        });
        expect(await deliver(page, 'https://installation.test:8443', message)).toEqual(['attr_set']);
        expect(await deliver(page, FOREIGN_ORIGIN, message)).toEqual([]);
    });
});

/** Opens a real popup from a page at `openerUrl`, the same way as the wrapper does it. */
async function openPopup(page: Page, context: BrowserContext, openerUrl: string, popupUrl: string) {
    await context.route(openerUrl, (route) =>
        route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Embedding page</title><button>Chat</button>' }));
    await page.goto(openerUrl);
    await page.evaluate((url) => {
        document.querySelector('button')!.onclick = () => { (window as any).e2ePopup = window.open(url, 'lhc_popup_v2'); };
    }, popupUrl);
    const [popup] = await Promise.all([page.waitForEvent('popup'), page.getByRole('button').click()]);
    return popup;
}

test.describe('Popup postMessage origin', () => {
    test('opener on another website can send only the listed events', async ({ page, context, baseURL }) => {
        const popup = await openPopup(page, context, `${EMBEDDING_ORIGIN}/`, new URL('/chat/start', baseURL).toString());
        await popup.waitForFunction(() => (window as any).lhcChat && (window as any).lhcHelperfunctions);

        // The opener is the referer, that alone must not make it trusted
        expect(await popup.evaluate(() => (window as any).lhcChat.domain_lhc)).toBe('embedding.test');

        await popup.evaluate((watched) => {
            const w = window as any;
            w.e2eSeen = [];
            watched.forEach((name) => w.lhcHelperfunctions.eventEmitter.addListener(name, () => { w.e2eSeen.push(name); }));
        }, WATCHED);

        const messages = [
            ...Object.entries(REFUSED_FROM_OPENER).map(([name, args]) => lhcEvent(name, args)),
            // Messages are delivered in order: once these are seen, the ones above were already processed
            lhcEvent('focus_changed', [{ status: true }]),
            lhcEvent('jsVars', [{ e2e_var: 'value' }, []]),
        ];
        await page.evaluate((list) => list.forEach((data) => (window as any).e2ePopup.postMessage(data, '*')), messages);

        await expect.poll(() => popup.evaluate(() => (window as any).e2eSeen)).toContain('jsVars');
        expect(await popup.evaluate(() => (window as any).e2eSeen)).toEqual(['focus_changed', 'jsVars']);
    });

    test('popup page itself is not restricted', async ({ page }) => {
        await page.goto('/chat/start');
        await page.waitForFunction(() => (window as any).lhcChat && (window as any).lhcHelperfunctions);

        const seen = await page.evaluate((data) => {
            const w = window as any;
            const events: string[] = [];
            w.lhcHelperfunctions.eventEmitter.addListener('attr_set', () => { events.push('attr_set'); });
            w.dispatchEvent(new MessageEvent('message', { data, origin: w.origin }));
            return events;
        }, lhcEvent('attr_set', [MARKER]));

        expect(seen).toEqual(['attr_set']);
    });
});

/**
 * A popup does not accept `subcribedEvent` from its opener, so the subscribe options must
 * not be shown there. In the widget they stay.
 *
 * Notifications are off in the fixtures, so the options are added to the server responses
 * with the markup of notifications_subscribe.tpl.php and quick_replies.tpl.php.
 */
test.describe('Subscribe to notifications', () => {
    const STATUS_ICON = '<i role="button" title="E2E subscribe icon" onclick="notificationsLHC.sendNotification()" class="material-icons">&#xf118;</i>';
    const QUICK_REPLIES = '<div class="meta-message"><ul class="quick-replies list-inline">'
        + '<li class="list-inline-item"><button type="button" data-id="1" class="btn btn-bot" onclick=\'$(this).attr("disabled","disabled").text("Subscribing...");notificationsLHC.sendNotification();\'>E2E subscribe</button></li>'
        + '<li class="list-inline-item"><button type="button" data-id="1" class="btn btn-bot" onclick="lhinst.buttonClicked()">E2E other</button></li></ul></div>';

    test.beforeEach(async ({ context }) => {
        await context.route('**/widgetrestapi/checkchatstatus', async (route) => {
            const response = await route.fetch();
            await route.fulfill({ response, json: { ...await response.json(), result: `<div>E2E status ${STATUS_ICON}</div>` } });
        });
        await context.route('**/widgetrestapi/fetchmessages', async (route) => {
            const response = await route.fetch();
            const json = await response.json();
            await route.fulfill({ response, json: json.messages ? { ...json, messages: json.messages + QUICK_REPLIES } : json });
        });
    });

    /** Starts a chat and waits for everything around the subscribe options. */
    async function startChat(app: Page | FrameLocator) {
        await app.getByRole('textbox', { name: 'Type your message here...' }).fill('E2E notifications');
        await app.getByTitle('Start a chat').click();
        await expect(app.getByText('E2E status')).toBeVisible();
        await expect(app.getByRole('button', { name: 'E2E other' }).first()).toBeVisible();
    }

    test('options are hidden in a popup', async ({ page, context, baseURL }) => {
        const popup = await openPopup(page, context, `${EMBEDDING_ORIGIN}/`, new URL('/chat/start/(department)/1', baseURL).toString());
        await startChat(popup);
        await expect(popup.getByTitle('E2E subscribe icon')).toHaveCount(0);
        await expect(popup.getByRole('button', { name: 'E2E subscribe' })).toHaveCount(0);
    });

    test('options are shown in the widget', async ({ page }) => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');
        await page.goto(demoUrl(), { waitUntil: 'domcontentloaded' });
        await page.locator('#lhc_status_widget_v2').click();
        const widget = page.frameLocator('#lhc_widget_v2');
        await startChat(widget);
        await expect(widget.getByTitle('E2E subscribe icon')).toBeVisible();
        await expect(widget.getByRole('button', { name: 'E2E subscribe' }).first()).toBeVisible();
    });
});
