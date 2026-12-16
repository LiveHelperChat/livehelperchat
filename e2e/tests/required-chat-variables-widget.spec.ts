import { test, expect, type Page } from '@playwright/test';
import crypto from 'node:crypto';

/**
 * Department "Required chat variables" (department edit -> Miscellaneous).
 *
 * A chat is started only if valid data is passed for at least one of the
 * department's required chat variables. Encrypted variables count only if they
 * were passed encrypted and decrypted successfully.
 *
 * Fixture data (lhc_web/tests/fixtures/schema.sql):
 *   - department 2 "Required chat variables" (hidden) requires variables 1 and 2
 *   - variable 1 `lhc_var.req_plain`  - plain string
 *   - variable 2 `lhc_var.req_secure` - encrypted, AES-256-GCM + identifier binding required
 *   - variable 3 `lhc_var.opt_note`   - plain string, not required
 *   - department 2 start chat settings hold ENCRYPTION_KEY
 *
 * Variables are handed to the widget the same way a website does it: through the
 * global `lhc_var` object, defined before the widget script loads.
 *
 * Runs in the `chromium-anonymous` project via the E2E_SECRET demo page bypass.
 */
const demoSecret = process.env.E2E_SECRET;

const DEPARTMENT_ID = 2;
const ENCRYPTION_KEY = 'e2e-required-chat-vars-encryption-key-0123456789';
const REQUIRED_ERROR = 'Chat cannot be started because required information is missing or invalid.';

const demoUrl = () =>
    `/site_admin/chat/demo/(department)/${DEPARTMENT_ID}?e2e_secret=${encodeURIComponent(demoSecret ?? '')}`;

/**
 * Same format as lhSecurity::encrypt() (lhc_web/lib/core/lhexternal/lhsecurity.php):
 * "v2:" . base64(iv[12] . tag[16] . ciphertext), AES-256-GCM, key = sha256(key),
 * optional AAD = variable identifier.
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

const widget = (page: Page) => page.frameLocator('#lhc_widget_v2');

/** Opens the demo page with the given `lhc_var` values and opens the widget. */
async function openWidget(page: Page, lhcVar: Record<string, string>) {
    await page.addInitScript((vars) => {
        (window as unknown as { lhc_var: Record<string, string> }).lhc_var = vars;
    }, lhcVar);

    await page.goto(demoUrl());
    await page.locator('#lhc_status_widget_v2').click();
    await expect(widget(page).getByRole('textbox', { name: 'Type your message here...' })).toBeVisible();
}

/** Types a message and presses "Start a chat", returning the submitonline response body. */
async function submitStartChat(page: Page, text: string) {
    const frame = widget(page);
    const input = frame.getByRole('textbox', { name: 'Type your message here...' });
    await input.click();
    await input.fill(text);

    const [response] = await Promise.all([
        page.waitForResponse((resp) => resp.url().includes('/widgetrestapi/submitonline')),
        frame.getByTitle('Start a chat').click(),
    ]);

    expect(response.ok()).toBe(true);
    return (await response.json()) as { success: boolean; errors?: Record<string, string> };
}

async function expectChatRejected(page: Page, text: string) {
    const result = await submitStartChat(page, text);
    expect(result.success, 'chat must not be started').toBe(false);
    // Reported as `blocked_user`, so the widget aborts start chat in any start chat layout.
    expect(result.errors?.blocked_user).toBe(REQUIRED_ERROR);

    // The visitor sees why the chat was not started.
    await expect(widget(page).getByText(REQUIRED_ERROR)).toBeVisible();
    // Start chat is aborted: the abort screen replaces the start chat form.
    await expect(widget(page).getByRole('textbox', { name: 'Type your message here...' })).toHaveCount(0);
}

async function expectChatStarted(page: Page, text: string) {
    const result = await submitStartChat(page, text);
    expect(result.errors ?? {}, 'chat start should not return errors').toEqual({});
    expect(result.success).toBe(true);
    await expect(widget(page).locator('#messages-scroll')).toContainText(text);
}

test.describe('Required chat variables', () => {
    test.beforeEach(() => {
        test.skip(!demoSecret, 'E2E_SECRET is not set (add it to e2e/.env) — cannot open the demo page unauthenticated.');
    });

    test('chat is not started without any variable', async ({ page }) => {
        await openWidget(page, {});
        await expectChatRejected(page, 'No variables passed');
    });

    test('chat is not started when only a not required variable is passed', async ({ page }) => {
        await openWidget(page, { opt_note: 'just a note' });
        await expectChatRejected(page, 'Only optional variable passed');
    });

    test('chat is started when required plain variable is passed', async ({ page }) => {
        await openWidget(page, { req_plain: 'customer-42' });
        await expectChatStarted(page, 'Plain required variable passed');
    });

    test('chat is not started when encrypted variable is passed as plain text', async ({ page }) => {
        await openWidget(page, { req_secure: 'customer-42-not-encrypted' });
        await expectChatRejected(page, 'Encrypted variable passed as plain text');
    });

    test('chat is not started when encrypted variable uses a wrong key', async ({ page }) => {
        await openWidget(page, {
            req_secure: lhcEncrypt('customer-42', 'wrong-key-wrong-key-wrong-key-wrong-key-0000', 'req_secure'),
        });
        await expectChatRejected(page, 'Encrypted with a wrong key');
    });

    test('chat is not started when encrypted variable is not bound to its identifier', async ({ page }) => {
        // Variable 2 requires key-value binding: the token must be encrypted with `req_secure` as AAD.
        await openWidget(page, { req_secure: lhcEncrypt('customer-42', ENCRYPTION_KEY) });
        await expectChatRejected(page, 'Encrypted without identifier binding');
    });

    test('chat is not started when encrypted value has expired', async ({ page }) => {
        const expired = Math.floor(Date.now() / 1000) - 60;
        await openWidget(page, { req_secure: lhcEncrypt(`customer-42__varex${expired}`, ENCRYPTION_KEY, 'req_secure') });
        await expectChatRejected(page, 'Encrypted value expired');
    });

    test('chat is started when required encrypted variable is valid', async ({ page }) => {
        await openWidget(page, { req_secure: lhcEncrypt('customer-42', ENCRYPTION_KEY, 'req_secure') });
        await expectChatStarted(page, 'Valid encrypted variable passed');
    });

    test('one valid required variable is enough', async ({ page }) => {
        await openWidget(page, { req_secure: 'invalid-secure-value', req_plain: 'customer-42' });
        await expectChatStarted(page, 'Invalid encrypted and valid plain variable passed');
    });
});
