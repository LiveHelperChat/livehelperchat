import type { Page } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** Resources have a random identifier and the uploaded files a random name. */
function fixed(data: unknown) {
    const hashes: string[] = [];
    const text = JSON.stringify(data).replace(/\b[a-f0-9]{32}(?=\.\w)/g, 'file').replace(/(?<=[[_"/])[A-Za-z0-9]{40}(?=[\]"/.])/g, (hash) => {
        if (!hashes.includes(hash)) hashes.push(hash);
        return `hash ${hashes.indexOf(hash)}`;
    });
    return JSON.parse(text);
}

const EXTENSIONS = ['png', 'js', 'css'];
const MIME = ['image/png', 'text/javascript', 'text/css'];
const CONTENT = [
    Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64'),
    Buffer.from('var parity;'),
    Buffer.from('.parity{}'),
];

/** Colours of the live preview. */
const preview = (page: Page) =>
    page.evaluate(() => {
        const names = ['response', 'response-text', 'vis-tit-text', 'op-tit-text', 'op-text', 'op-bg', 'op-tit-other-text', 'op-bg-other', 'op-text-other', 'sys-tit-bg', 'sys-date-text', 'sys-tit-text', 'sys-text', 'bg'].map((name) => `--lhc-msg-body-${name}`);
        names.push('--lhc-msg-date-text', '--lhc-new-msg-border');
        return ['bright', 'dark'].map((mode) => {
            const element = document.createElement('div');
            element.setAttribute('data-bs-theme', mode);
            document.body.append(element);
            const colours = Object.fromEntries(names.map((name) => [name, getComputedStyle(element).getPropertyValue(name).trim()]));
            element.remove();
            return colours;
        });
    });

for (const view of ['theme', 'personal'] as const) {
    test(`admin ${view}`, async ({ page }) => {
        test.setTimeout(60_000);
        acceptDialogs(page);
        const form = page.locator('form:has([name="AbstractInput_buble_visitor_background"])');
        const match = (name: string, data: unknown) => matchBaseline(`admin-${view}-${name}`, data);
        const openTab = async (id: string) => {
            await form.locator(`.nav-tabs a[href="#${id}"]`).click();
            await expect(form.locator(`#${id}`)).toBeVisible();
            return form.locator(`#${id}`);
        };

        if (view === 'theme') {
            await page.goto('/site_admin/theme/adminnewtheme');
            await form.locator('input[name="Name"]').fill('Parity theme');
            await openTab('chatattributes');
            match('preview-new', await preview(page));
            const colours = form.locator('#chatattributes input[type="text"]:visible');
            match('colours', await colours.evaluateAll((inputs) => inputs.map((input) => (input as HTMLInputElement).name)));
            for (let index = 0; index < (await colours.count()); index++) {
                await colours.nth(index).fill((index + 16).toString(16).repeat(3));
            }
            match('preview-filled', await preview(page));
            match('new-post', await submitted(page, () => form.locator('input[name="SaveSettings"]').click()));
            await page.locator('tr', { hasText: 'Parity theme' }).locator('a[href*="theme/adminthemeedit/"]').first().click();
        } else {
            await page.goto('/site_admin/theme/personaltheme');
        }

        await openTab('chatattributes');
        match('preview-saved', await preview(page));
        for (const [index, id] of ['static', 'js', 'css'].entries()) {
            const tab = await openTab(id);
            match(`${id}-empty`, await visibleState(tab));
            const names = tab.locator('input[name*="_name["]');
            for (let resource = 0; resource < 3; resource++) {
                await tab.getByPlaceholder('Please enter resource identifier').fill(`${id}_${resource}`);
                await tab.locator('input[value="Add resource"], button:has-text("Add resource")').click();
                await expect(names).toHaveCount(resource + 1);
            }
            await tab.locator('button:visible', { hasText: 'Remove' }).nth(index).click();
            await expect(names).toHaveCount(2);
            for (let file = 0; file < 2; file++) {
                await tab.locator('input[type="file"]').nth(file).setInputFiles({ name: `parity.${EXTENSIONS[index]}`, mimeType: MIME[index], buffer: CONTENT[index] });
            }
            match(`${id}-added`, fixed(await visibleState(tab)));
        }
        match('post', fixed(await submitted(page, () => form.locator('input[name="UpdateAction"]').click())));

        for (const id of ['static', 'js', 'css']) {
            const tab = await openTab(id);
            await expect(tab.locator('input[name*="_name["]')).toHaveCount(2);
            match(`${id}-saved`, fixed(await visibleState(tab)));
            const link = tab.locator('a[target="_blank"]');
            await expect(link).toHaveCount(2);
            const address = new URL((await link.last().getAttribute('href'))!, page.url()).toString();
            expect((await page.request.get(address)).status(), address).toBe(200);
            // File is deleted at once, without saving the form
            const deleted = page.waitForResponse((response) => response.url().includes('theme/deleteresource/'));
            await tab.locator('button:visible', { hasText: 'Remove' }).last().click();
            await deleted;
            await expect(tab.locator('input[name*="_name["]')).toHaveCount(1);
            expect((await page.request.get(address)).status(), address).not.toBe(200);
        }
        match('untouched-post', fixed(await submitted(page, () => form.locator('input[name="UpdateAction"]').click())));
    });
}
