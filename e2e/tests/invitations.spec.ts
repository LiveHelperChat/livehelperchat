import { test, expect, type Page, type APIRequestContext, type Response } from '@playwright/test';

/**
 * Proactive invitations flow.
 *
 *   settings        assigns an invitation to the visitor (`invitation_id`)
 *   checkinvitation tells the widget which invitation to show, or which dynamic
 *                   invitations to arm (mouse out, idle)
 *   getinvitation   returns the invitation text and writes it into the visitor's
 *                   `operator_message`
 *   submitonline    starts the chat with the invitation text as the first message
 *
 * The visitor names the invitation in `getinvitation` and `submitonline`. Only the
 * invitation assigned by the server or offered by `checkinvitation` may be used: an
 * arbitrary id let a visitor read any invitation text, including a returning
 * visitor message filled with the nick from the visitor's last chat, and start a
 * chat with any invitation's message and bot trigger.
 *
 * Fixture invitations (`lhc_web/tests/fixtures/schema.sql`) each have their own tag,
 * so they are offered only to a widget embedded with that tag:
 *   1 `e2e_inv_default` assigned on page load
 *   2 `e2e_inv_hidden`  never offered, its text must never reach a visitor
 *   3 `e2e_inv_dynamic` dynamic invitation shown when the mouse leaves the page
 *   4 `e2e_inv_addtag`  shown after the site adds its tag with
 *                       `window.$_LHC.eventListener.emitEvent('addTag', ['e2e_inv_addtag'])`
 *
 * Runs in the `chromium-anonymous` project via the E2E_SECRET demo page bypass.
 * Chat messages are read back with the REST API using LHC_USERNAME / LHC_PASSWORD.
 */
const demoSecret = process.env.E2E_SECRET;
const apiUsername = process.env.LHC_USERNAME ?? 'admin';
const apiPassword = process.env.LHC_PASSWORD ?? 'admin';

const DEPARTMENT_ID = 1;

const INV_DEFAULT = { id: 1, tag: 'e2e_inv_default', message: 'E2E default invitation: can we help you?' };
const INV_HIDDEN = { id: 2, marker: 'E2E-HIDDEN' };
const INV_DYNAMIC = { id: 3, tag: 'e2e_inv_dynamic', message: 'E2E dynamic invitation: leaving already?' };
const INV_ADD_TAG = { id: 4, tag: 'e2e_inv_addtag', message: 'E2E tag invitation: found what you need?' };
// No invitation uses this tag
const TAG_NO_INVITATION = 'e2e_inv_none';

const demoUrl = () => `/site_admin/chat/demo/(department)/${DEPARTMENT_ID}?e2e_secret=${encodeURIComponent(demoSecret ?? '')}`;

const widget = (page: Page) => page.frameLocator('#lhc_widget_v2');

const apiHeaders = () => ({
    Authorization: 'Basic ' + Buffer.from(`${apiUsername}:${apiPassword}`).toString('base64'),
});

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

type CheckInvitation = {
    status: boolean;
    vid_id: number;
    invitation?: number | boolean;
    dynamic?: Array<{ id: number; type: number }>;
};

type Invitation = {
    status: boolean;
    message?: string;
    invitation_id?: number;
    chat_id?: number;
    chat_hash?: string;
};

type Visitor = {
    vid: string;
    vidId: number;
    check: CheckInvitation;
    /** `widgetrestapi/getinvitation` URL the widget uses (same base and language prefix as checkinvitation) */
    getInvitationUrl: string;
};

const isWidgetCall = (name: string) => (response: Response) =>
    response.url().includes(`/widgetrestapi/${name}`) && response.request().method() !== 'OPTIONS';

/** Opens the demo page with the widget tag and returns the visitor as `checkinvitation` saw it */
async function openDemo(page: Page, tag: string): Promise<Visitor> {
    await injectArgs(page, { tag });

    const checkResponse = page.waitForResponse(isWidgetCall('checkinvitation'));
    await page.goto(demoUrl());
    const response = await checkResponse;
    expect(response.ok()).toBe(true);

    const url = new URL(response.url());
    const check = (await response.json()) as CheckInvitation;
    const vid = url.searchParams.get('vid') ?? '';

    expect(vid, 'checkinvitation is called with the visitor vid').not.toBe('');
    expect(url.searchParams.get('tag')).toBe(tag);
    expect(check.vid_id).toBeGreaterThan(0);

    return {
        vid,
        vidId: check.vid_id,
        check,
        getInvitationUrl: `${url.origin}${url.pathname.replace('/widgetrestapi/checkinvitation', '/widgetrestapi/getinvitation')}`,
    };
}

/** Calls `widgetrestapi/getinvitation` the way the widget does (JSON body) */
async function getInvitation(request: APIRequestContext, visitor: Visitor, payload: Record<string, unknown>): Promise<Invitation> {
    const response = await request.post(visitor.getInvitationUrl, {
        data: JSON.stringify(payload),
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    });
    expect(response.ok()).toBe(true);
    return (await response.json()) as Invitation;
}

/** Texts of all messages stored for the chat (`restapi/fetchchatmessages`) */
async function fetchMessages(request: APIRequestContext, chatId: number): Promise<string[]> {
    const response = await request.get(`/restapi/fetchchatmessages?chat_id=${chatId}`, { headers: apiHeaders() });
    expect(response.ok()).toBe(true);

    const body = (await response.json()) as { error: boolean; result: { messages: Array<{ msg: string }> } | string };
    expect(body.error, `fetchchatmessages failed: ${typeof body.result === 'string' ? body.result : ''}`).toBe(false);
    return (body.result as { messages: Array<{ msg: string }> }).messages.map((message) => message.msg);
}

/** Opens the demo page without a tag, the way a site that adds tags later embeds the widget */
async function openDemoWithoutTag(page: Page): Promise<CheckInvitation> {
    const checkResponse = page.waitForResponse(isWidgetCall('checkinvitation'));
    await page.goto(demoUrl());
    const response = await checkResponse;
    expect(new URL(response.url()).searchParams.get('tag') ?? '').toBe('');

    // `$_LHC` is the public API of the widget script
    await page.waitForFunction(() => {
        const lhc = (window as unknown as { $_LHC?: { eventListener?: unknown } }).$_LHC;
        return !!lhc && !!lhc.eventListener;
    });

    return (await response.json()) as CheckInvitation;
}

/**
 * Adds a tag the way a website does, `window.$_LHC.eventListener.emitEvent('addTag', [tag])`,
 * and returns the `checkinvitation` the widget makes for it: the tags it sent and the answer.
 */
async function addTag(page: Page, tag: string): Promise<{ tags: string; check: CheckInvitation }> {
    const checkResponse = page.waitForResponse(isWidgetCall('checkinvitation'));

    await page.evaluate((tagAdded) => {
        const lhc = (window as unknown as { $_LHC: { eventListener: { emitEvent: (event: string, args: unknown[]) => void } } }).$_LHC;
        lhc.eventListener.emitEvent('addTag', [tagAdded]);
    }, tag);

    const response = await checkResponse;
    expect(response.ok()).toBe(true);

    return {
        tags: new URL(response.url()).searchParams.get('tag') ?? '',
        check: (await response.json()) as CheckInvitation,
    };
}

/** Closes the shown invitation with its close button, the server marks it as seen */
async function closeInvitation(page: Page) {
    const closed = page.waitForResponse((response) => response.url().includes('/chat/chatwidgetclosed'));
    await widget(page).locator('#invitation-close-btn').click();
    expect((await closed).ok()).toBe(true);
    await expect(widget(page).locator('.inv-msg-cnt')).toBeHidden();
}

/** Opens the widget from the shown invitation and starts a chat, returns the chat id */
async function startChatFromInvitation(page: Page, text: string): Promise<number> {
    const frame = widget(page);
    await frame.locator('#proactive-wrapper').click();

    const input = frame.getByRole('textbox', { name: 'Type your message here...' });
    await expect(input).toBeVisible();
    await input.click();
    await input.fill(text);

    const [response] = await Promise.all([
        page.waitForResponse(isWidgetCall('submitonline')),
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

    return (result.chatData as { id: number }).id;
}

test.describe('Proactive invitations', () => {
    test.beforeEach(() => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');
    });

    test('assigned invitation is shown and becomes the first message of the chat', async ({ page, request }) => {
        const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));

        const visitor = await openDemo(page, INV_DEFAULT.tag);
        expect(visitor.check.invitation, 'checkinvitation returns the assigned invitation').toBe(INV_DEFAULT.id);

        // The widget asks for exactly that invitation and gets its text
        const response = await widgetGetInvitation;
        expect(JSON.parse(response.request().postData() ?? '{}')).toMatchObject({ invitation: INV_DEFAULT.id, vid: visitor.vid });
        const invitation = (await response.json()) as Invitation;
        expect(invitation.status).toBe(true);
        expect(invitation.invitation_id).toBe(INV_DEFAULT.id);
        expect(invitation.message).toBe(INV_DEFAULT.message);
        expect(invitation.chat_id, 'no chat is handed out with an invitation').toBeUndefined();

        await expect(widget(page).locator('.inv-msg-cnt')).toHaveText(INV_DEFAULT.message);

        const chatId = await startChatFromInvitation(page, 'E2E reply to the default invitation');

        const messages = await fetchMessages(request, chatId);
        expect(messages).toContain(INV_DEFAULT.message);
        expect(messages).toContain('E2E reply to the default invitation');
    });

    test('dynamic invitation is armed by checkinvitation and shown on mouse out', async ({ page }) => {
        const visitor = await openDemo(page, INV_DYNAMIC.tag);

        expect(visitor.check.invitation, 'nothing is assigned on page load').toBeUndefined();
        expect(visitor.check.dynamic ?? []).toEqual([expect.objectContaining({ id: INV_DYNAMIC.id, type: 1 })]);

        const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));

        // The mouse leaves the page
        await page.evaluate(() => {
            document.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, relatedTarget: null }));
        });

        const response = await widgetGetInvitation;
        expect(JSON.parse(response.request().postData() ?? '{}')).toMatchObject({ invitation: INV_DYNAMIC.id });
        const invitation = (await response.json()) as Invitation;
        expect(invitation.invitation_id).toBe(INV_DYNAMIC.id);
        expect(invitation.message).toBe(INV_DYNAMIC.message);

        await expect(widget(page).locator('.inv-msg-cnt')).toHaveText(INV_DYNAMIC.message);
    });

    test('getinvitation refuses an invitation that was not offered to the visitor', async ({ page, request }) => {
        const visitor = await openDemo(page, TAG_NO_INVITATION);

        expect(visitor.check.invitation).toBeUndefined();
        expect(visitor.check.dynamic ?? []).toEqual([]);

        for (const invitationId of [INV_HIDDEN.id, String(INV_HIDDEN.id), INV_DEFAULT.id, INV_DYNAMIC.id]) {
            const invitation = await getInvitation(request, visitor, {
                vid: visitor.vid,
                vid_id: visitor.vidId,
                invitation: invitationId,
            });

            expect(invitation.status).toBe(true);
            expect(invitation.invitation_id, `invitation ${invitationId} must not be assigned`).toBe(0);
            expect(invitation.message ?? '', `invitation ${invitationId} text must not be returned`).toBe('');
        }
    });

    test('getinvitation keeps the assigned invitation when another one is requested', async ({ page, request }) => {
        const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));
        const visitor = await openDemo(page, INV_DEFAULT.tag);
        await widgetGetInvitation;

        const invitation = await getInvitation(request, visitor, {
            vid: visitor.vid,
            vid_id: visitor.vidId,
            invitation: INV_HIDDEN.id,
        });

        expect(invitation.invitation_id).toBe(INV_DEFAULT.id);
        expect(invitation.message).toBe(INV_DEFAULT.message);
        expect(JSON.stringify(invitation)).not.toContain(INV_HIDDEN.marker);
    });

    test('getinvitation answers only the visitor holding the vid', async ({ page, request }) => {
        const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));
        const visitor = await openDemo(page, INV_DEFAULT.tag);
        await widgetGetInvitation;

        // `vid_id` alone, a JSON `true` vid (loosely equal to any string) or someone else's vid
        for (const vid of [undefined, true, 1, '', 'e2e-not-this-visitor-0123456789', visitor.vid.toUpperCase()]) {
            const invitation = await getInvitation(request, visitor, { vid, vid_id: visitor.vidId, invitation: INV_DEFAULT.id });
            expect(invitation, `vid ${JSON.stringify(vid)} must be refused`).toEqual({ status: false });
        }

        const own = await getInvitation(request, visitor, { vid: visitor.vid, vid_id: visitor.vidId, invitation: INV_DEFAULT.id });
        expect(own.status).toBe(true);
        expect(own.message).toBe(INV_DEFAULT.message);
    });

    test('a chat started with an invitation the visitor was not shown does not get its message', async ({ page, request }) => {
        // Visitor without any invitation: the server would fall back to the named invitation's text
        const visitor = await openDemo(page, TAG_NO_INVITATION);
        expect(visitor.check.invitation).toBeUndefined();

        let forged = false;
        await page.route('**/widgetrestapi/submitonline', async (route) => {
            const body = JSON.parse(route.request().postData() ?? '{}') as Record<string, unknown>;
            expect(body.invitation_id, 'the widget sends no invitation').toBeUndefined();
            body.invitation_id = INV_HIDDEN.id;
            forged = true;
            await route.continue({ postData: JSON.stringify(body) });
        });

        await page.locator('#lhc_status_widget_v2').click();
        const frame = widget(page);
        const input = frame.getByRole('textbox', { name: 'Type your message here...' });
        await expect(input).toBeVisible();
        await input.click();
        await input.fill('E2E forged invitation');

        const [response] = await Promise.all([
            page.waitForResponse(isWidgetCall('submitonline')),
            frame.getByTitle('Start a chat').click(),
        ]);
        expect(forged).toBe(true);
        const result = (await response.json()) as { success: boolean; chatData?: { id: number } };
        expect(result.success).toBe(true);

        const messages = await fetchMessages(request, (result.chatData as { id: number }).id);
        expect(messages).toContain('E2E forged invitation');
        expect(messages.join('\n')).not.toContain(INV_HIDDEN.marker);
    });

    test.describe('addTag', () => {
        test('adding a tag shows the invitation for that tag', async ({ page }) => {
            const initial = await openDemoWithoutTag(page);
            expect(initial.invitation, 'no invitation before the tag is added').toBeUndefined();

            const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));
            const { tags, check } = await addTag(page, `${INV_ADD_TAG.tag}__reset`);

            expect(tags).toBe(`${INV_ADD_TAG.tag}__reset`);
            expect(check.invitation).toBe(INV_ADD_TAG.id);

            const response = await widgetGetInvitation;
            expect(JSON.parse(response.request().postData() ?? '{}')).toMatchObject({ invitation: INV_ADD_TAG.id });
            expect(((await response.json()) as Invitation).message).toBe(INV_ADD_TAG.message);

            await expect(widget(page).locator('.inv-msg-cnt')).toHaveText(INV_ADD_TAG.message);
        });

        test('a closed invitation stays closed when the same tag is added again', async ({ page }) => {
            await openDemoWithoutTag(page);

            const first = await addTag(page, INV_ADD_TAG.tag);
            expect(first.check.invitation).toBe(INV_ADD_TAG.id);
            await expect(widget(page).locator('.inv-msg-cnt')).toHaveText(INV_ADD_TAG.message);

            await closeInvitation(page);

            const again = await addTag(page, INV_ADD_TAG.tag);
            expect(again.tags).toBe(`${INV_ADD_TAG.tag},${INV_ADD_TAG.tag}`);
            expect(again.check.invitation, 'the visitor has seen the invitation').toBeUndefined();
            await expect(widget(page).locator('.inv-msg-cnt')).toBeHidden();
        });

        test('`__reset` shows a closed invitation again', async ({ page }) => {
            await openDemoWithoutTag(page);

            const tag = `${INV_ADD_TAG.tag}__reset`;

            const first = await addTag(page, tag);
            expect(first.check.invitation).toBe(INV_ADD_TAG.id);
            await expect(widget(page).locator('.inv-msg-cnt')).toHaveText(INV_ADD_TAG.message);

            await closeInvitation(page);

            const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));
            const again = await addTag(page, tag);
            expect(again.tags).toBe(`${tag},${tag}`);
            expect(again.check.invitation, '__reset clears the seen invitation').toBe(INV_ADD_TAG.id);

            const response = await widgetGetInvitation;
            expect(((await response.json()) as Invitation).message).toBe(INV_ADD_TAG.message);
            await expect(widget(page).locator('.inv-msg-cnt')).toHaveText(INV_ADD_TAG.message);
        });

        test('an invitation for another tag cannot be requested after addTag', async ({ page, request }) => {
            await openDemoWithoutTag(page);
            const widgetGetInvitation = page.waitForResponse(isWidgetCall('getinvitation'));
            await addTag(page, `${INV_ADD_TAG.tag}__reset`);

            const shown = await widgetGetInvitation;
            const payload = JSON.parse(shown.request().postData() ?? '{}') as { vid: string; vid_id: number };

            const invitation = await getInvitation(
                request,
                { vid: payload.vid, vidId: payload.vid_id, check: { status: true, vid_id: payload.vid_id }, getInvitationUrl: shown.url() },
                { vid: payload.vid, vid_id: payload.vid_id, invitation: INV_HIDDEN.id },
            );

            expect(invitation.invitation_id).toBe(INV_ADD_TAG.id);
            expect(invitation.message).toBe(INV_ADD_TAG.message);
            expect(JSON.stringify(invitation)).not.toContain(INV_HIDDEN.marker);
        });
    });
});
