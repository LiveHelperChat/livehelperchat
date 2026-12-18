import { test, expect, type Page, type APIRequestContext } from '@playwright/test';
import crypto from 'node:crypto';

/**
 * Start chat settings -> Custom JS attributes -> protected arguments.
 *
 * A protected widget argument (`LHC_API.args.*`) is accepted only as an encrypted
 * token: AES-256-GCM (v2), with an unexpired `__varex` timestamp, and bound to the
 * argument name (the argument name is the AAD). Anything else is ignored, as if the
 * argument was not passed at all.
 *
 * Fixture data (lhc_web/tests/fixtures/schema.sql):
 *   - department 4 "Protected widget arguments" (hidden, priority 0)
 *   - start chat settings 2 for department 4 hold ENCRYPTION_KEY and protect
 *     `priority`, `operator`, `subject_id`, `bot_id` and `trigger_id`
 *   - subject 1 "E2E protected subject"
 *   - bot 1 "IntroBot" with trigger 2 "E2E protected trigger" (can be passed as
 *     argument), which writes TRIGGER_MESSAGE
 *   - trigger 3 "E2E trigger args" (can be passed as argument) writes
 *     "E2E trigger args: one=[{message_invisible_1}] two=[{message_invisible_2}]"
 *   - department 4 also protects `trigger_args`: every value is encrypted on its
 *     own, bound to its slot name (`message_invisible_1` ... `message_invisible_10`)
 *
 * Server side effects are read with the REST API (`restapi/chat`,
 * `restapi/fetchchatmessages`) using the operator credentials from e2e/.env, so
 * the spec itself needs no admin session.
 *
 * Runs in the `chromium-anonymous` project via the E2E_SECRET demo page bypass.
 */
const demoSecret = process.env.E2E_SECRET;
const apiUsername = process.env.LHC_USERNAME ?? 'admin';
const apiPassword = process.env.LHC_PASSWORD ?? 'admin';

const DEPARTMENT_ID = 4;
const DEPARTMENT_PRIORITY = 0;
// Department 1 uses the global start chat settings, which protect no arguments.
const UNPROTECTED_DEPARTMENT_ID = 1;
const OPERATOR_ID = 1;
const SUBJECT_ID = 1;
const BOT_ID = 1;
const TRIGGER_ID = 2;
// Longer than 20 characters: shorter visitor ids are always replaced by a random one
// (erLhcoreClassModelChatOnlineUser::handleRequest), protected or not.
const PLAIN_UUID = 'customer-uuid-plain-0000000042';
const TRIGGER_MESSAGE = 'E2E protected trigger message';
const TRIGGER_ARGS_ID = 3;
const TRIGGER_ARGS_PREFIX = 'E2E trigger args:';
const STATUS_BOT_CHAT = 5;
const ENCRYPTION_KEY = 'e2e-protected-widget-args-key-0123456789abcdef';

const demoUrl = (departmentId = DEPARTMENT_ID) =>
    `/site_admin/chat/demo/(department)/${departmentId}?e2e_secret=${encodeURIComponent(demoSecret ?? '')}`;

const now = () => Math.floor(Date.now() / 1000);
const validUntil = () => now() + 3600;

/**
 * Same format as lhSecurity::encrypt() (lhc_web/lib/core/lhexternal/lhsecurity.php):
 * "v2:" . base64(iv[12] . tag[16] . ciphertext), AES-256-GCM, key = sha256(key),
 * optional AAD = key binding identifier.
 */
function lhcEncrypt(value: string, key: string, aad = ''): string {
    const iv = crypto.randomBytes(12);
    const cipher = crypto.createCipheriv('aes-256-gcm', crypto.createHash('sha256').update(key).digest(), iv, {
        authTagLength: 16,
    });
    if (aad !== '') {
        cipher.setAAD(Buffer.from(aad, 'utf8'));
    }
    const encrypted = Buffer.concat([cipher.update(value, 'utf8'), cipher.final()]);
    return 'v2:' + Buffer.concat([iv, cipher.getAuthTag(), encrypted]).toString('base64');
}

/** Valid protected argument: expiry inside the value, argument name as key binding. */
const protect = (name: string, value: string | number) =>
    lhcEncrypt(`${value}__varex${validUntil()}`, ENCRYPTION_KEY, name);

const widget = (page: Page) => page.frameLocator('#lhc_widget_v2');

/**
 * The demo page assigns `LHC_API.args = {...}` inline before loading the widget.
 * A setter on `LHC_API.args` merges the extra arguments into that object, the same
 * as a website that defines them in its own embed code.
 */
async function injectArgs(page: Page, extraArgs: Record<string, string | number>) {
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

/** Opens the demo page and returns the visitor id (`vid`) the settings request resolved. */
async function loadWidget(page: Page, extraArgs: Record<string, string | number>, departmentId = DEPARTMENT_ID) {
    await injectArgs(page, extraArgs);

    const settingsResponse = page.waitForResponse((resp) => resp.url().includes('/widgetrestapi/settings'));
    await page.goto(demoUrl(departmentId));
    const response = await settingsResponse;
    expect(response.ok()).toBe(true);

    const body = (await response.json()) as { vid?: string };
    return { vid: body.vid ?? '', requestUrl: response.url() };
}

/**
 * Opens the widget, starts a chat and returns its id and hash.
 *
 * `apiData` is set the way a website does it, with
 * `window.$_LHC.eventListener.emitEvent('sendChildEvent', [{cmd: 'attr_set', arg: {attr: ['api_data'], ...}}])`,
 * and is sent as chat start fields.
 */
async function startChat(
    page: Page,
    extraArgs: Record<string, string | number>,
    text: string,
    departmentId = DEPARTMENT_ID,
    apiData?: Record<string, unknown>,
) {
    await loadWidget(page, extraArgs, departmentId);

    await page.locator('#lhc_status_widget_v2').click();
    const frame = widget(page);
    const input = frame.getByRole('textbox', { name: 'Type your message here...' });
    await expect(input).toBeVisible();

    if (apiData !== undefined) {
        await page.evaluate((data) => {
            const lhc = (window as unknown as {
                $_LHC: { eventListener: { emitEvent: (name: string, args: unknown[]) => void } };
            }).$_LHC;
            lhc.eventListener.emitEvent('sendChildEvent', [
                { cmd: 'attr_set', arg: { type: 'attr_set', attr: ['api_data'], data } },
            ]);
        }, apiData);
    }

    await input.click();
    await input.fill(text);

    const [request, response] = await Promise.all([
        page.waitForRequest((req) => req.url().includes('/widgetrestapi/submitonline')),
        page.waitForResponse((resp) => resp.url().includes('/widgetrestapi/submitonline')),
        frame.getByTitle('Start a chat').click(),
    ]);

    if (apiData !== undefined) {
        // The widget really sent the api_data, so the server decides what is kept.
        // Sent as a JSON string with a form content type, so postDataJSON() can't be used.
        const fields = (JSON.parse(request.postData() ?? '{}') as { fields?: Record<string, unknown> }).fields ?? {};
        expect(fields.trigger_args, 'api_data should be sent with the chat start').toEqual(apiData.trigger_args);
    }

    expect(response.ok()).toBe(true);
    const result = (await response.json()) as {
        success: boolean;
        errors?: Record<string, string>;
        chatData?: { id: number; hash: string };
    };
    expect(result.errors ?? {}, 'chat start should not return errors').toEqual({});
    expect(result.success).toBe(true);
    expect(result.chatData?.id).toBeGreaterThan(0);

    return result.chatData as { id: number; hash: string };
}

type ChatRecord = {
    id: number;
    dep_id: number;
    priority: number;
    user_id: number;
    gbot_id: number;
    status: number;
    subject_ids: Array<number | string>;
};

const apiHeaders = () => ({
    Authorization: 'Basic ' + Buffer.from(`${apiUsername}:${apiPassword}`).toString('base64'),
});

/** Reads the chat with the REST API (`restapi/chat/<id>`), including its subjects. */
async function fetchChat(request: APIRequestContext, chatId: number, departmentId = DEPARTMENT_ID): Promise<ChatRecord> {
    const response = await request.get(`/restapi/chat/${chatId}?attr=subject_ids`, { headers: apiHeaders() });
    expect(response.ok()).toBe(true);

    const body = (await response.json()) as { error: boolean; result?: ChatRecord | string };
    expect(body.error, `restapi/chat failed: ${typeof body.result === 'string' ? body.result : ''}`).toBe(false);
    const chat = body.result as ChatRecord;
    expect(Number(chat.dep_id)).toBe(departmentId);
    return chat;
}

/** Texts of all messages stored for the chat (`restapi/fetchchatmessages`). */
async function fetchMessages(request: APIRequestContext, chatId: number): Promise<string[]> {
    const response = await request.get(`/restapi/fetchchatmessages?chat_id=${chatId}`, { headers: apiHeaders() });
    expect(response.ok()).toBe(true);

    const body = (await response.json()) as { error: boolean; result: { messages: Array<{ msg: string }> } | string };
    expect(body.error, `fetchchatmessages failed: ${typeof body.result === 'string' ? body.result : ''}`).toBe(false);
    return (body.result as { messages: Array<{ msg: string }> }).messages.map((message) => message.msg);
}

test.describe('Protected widget arguments', () => {
    test.beforeEach(() => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');
    });

    test.describe('priority', () => {
        const cases: Array<{ title: string; priority: () => string | number; expected: number }> = [
            { title: 'plain value is ignored', priority: () => 7, expected: DEPARTMENT_PRIORITY },
            { title: 'valid encrypted value is applied', priority: () => protect('priority', 7), expected: 7 },
            {
                title: 'token bound to another argument is ignored',
                priority: () => protect('operator', 7),
                expected: DEPARTMENT_PRIORITY,
            },
            {
                title: 'token without key binding is ignored',
                priority: () => lhcEncrypt(`7__varex${validUntil()}`, ENCRYPTION_KEY),
                expected: DEPARTMENT_PRIORITY,
            },
            {
                title: 'token without expiry is ignored',
                priority: () => lhcEncrypt('7', ENCRYPTION_KEY, 'priority'),
                expected: DEPARTMENT_PRIORITY,
            },
            {
                title: 'expired token is ignored',
                priority: () => lhcEncrypt(`7__varex${now() - 60}`, ENCRYPTION_KEY, 'priority'),
                expected: DEPARTMENT_PRIORITY,
            },
            {
                title: 'token encrypted with a wrong key is ignored',
                priority: () =>
                    lhcEncrypt(`7__varex${validUntil()}`, 'wrong-key-wrong-key-wrong-key-wrong-key-0000', 'priority'),
                expected: DEPARTMENT_PRIORITY,
            },
        ];

        for (const { title, priority, expected } of cases) {
            test(title, async ({ page, request }) => {
                const chatData = await startChat(page, { priority: priority() }, `Priority: ${title}`);
                const chat = await fetchChat(request, chatData.id);
                expect(Number(chat.priority)).toBe(expected);
            });
        }
    });

    test.describe('operator', () => {
        test('plain value is ignored', async ({ page, request }) => {
            const chatData = await startChat(page, { operator: OPERATOR_ID }, 'Operator: plain value');
            const chat = await fetchChat(request, chatData.id);
            expect(Number(chat.user_id)).toBe(0);
        });

        test('valid encrypted value assigns the chat', async ({ page, request }) => {
            const chatData = await startChat(page, { operator: protect('operator', OPERATOR_ID) }, 'Operator: encrypted');
            const chat = await fetchChat(request, chatData.id);
            expect(Number(chat.user_id)).toBe(OPERATOR_ID);
        });

        test('token bound to another argument is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { operator: protect('priority', OPERATOR_ID) },
                'Operator: token for priority',
            );
            const chat = await fetchChat(request, chatData.id);
            expect(Number(chat.user_id)).toBe(0);
        });
    });

    test.describe('subject_id', () => {
        const subjectIds = (chat: ChatRecord) => (chat.subject_ids ?? []).map(Number);

        test('plain value is ignored', async ({ page, request }) => {
            const chatData = await startChat(page, { subject_id: SUBJECT_ID }, 'Subject: plain value');
            expect(subjectIds(await fetchChat(request, chatData.id))).toEqual([]);
        });

        test('valid encrypted value sets the chat subject', async ({ page, request }) => {
            const chatData = await startChat(page, { subject_id: protect('subject_id', SUBJECT_ID) }, 'Subject: encrypted');
            expect(subjectIds(await fetchChat(request, chatData.id))).toEqual([SUBJECT_ID]);
        });

        test('token bound to another argument is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { subject_id: protect('bot_id', SUBJECT_ID) },
                'Subject: token for bot_id',
            );
            expect(subjectIds(await fetchChat(request, chatData.id))).toEqual([]);
        });

        test('expired token is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { subject_id: lhcEncrypt(`${SUBJECT_ID}__varex${now() - 60}`, ENCRYPTION_KEY, 'subject_id') },
                'Subject: expired token',
            );
            expect(subjectIds(await fetchChat(request, chatData.id))).toEqual([]);
        });
    });

    test.describe('bot_id', () => {
        test('plain value is ignored', async ({ page, request }) => {
            const chatData = await startChat(page, { bot_id: BOT_ID }, 'Bot: plain value');
            const chat = await fetchChat(request, chatData.id);
            expect(Number(chat.gbot_id)).toBe(0);
            expect(Number(chat.status)).not.toBe(STATUS_BOT_CHAT);
        });

        test('valid encrypted value starts the chat with the bot', async ({ page, request }) => {
            const chatData = await startChat(page, { bot_id: protect('bot_id', BOT_ID) }, 'Bot: encrypted');
            const chat = await fetchChat(request, chatData.id);
            expect(Number(chat.gbot_id)).toBe(BOT_ID);
            expect(Number(chat.status)).toBe(STATUS_BOT_CHAT);
        });

        test('token bound to another argument is ignored', async ({ page, request }) => {
            const chatData = await startChat(page, { bot_id: protect('trigger_id', BOT_ID) }, 'Bot: token for trigger_id');
            expect(Number((await fetchChat(request, chatData.id)).gbot_id)).toBe(0);
        });

        test('token without expiry is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { bot_id: lhcEncrypt(String(BOT_ID), ENCRYPTION_KEY, 'bot_id') },
                'Bot: token without expiry',
            );
            expect(Number((await fetchChat(request, chatData.id)).gbot_id)).toBe(0);
        });
    });

    test.describe('trigger_id', () => {
        // A trigger runs only together with a bot, so the bot is always passed valid here.
        test('valid encrypted value executes the trigger', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { bot_id: protect('bot_id', BOT_ID), trigger_id: protect('trigger_id', TRIGGER_ID) },
                'Trigger: encrypted',
            );
            expect(await fetchMessages(request, chatData.id)).toContain(TRIGGER_MESSAGE);
        });

        test('plain value is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { bot_id: protect('bot_id', BOT_ID), trigger_id: TRIGGER_ID },
                'Trigger: plain value',
            );
            expect(Number((await fetchChat(request, chatData.id)).gbot_id)).toBe(BOT_ID);
            expect(await fetchMessages(request, chatData.id)).not.toContain(TRIGGER_MESSAGE);
        });

        test('token bound to another argument is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { bot_id: protect('bot_id', BOT_ID), trigger_id: protect('bot_id', TRIGGER_ID) },
                'Trigger: token for bot_id',
            );
            expect(await fetchMessages(request, chatData.id)).not.toContain(TRIGGER_MESSAGE);
        });

        test('expired token is ignored', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                {
                    bot_id: protect('bot_id', BOT_ID),
                    trigger_id: lhcEncrypt(`${TRIGGER_ID}__varex${now() - 60}`, ENCRYPTION_KEY, 'trigger_id'),
                },
                'Trigger: expired token',
            );
            expect(await fetchMessages(request, chatData.id)).not.toContain(TRIGGER_MESSAGE);
        });
    });

    test.describe('trigger_args', () => {
        // Bot and trigger are passed valid, so only the trigger_args values differ between cases.
        const botArgs = () => ({ bot_id: protect('bot_id', BOT_ID), trigger_id: protect('trigger_id', TRIGGER_ARGS_ID) });

        /** The trigger's message, with `{message_invisible_N}` replaced by the kept values. */
        async function triggerMessage(request: APIRequestContext, chatId: number) {
            const message = (await fetchMessages(request, chatId)).find((msg) => msg.startsWith(TRIGGER_ARGS_PREFIX));
            expect(message, 'trigger 3 should run').toBeDefined();
            return message as string;
        }

        test('valid encrypted values are used by the trigger', async ({ page, request }) => {
            const chatData = await startChat(page, botArgs(), 'Trigger args: encrypted', DEPARTMENT_ID, {
                trigger_args: {
                    '{message_invisible_1}': protect('message_invisible_1', 'Gold member'),
                    '{message_invisible_2}': protect('message_invisible_2', 'Order 1042'),
                },
            });
            expect(await triggerMessage(request, chatData.id)).toBe(
                `${TRIGGER_ARGS_PREFIX} one=[Gold member] two=[Order 1042]`,
            );
        });

        test('plain value is dropped, encrypted one is kept', async ({ page, request }) => {
            const chatData = await startChat(page, botArgs(), 'Trigger args: plain value', DEPARTMENT_ID, {
                trigger_args: {
                    '{message_invisible_1}': 'Forged plain value',
                    '{message_invisible_2}': protect('message_invisible_2', 'Order 1042'),
                },
            });
            const message = await triggerMessage(request, chatData.id);
            expect(message).not.toContain('Forged plain value');
            expect(message).toContain('two=[Order 1042]');
        });

        test('token issued for another slot is dropped', async ({ page, request }) => {
            const chatData = await startChat(page, botArgs(), 'Trigger args: moved token', DEPARTMENT_ID, {
                trigger_args: {
                    '{message_invisible_1}': protect('message_invisible_1', 'Slot one value'),
                    // A token the site issued for slot 1, moved by the visitor into slot 2.
                    '{message_invisible_2}': protect('message_invisible_1', 'Moved value'),
                },
            });
            const message = await triggerMessage(request, chatData.id);
            expect(message).toContain('one=[Slot one value]');
            expect(message).not.toContain('Moved value');
        });

        const droppedCases: Array<{ title: string; token: () => string }> = [
            { title: 'token bound to trigger_args is dropped', token: () => protect('trigger_args', 'Secret') },
            { title: 'token bound to another argument is dropped', token: () => protect('priority', 'Secret') },
            {
                title: 'token without expiry is dropped',
                token: () => lhcEncrypt('Secret', ENCRYPTION_KEY, 'message_invisible_1'),
            },
            {
                title: 'expired token is dropped',
                token: () => lhcEncrypt(`Secret__varex${now() - 60}`, ENCRYPTION_KEY, 'message_invisible_1'),
            },
            {
                title: 'token encrypted with a wrong key is dropped',
                token: () =>
                    lhcEncrypt(
                        `Secret__varex${validUntil()}`,
                        'wrong-key-wrong-key-wrong-key-wrong-key-0000',
                        'message_invisible_1',
                    ),
            },
        ];

        for (const { title, token } of droppedCases) {
            test(title, async ({ page, request }) => {
                const chatData = await startChat(page, botArgs(), `Trigger args: ${title}`, DEPARTMENT_ID, {
                    trigger_args: { '{message_invisible_1}': token() },
                });
                const message = await triggerMessage(request, chatData.id);
                expect(message).not.toContain('one=[Secret]');
                // Neither the plain value nor the token itself ends up in the message.
                expect(message).not.toContain('v2:');
            });
        }
    });

    test.describe('not protected arguments keep working as plain values', () => {
        const dep = UNPROTECTED_DEPARTMENT_ID;

        test('priority', async ({ page, request }) => {
            const chatData = await startChat(page, { priority: 7 }, 'Unprotected: priority', dep);
            expect(Number((await fetchChat(request, chatData.id, dep)).priority)).toBe(7);
        });

        test('operator', async ({ page, request }) => {
            const chatData = await startChat(page, { operator: OPERATOR_ID }, 'Unprotected: operator', dep);
            expect(Number((await fetchChat(request, chatData.id, dep)).user_id)).toBe(OPERATOR_ID);
        });

        test('subject_id', async ({ page, request }) => {
            const chatData = await startChat(page, { subject_id: SUBJECT_ID }, 'Unprotected: subject_id', dep);
            const chat = await fetchChat(request, chatData.id, dep);
            expect((chat.subject_ids ?? []).map(Number)).toEqual([SUBJECT_ID]);
        });

        test('bot_id and trigger_id', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { bot_id: BOT_ID, trigger_id: TRIGGER_ID },
                'Unprotected: bot_id and trigger_id',
                dep,
            );
            const chat = await fetchChat(request, chatData.id, dep);
            expect(Number(chat.gbot_id)).toBe(BOT_ID);
            expect(Number(chat.status)).toBe(STATUS_BOT_CHAT);
            expect(await fetchMessages(request, chatData.id)).toContain(TRIGGER_MESSAGE);
        });

        test('trigger_args', async ({ page, request }) => {
            const chatData = await startChat(
                page,
                { bot_id: BOT_ID, trigger_id: TRIGGER_ARGS_ID },
                'Unprotected: trigger_args',
                dep,
                { trigger_args: { '{message_invisible_1}': 'Plain one', '{message_invisible_2}': 'Plain two' } },
            );
            expect(await fetchMessages(request, chatData.id)).toContain(
                `${TRIGGER_ARGS_PREFIX} one=[Plain one] two=[Plain two]`,
            );
        });

        test('UUID is used as visitor id', async ({ page }) => {
            const { vid } = await loadWidget(page, { UUID: PLAIN_UUID }, dep);
            expect(vid).toBe(PLAIN_UUID);
        });
    });
});
