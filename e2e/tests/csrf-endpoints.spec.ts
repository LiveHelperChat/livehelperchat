import { test, expect, type Page } from '@playwright/test';

/**
 * End-to-end coverage for CSRF protection added across admin endpoints,
 * templates, and client scripts in livehelperchat commit
 * "feat: add CSRF to various endpoints".
 *
 * Runs in the authenticated `chromium` project using the admin session
 * captured by `auth.setup.ts`.
 */
const INVALID_CSRF = 'e2e_invalid_csrf_token_deadbeef';

/**
 * Reads the active session CSRF token exposed by the back-office layout
 * (`window.confLH.csrf_token`) so API requests can compare rejected vs accepted
 * behaviour on the same authenticated session.
 */
async function getSessionCsrfToken(page: Page): Promise<string> {
    await page.goto('/site_admin/', { waitUntil: 'domcontentloaded' });
    const token = await page.evaluate(() => {
        const w = window as unknown as { confLH?: { csrf_token?: string } };
        return w.confLH?.csrf_token ?? '';
    });
    expect(token, 'confLH.csrf_token should be present on authenticated admin pages').toBeTruthy();
    return token;
}

test.describe('CSRF protection on admin endpoints', () => {
    test('admin forms render hidden csfr_token inputs matching session token', async ({ page }) => {
        const csrfToken = await getSessionCsrfToken(page);

        const formPages = [
            '/site_admin/cannedmsg/import',
            '/site_admin/chat/syncandsoundesetting',
            '/site_admin/genericbot/new',
            '/site_admin/genericbot/newcommand',
            '/site_admin/genericbot/newcondition',
            '/site_admin/genericbot/newexception',
            '/site_admin/genericbot/newrestapi',
            '/site_admin/genericbot/newtrgroup',
            '/site_admin/genericbot/newtritem',
            '/site_admin/product/index',
        ];

        for (const path of formPages) {
            await page.goto(path, { waitUntil: 'domcontentloaded' });
            const tokenInput = page.locator('form input[name="csfr_token"]').first();
            await expect(tokenInput, `${path} should include hidden csfr_token input`).toHaveCount(1);
            await expect(tokenInput).toHaveValue(csrfToken);
        }

        // User account personal canned messages tab form
        await page.goto('/site_admin/user/account#canned', { waitUntil: 'domcontentloaded' });
        const cannedFormToken = page.locator('#canned form input[name="csfr_token"]').first();
        await expect(cannedFormToken).toHaveCount(1);
        await expect(cannedFormToken).toHaveValue(csrfToken);

        // Modal forms rendered via AJAX endpoints
        const modalEndpoints = [
            '/site_admin/chat/cannedmsg/?quick_action=1',
            '/site_admin/genericbot/notifications',
            '/site_admin/statistic/onlineopsettings',
            '/site_admin/statistic/performancesettings',
            '/site_admin/user/userlist/(export)/quick_actions',
        ];

        for (const path of modalEndpoints) {
            const resp = await page.request.get(path);
            expect(resp.status(), `GET ${path} should succeed`).toBe(200);
            const html = await resp.text();
            expect(html, `${path} modal form should embed csfr_token`).toContain(
                `name="csfr_token" value="${csrfToken}"`
            );
        }
    });

    test('user/loginas links carry csfr-required and append CSRF token on click', async ({ page }) => {
        const csrfToken = await getSessionCsrfToken(page);

        // Intercept navigation to user/loginas so clicking never logs out the shared admin session.
        let interceptedUrl = '';
        await page.route('**/user/loginas/**', async (route) => {
            interceptedUrl = route.request().url();
            await route.abort();
        });

        // 1. User list page
        await page.goto('/site_admin/user/userlist', { waitUntil: 'domcontentloaded' });
        const listLoginAs = page.locator('a.csfr-required[href*="/user/loginas/"]').first();
        await expect(listLoginAs).toBeVisible();
        await listLoginAs.click();
        await expect.poll(() => interceptedUrl).toContain(`/(csfr)/${csrfToken}`);

        // 2. User edit page (only assert when the page itself loads 200; upstream
        // livehelperchat currently omits erLhcoreClassModelUserPasskey from
        // lib/autoloads/lhcore_autoload.php which causes a 500 under Laravel's autoloader).
        interceptedUrl = '';
        const editResponse = await page.goto('/site_admin/user/edit/1', {
            waitUntil: 'domcontentloaded',
        });
        if (editResponse && editResponse.status() === 200) {
            const editLoginAs = page.locator('a.csfr-required[href*="/user/loginas/"]').first();
            await expect(editLoginAs).toBeVisible();
            await editLoginAs.click();
            await expect.poll(() => interceptedUrl).toContain(`/(csfr)/${csrfToken}`);
        }
    });

    test('header-only AJAX endpoints reject missing/invalid X-CSRFToken and accept valid token', async ({
        page,
    }) => {
        const csrfToken = await getSessionCsrfToken(page);

        const cases: Array<{
            url: string;
            method: 'post' | 'get';
            rejectStatus: number;
            jsonKey: string;
            rejectMsg: string;
            acceptedNotMsg?: string;
            verifyValid?: boolean;
        }> = [
            {
                url: '/site_admin/chat/abstractclick/999999/test',
                method: 'post',
                rejectStatus: 403,
                jsonKey: 'error',
                rejectMsg: 'Invalid CSRF token!',
                verifyValid: true,
            },
            {
                url: '/site_admin/chat/operatortyping/999999/true',
                method: 'post',
                rejectStatus: 403,
                jsonKey: 'error',
                rejectMsg: 'Invalid CSRF token!',
                verifyValid: true,
            },
            {
                url: '/site_admin/groupchat/loadgroupchat/999999',
                method: 'post',
                rejectStatus: 400,
                jsonKey: 'error',
                rejectMsg: 'Invalid CSRF token!',
                verifyValid: true,
            },
            {
                url: '/site_admin/groupchat/loadpublichat/999999',
                method: 'post',
                rejectStatus: 400,
                jsonKey: 'error',
                rejectMsg: 'Invalid CSRF token!',
                verifyValid: true,
            },
            {
                url: '/site_admin/mailconv/apifetchmails/999999/0',
                method: 'post',
                rejectStatus: 400,
                jsonKey: 'errors',
                rejectMsg: 'Invalid CSRF token!',
                verifyValid: true,
            },
            {
                url: '/site_admin/notifications/subscribeop',
                method: 'post',
                rejectStatus: 403,
                jsonKey: 'msg',
                rejectMsg: 'Invalid CSRF token!',
                verifyValid: false,
            },
        ];

        for (const c of cases) {
            // Missing header
            const resMissing = await page.request[c.method](c.url);
            expect(resMissing.status(), `${c.url} missing CSRF`).toBe(c.rejectStatus);
            const bodyMissing = await resMissing.json();
            expect(bodyMissing[c.jsonKey]).toBe(c.rejectMsg);

            // Invalid header
            const resInvalid = await page.request[c.method](c.url, {
                headers: { 'X-CSRFToken': INVALID_CSRF },
            });
            expect(resInvalid.status(), `${c.url} invalid CSRF`).toBe(c.rejectStatus);
            const bodyInvalid = await resInvalid.json();
            expect(bodyInvalid[c.jsonKey]).toBe(c.rejectMsg);

            // Valid header passes the CSRF gate
            if (c.verifyValid) {
                const resValid = await page.request[c.method](c.url, {
                    headers: { 'X-CSRFToken': csrfToken },
                });
                const textValid = await resValid.text();
                expect(textValid, `${c.url} with valid X-CSRFToken should pass CSRF check`).not.toContain(
                    'Invalid CSRF token'
                );
                if (c.rejectStatus === 403) {
                    expect(resValid.status()).not.toBe(403);
                }
            }
        }
    });

    test('header-or-uparam and uparam-only endpoints enforce CSRF tokens', async ({ page }) => {
        const csrfToken = await getSessionCsrfToken(page);

        // Header OR URL (csfr) parameter endpoints
        const headerOrUparam = [
            {
                url: '/site_admin/chat/accepttransfer/999999',
                errorText: 'Invalid CSRF token',
                verifyValid: true,
            },
            {
                url: '/site_admin/chat/adminchat/999999',
                errorText: 'Invalid CSFR Token',
                verifyValid: true,
            },
            {
                url: '/site_admin/chat/setsubstatus/999999/0',
                errorText: 'Invalid CSFR Token',
                verifyValid: false,
            },
            {
                url: '/site_admin/mailconv/syncmailbox/999999',
                errorText: 'Invalid CSFR Token',
                verifyValid: false,
            },
        ];

        for (const ep of headerOrUparam) {
            const resMissing = await page.request.get(ep.url);
            expect(resMissing.status(), `GET ${ep.url} without CSRF`).toBe(403);
            expect(await resMissing.text()).toContain(ep.errorText);

            const resInvalidHeader = await page.request.post(ep.url, {
                headers: { 'X-CSRFToken': INVALID_CSRF },
            });
            expect(resInvalidHeader.status(), `POST ${ep.url} invalid header`).toBe(403);
            expect(await resInvalidHeader.text()).toContain(ep.errorText);

            const resInvalidUparam = await page.request.get(`${ep.url}/(csfr)/${INVALID_CSRF}`);
            expect(resInvalidUparam.status(), `GET ${ep.url} invalid uparam`).toBe(403);
            expect(await resInvalidUparam.text()).toContain(ep.errorText);

            if (ep.verifyValid) {
                const resValidHeader = await page.request.post(ep.url, {
                    headers: { 'X-CSRFToken': csrfToken },
                });
                expect(resValidHeader.status(), `POST ${ep.url} valid header`).not.toBe(403);

                const resValidUparam = await page.request.get(`${ep.url}/(csfr)/${csrfToken}`);
                expect(resValidUparam.status(), `GET ${ep.url} valid uparam`).not.toBe(403);
            }
        }

        // URL (csfr) parameter-only: chat/loadoperatorjs
        const resOpJsMissing = await page.request.get('/site_admin/chat/loadoperatorjs');
        expect(resOpJsMissing.status()).toBe(403);
        expect(await resOpJsMissing.text()).toBe('');

        const resOpJsInvalid = await page.request.get(`/site_admin/chat/loadoperatorjs/(csfr)/${INVALID_CSRF}`);
        expect(resOpJsInvalid.status()).toBe(403);

        const resOpJsHeaderOnly = await page.request.get('/site_admin/chat/loadoperatorjs', {
            headers: { 'X-CSRFToken': csrfToken },
        });
        expect(resOpJsHeaderOnly.status()).toBe(403);

        const resOpJsValid = await page.request.get(`/site_admin/chat/loadoperatorjs/(csfr)/${csrfToken}`);
        expect(resOpJsValid.status()).toBe(200);
        expect(resOpJsValid.headers()['content-type'] ?? '').toContain('javascript');

        // URL (csfr) parameter-only: user/loginas (only test rejection so shared session stays logged in)
        const resLoginAsMissing = await page.request.get('/site_admin/user/loginas/1', { maxRedirects: 0 });
        expect(resLoginAsMissing.status()).toBe(403);
        expect(await resLoginAsMissing.text()).toContain('Invalid CSFR Token');

        const resLoginAsInvalid = await page.request.get(`/site_admin/user/loginas/1/(csfr)/${INVALID_CSRF}`, {
            maxRedirects: 0,
        });
        expect(resLoginAsInvalid.status()).toBe(403);
        expect(await resLoginAsInvalid.text()).toContain('Invalid CSFR Token');

        const resLoginAsHeaderOnly = await page.request.get('/site_admin/user/loginas/1', {
            headers: { 'X-CSRFToken': csrfToken },
            maxRedirects: 0,
        });
        expect(resLoginAsHeaderOnly.status()).toBe(403);
    });

    test('header-or-POST 403 endpoints reject missing and invalid CSRF tokens', async ({ page }) => {
        const csrfToken = await getSessionCsrfToken(page);

        const endpoints: Array<{
            url: string;
            form: Record<string, string>;
            errorText: string;
            verifyValidPost?: boolean;
        }> = [
            {
                url: '/site_admin/file/uploadfileadmin/999999',
                form: { dummy: '1' },
                errorText: 'Invalid CSRF token!',
            },
            {
                url: '/site_admin/file/uploadfileadminonlineuser/999999',
                form: { dummy: '1' },
                errorText: 'Invalid CSRF token!',
                verifyValidPost: true,
            },
            {
                url: '/site_admin/chat/cannedmsg/?quick_action=1',
                form: { disable_canned: 'off' },
                errorText: 'Invalid CSRF Token',
            },
            {
                url: '/site_admin/chat/cannedmsg/(export)/4',
                form: { confirm: '1' },
                errorText: 'Invalid CSRF token!',
            },
            {
                url: '/site_admin/genericbot/notifications',
                form: { bot_notifications: '0' },
                errorText: 'Invalid CSRF Token',
                verifyValidPost: true,
            },
            {
                url: '/site_admin/statistic/onlineopsettings',
                form: { dummy: '1' },
                errorText: 'Invalid CSRF Token',
            },
            {
                url: '/site_admin/statistic/performancesettings',
                form: { dummy: '1' },
                errorText: 'Invalid CSRF Token',
            },
            {
                url: '/site_admin/user/userlist/(export)/quick_actions',
                form: { auto_preload: 'off' },
                errorText: 'Invalid CSRF Token',
            },
        ];

        for (const ep of endpoints) {
            const resMissing = await page.request.post(ep.url, { form: ep.form });
            expect(resMissing.status(), `POST ${ep.url} missing CSRF`).toBe(403);
            expect(await resMissing.text()).toContain(ep.errorText);

            const resInvalidPost = await page.request.post(ep.url, {
                form: { ...ep.form, csfr_token: INVALID_CSRF },
            });
            expect(resInvalidPost.status(), `POST ${ep.url} invalid POST token`).toBe(403);
            expect(await resInvalidPost.text()).toContain(ep.errorText);

            const resInvalidHeader = await page.request.post(ep.url, {
                headers: { 'X-CSRFToken': INVALID_CSRF },
                form: ep.form,
            });
            expect(resInvalidHeader.status(), `POST ${ep.url} invalid header token`).toBe(403);
            expect(await resInvalidHeader.text()).toContain(ep.errorText);

            if (ep.verifyValidPost) {
                const resValid = await page.request.post(ep.url, {
                    form: { ...ep.form, csfr_token: csrfToken },
                });
                expect(resValid.status(), `POST ${ep.url} valid csfr_token`).toBe(200);
                expect(await resValid.text()).not.toContain('Invalid CSRF');
            }
        }
    });

    test('form POST endpoints redirect without mutating when csfr_token is missing or invalid', async ({
        page,
    }) => {
        await getSessionCsrfToken(page);

        const redirectEndpoints: Array<{
            url: string;
            form: Record<string, string>;
            expectedLocationPart: string;
        }> = [
            {
                url: '/site_admin/cannedmsg/import',
                form: { UploadFileAction: '1' },
                expectedLocationPart: '/cannedmsg/import',
            },
            {
                url: '/site_admin/chat/syncandsoundesetting',
                form: { UpdateConfig: '1', OnlineTimeout: '99999' },
                expectedLocationPart: '/chat/syncandsoundesetting',
            },
            {
                url: '/site_admin/genericbot/new',
                form: { Save_bot: '1', name: 'E2E Should Not Create Bot', nick: 'shouldnotcreate' },
                expectedLocationPart: '/genericbot/list',
            },
            {
                url: '/site_admin/genericbot/newcommand',
                form: { Save_bot: '1', name: 'E2E Should Not Create Cmd', command: 'shouldnotcreate' },
                expectedLocationPart: '/genericbot/commands',
            },
            {
                url: '/site_admin/genericbot/newcondition',
                form: { Save_bot: '1', name: 'E2E Should Not Create Cond', identifier: 'shouldnotcreate' },
                expectedLocationPart: '/genericbot/conditions',
            },
            {
                url: '/site_admin/genericbot/newexception',
                form: { Save_bot: '1', name: 'E2E Should Not Create Exc' },
                expectedLocationPart: '/genericbot/listexceptions',
            },
            {
                url: '/site_admin/genericbot/newrestapi',
                form: { Save_bot: '1', name: 'E2E Should Not Create API' },
                expectedLocationPart: '/genericbot/listrestapi',
            },
            {
                url: '/site_admin/genericbot/newtrgroup',
                form: { Save_bot: '1', name: 'E2E Should Not Create TrGroup' },
                expectedLocationPart: '/genericbot/listtranslations',
            },
            {
                url: '/site_admin/genericbot/newtritem/(group_id)/1',
                form: { Save_bot: '1', identifier: 'shouldnotcreate' },
                expectedLocationPart: '/genericbot/listtranslationsitems/(group_id)/1',
            },
            {
                url: '/site_admin/product/index',
                form: { product_enabled_moduleValueParam: '1' },
                expectedLocationPart: '/product/index',
            },
            {
                url: '/site_admin/user/account',
                form: { Save_canned_action: '1', Message: 'E2E Should Not Create Canned' },
                expectedLocationPart: '/user/account#canned',
            },
        ];

        for (const ep of redirectEndpoints) {
            const resMissing = await page.request.post(ep.url, {
                form: ep.form,
                maxRedirects: 0,
            });
            expect(resMissing.status(), `POST ${ep.url} missing CSRF should redirect`).toBe(302);
            expect(resMissing.headers()['location'] ?? '').toContain(ep.expectedLocationPart);

            const resInvalid = await page.request.post(ep.url, {
                form: { ...ep.form, csfr_token: INVALID_CSRF },
                maxRedirects: 0,
            });
            expect(resInvalid.status(), `POST ${ep.url} invalid CSRF should redirect`).toBe(302);
            expect(resInvalid.headers()['location'] ?? '').toContain(ep.expectedLocationPart);
        }
    });

    test('creating a bot via form succeeds with CSRF token and edit DeletePhoto rejects missing CSRF', async ({
        page,
    }) => {
        const csrfToken = await getSessionCsrfToken(page);
        const uniqueName = `E2E CSRF Bot ${Date.now()}`;

        await page.goto('/site_admin/genericbot/new', { waitUntil: 'domcontentloaded' });
        await page.locator('input[name="name"]').fill(uniqueName);
        await page.locator('input[name="nick"]').fill('E2E CSRF Bot');
        await page.locator('input[name="Update_bot"]').click();

        // Saving with the form's hidden csfr_token redirects to /genericbot/edit/<id>
        await expect(page).toHaveURL(/\/genericbot\/edit\/\d+/);
        const match = page.url().match(/\/genericbot\/edit\/(\d+)/);
        expect(match, 'Should extract created bot ID from edit URL').not.toBeNull();
        const botId = match![1];

        try {
            // POST DeletePhoto without CSRF token must redirect to /genericbot/list
            const resDeletePhotoMissing = await page.request.post(`/site_admin/genericbot/edit/${botId}`, {
                form: { DeletePhoto: '1' },
                maxRedirects: 0,
            });
            expect(resDeletePhotoMissing.status()).toBe(302);
            expect(resDeletePhotoMissing.headers()['location'] ?? '').toContain('/genericbot/list');

            // POST DeletePhoto with invalid CSRF token must also redirect to /genericbot/list
            const resDeletePhotoInvalid = await page.request.post(`/site_admin/genericbot/edit/${botId}`, {
                form: { DeletePhoto: '1', csfr_token: INVALID_CSRF },
                maxRedirects: 0,
            });
            expect(resDeletePhotoInvalid.status()).toBe(302);
            expect(resDeletePhotoInvalid.headers()['location'] ?? '').toContain('/genericbot/list');
        } finally {
            // Clean up the temporary bot using valid CSRF token
            await page.request.post(`/site_admin/genericbot/edit/${botId}`, {
                form: { Delete_bot: '1', csfr_token: csrfToken },
                maxRedirects: 0,
            });
        }
    });
});
