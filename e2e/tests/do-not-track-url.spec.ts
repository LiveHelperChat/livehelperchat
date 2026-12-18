import { test, expect, type Page, type APIRequestContext, type Request } from '@playwright/test';

/**
 * Embed option `do_not_track_url` (`LHC_API.args.do_not_track_url = true`).
 *
 * Websites put session tokens, logins and password reset keys into page URLs
 * (`/deposit?authToken=...`, `/update-password?key=...`). With the option on, the
 * widget sends and LHC stores only the page address: query string, hash and
 * `;path` parameters are dropped from
 *   - what the widget sends (`l`, `r`, `ses_ref`, `URLRefer`) plus `dnt=1`,
 *   - what the server stores for the visitor (`current_page`, `referrer`, the
 *     `init` attribute) and the chat (`referrer`, `session_referrer`), also when
 *     it falls back to the HTTP Referer header.
 * Without the option the full URL is kept as before.
 *
 * The demo page is opened with secret markers in its query string and hash and
 * with a referrer that carries one too. Stored values are read back with the
 * REST API (`restapi/chat/<id>?attr=online_user`) using the operator credentials
 * from e2e/.env, so no admin session is needed.
 *
 * Runs in the `chromium-anonymous` project via the E2E_SECRET demo page bypass.
 */
const demoSecret = process.env.E2E_SECRET;
const apiUsername = process.env.LHC_USERNAME ?? 'admin';
const apiPassword = process.env.LHC_PASSWORD ?? 'admin';

// Department 1: default start chat settings, nothing required
const DEPARTMENT_ID = 1;
const DEMO_PATH = `/site_admin/chat/demo/(department)/${DEPARTMENT_ID}`;

// Every secret marker starts with this prefix, so a single search finds any leak
const SECRET = 'E2ESECRET';
const PAGE_QUERY = `authToken=${SECRET}-TOKEN-0123456789abcdef&login=${SECRET}-LOGIN`;
const PAGE_HASH = `#key=${SECRET}-RESET-KEY`;
const REFERRER_PATH = '/e2e-landing';
const REFERRER_QUERY = `?ref_token=${SECRET}-REFERRER`;

const demoUrl = () =>
    `${DEMO_PATH}?e2e_secret=${encodeURIComponent(demoSecret ?? '')}&${PAGE_QUERY}${PAGE_HASH}`;

const widget = (page: Page) => page.frameLocator('#lhc_widget_v2');

/**
 * `l` and `r` are URI-encoded by the widget before the query string is built (the server
 * `rawurldecode`s them), so they are encoded twice on the wire.
 */
const widgetParam = (url: URL, name: string) => {
    const value = url.searchParams.get(name);
    return value === null ? null : decodeURIComponent(value);
};

/** URL as the widget sends it: without scheme (`//host/path...`) */
const schemeless = (url: string) => url.replace(/^https?:/i, '');

/**
 * The demo page assigns `LHC_API.args = {...}` inline before loading the widget.
 * A setter on `LHC_API.args` merges the extra arguments into that object, the same
 * as a website that defines them in its own embed code.
 */
async function injectArgs(page: Page, extraArgs: Record<string, string | number | boolean>) {
    await page.addInitScript((extra) => {
        const api: Record<string, unknown> = {};
        let stored: Record<string, unknown> = {};
        Object.defineProperty(api, 'args', {
            configurable: true,
            enumerable: true,
            get: () => stored,
            set: (value: Record<string, unknown>) => {
                stored = Object.assign(value, extra);
            },
        });
        (window as unknown as { LHC_API: unknown }).LHC_API = api;
    }, extraArgs);
}

type CapturedRequest = { url: string; body: string };

/**
 * Every request the widget (loader, iframe, XHR) makes to LHC: URL and body.
 * The demo page navigation itself is skipped: its URL is the website page carrying the secrets.
 */
function captureRequests(page: Page, origin: string): CapturedRequest[] {
    const captured: CapturedRequest[] = [];
    page.on('request', (request: Request) => {
        const isPageNavigation = request.isNavigationRequest() && request.frame() === page.mainFrame();
        if (request.url().startsWith(origin) && !isPageNavigation) {
            captured.push({ url: request.url(), body: request.postData() ?? '' });
        }
    });
    return captured;
}

/**
 * Opens the demo page (with secrets in query string, hash and referrer), starts a chat
 * and returns its id, the settings request and what the page itself sees as URL / referrer.
 */
async function startChat(page: Page, baseURL: string, extraArgs: Record<string, string | number | boolean>, text: string) {
    await injectArgs(page, extraArgs);

    const settingsRequest = page.waitForRequest((req) => req.url().includes('/widgetrestapi/settings'));
    await page.goto(demoUrl(), { referer: `${baseURL}${REFERRER_PATH}${REFERRER_QUERY}` });
    const settings = new URL((await settingsRequest).url());

    const pageInfo = await page.evaluate(() => ({ href: window.location.href, referrer: document.referrer }));
    // Same origin referrer, so the browser keeps its query string: the widget has something to strip
    expect(pageInfo.referrer).toContain(`${REFERRER_PATH}${REFERRER_QUERY}`);

    await page.locator('#lhc_status_widget_v2').click();
    const frame = widget(page);
    const input = frame.getByRole('textbox', { name: 'Type your message here...' });
    await expect(input).toBeVisible();
    await input.click();
    await input.fill(text);

    const [response] = await Promise.all([
        page.waitForResponse((resp) => resp.url().includes('/widgetrestapi/submitonline')),
        frame.getByTitle('Start a chat').click(),
    ]);

    expect(response.ok()).toBe(true);
    const result = (await response.json()) as {
        success: boolean;
        errors?: Record<string, string>;
        chatData?: { id: number; hash: string };
    };
    expect(result.errors ?? {}, 'chat start should not return errors').toEqual({});
    expect(result.success).toBe(true);
    expect(result.chatData?.id).toBeGreaterThan(0);

    return { chatId: (result.chatData as { id: number }).id, settings, pageInfo };
}

type StoredUrls = {
    chatReferrer: string;
    chatSessionReferrer: string;
    visitorCurrentPage: string;
    visitorReferrer: string;
    visitorInit: string;
};

const apiHeaders = () => ({
    Authorization: 'Basic ' + Buffer.from(`${apiUsername}:${apiPassword}`).toString('base64'),
});

/** Page / referrer URLs LHC stored for the chat and its visitor (`restapi/chat/<id>?attr=online_user`) */
async function fetchStoredUrls(request: APIRequestContext, chatId: number): Promise<StoredUrls> {
    const response = await request.get(`/restapi/chat/${chatId}?attr=online_user`, { headers: apiHeaders() });
    expect(response.ok()).toBe(true);

    const body = (await response.json()) as { error: boolean; result?: Record<string, unknown> | string };
    expect(body.error, `restapi/chat failed: ${typeof body.result === 'string' ? body.result : ''}`).toBe(false);

    const chat = body.result as Record<string, unknown>;
    const visitor = (chat.online_user ?? {}) as Record<string, unknown>;
    expect(Number(visitor.id ?? 0), 'chat should be linked to an online visitor').toBeGreaterThan(0);

    let visitorInit = '';
    try {
        const attrs = JSON.parse(String(visitor.online_attr ?? '')) as Record<string, unknown>;
        visitorInit = String(attrs.init ?? '');
    } catch {
        visitorInit = '';
    }

    return {
        chatReferrer: String(chat.referrer ?? ''),
        chatSessionReferrer: String(chat.session_referrer ?? ''),
        visitorCurrentPage: String(visitor.current_page ?? ''),
        visitorReferrer: String(visitor.referrer ?? ''),
        visitorInit,
    };
}

test.describe('do_not_track_url', () => {
    test.beforeEach(() => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');
    });

    test('enabled: widget sends and LHC stores the page address only', async ({ page, request, baseURL }) => {
        const origin = new URL(baseURL as string).origin;
        const captured = captureRequests(page, origin);

        const { chatId, settings, pageInfo } = await startChat(page, origin, { do_not_track_url: true }, 'DNT enabled');

        // The page really carries the secrets: the widget had something to strip
        expect(pageInfo.href).toContain(`${SECRET}-TOKEN`);
        expect(pageInfo.href).toContain(`${SECRET}-RESET-KEY`);

        const pageAddress = schemeless(`${origin}${DEMO_PATH}`);

        // What the widget sends
        expect(settings.searchParams.get('dnt')).toBe('1');
        expect(widgetParam(settings, 'l')).toBe(pageAddress);
        expect(widgetParam(settings, 'r')).toBe(schemeless(`${origin}${REFERRER_PATH}`));

        const leaks = captured.filter((req) => decodeURIComponent(req.url + ' ' + req.body).includes(SECRET));
        expect(leaks.map((req) => req.url), 'no request to LHC may carry a secret from the page URL or referrer').toEqual([]);

        // What LHC stores
        const stored = await fetchStoredUrls(request, chatId);
        for (const [field, value] of Object.entries(stored)) {
            expect(value, `${field} must not contain a secret`).not.toContain(SECRET);
            expect(value, `${field} must not contain a query string`).not.toMatch(/[?#;]/);
        }
        expect(stored.chatReferrer).toBe(pageAddress);
        expect(stored.visitorCurrentPage).toBe(pageAddress);
        expect(stored.visitorInit).toContain(pageAddress);
        expect(stored.visitorReferrer).toBe(schemeless(`${origin}${REFERRER_PATH}`));
        expect(stored.chatSessionReferrer).toBe(schemeless(`${origin}${REFERRER_PATH}`));
    });

    test('disabled: full page URL is sent and stored as before', async ({ page, request, baseURL }) => {
        const origin = new URL(baseURL as string).origin;
        const captured = captureRequests(page, origin);

        const { chatId, settings, pageInfo } = await startChat(page, origin, {}, 'DNT disabled');

        const fullPage = schemeless(pageInfo.href);

        // What the widget sends
        expect(settings.searchParams.get('dnt')).toBeNull();
        expect(widgetParam(settings, 'l')).toBe(fullPage);
        expect(captured.some((req) => decodeURIComponent(req.url).includes(`${SECRET}-TOKEN`))).toBe(true);

        // What LHC stores
        const stored = await fetchStoredUrls(request, chatId);
        expect(stored.visitorCurrentPage).toContain(`authToken=${SECRET}-TOKEN`);
        expect(stored.visitorInit).toContain(`authToken=${SECRET}-TOKEN`);
        expect(stored.chatReferrer).toContain(`authToken=${SECRET}-TOKEN`);
        expect(widgetParam(settings, 'r')).toBe(schemeless(pageInfo.referrer));
        expect(stored.visitorReferrer).toContain(`ref_token=${SECRET}-REFERRER`);
        expect(stored.chatSessionReferrer).toContain(`ref_token=${SECRET}-REFERRER`);
    });
});
