import type { Page } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** Hides the address of the webhook, it has a random part, and a typo fixed since the recording. */
const fixed = (state: unknown) =>
    JSON.parse(
        JSON.stringify(state)
            .replace(/http[^"]*\/webhooks\/incoming\/\w+/g, '<address>')
            .replace(/\blocationn\b/g, 'location')
    );

test('incoming webhook', async ({ page }) => {
    test.setTimeout(60_000);
    acceptDialogs(page);
    const form = page.locator('form:has(textarea[name="configuration"])');
    const attributes = form.locator('#wh_attributes');
    const openTab = async (id: string) => {
        await form.locator(`.nav-tabs a[href="#${id}"]`).click();
        await expect(form.locator(`#${id}`)).toBeVisible();
    };
    const show = async () => {
        const toggle = form.locator('label', { hasText: 'Show integration information' }).locator('input');
        await expect(toggle).not.toBeChecked();
        await toggle.check();
        await expect(form.locator('#main_message_attributes')).toBeVisible();
    };
    const tabs = (page: Page) => form.locator('.nav-tabs a').evaluateAll((all) => all.map((link) => link.getAttribute('href')!.slice(1)));

    await page.goto('/site_admin/webhooks/newincoming');
    // The identifier of a new webhook is random
    await form.locator('input[name="identifier"]').fill('parity');
    await expect(form.locator('label', { hasText: 'Show integration information' })).toBeVisible();
    matchBaseline('incoming-new', fixed(await visibleState(form)));
    await form.locator('input[name="name"]').fill('Parity provider');
    await form.locator('input[name="scope"]').fill('parity');

    await show();
    const ids = await tabs(page);
    matchBaseline('incoming-tabs', ids);
    for (const id of ids) {
        await openTab(id);
        matchBaseline(`incoming-tab-${id}`, fixed(await visibleState(form.locator(`#${id}`))));

        // Every field gets a value of its own, so a mixed up name can not stay unnoticed.
        const pane = form.locator(`#${id}`);
        const texts = pane.locator('input[type="text"], textarea');
        for (let index = 0; index < (await texts.count()); index++) {
            await texts.nth(index).fill(` ${id}=${index}||next=${index} `);
        }
        const checks = pane.locator('input[type="checkbox"]');
        for (let index = 0; index < (await checks.count()); index += 2) {
            await checks.nth(index).check();
        }
    }
    await openTab('chat_options');
    await form.locator('#chat_options select').selectOption('active');

    await openTab('wh_attributes');
    const add = attributes.locator('button', { hasText: 'Add parameter' });
    for (let index = 0; index < 3; index++) {
        await add.click();
        await expect(attributes.getByPlaceholder('Key')).toHaveCount(index + 1);
        await attributes.getByPlaceholder('Key').nth(index).fill(`key ${index}`);
        await attributes.getByPlaceholder('Value').nth(index).fill(`value ${index}`);
    }
    await attributes.locator('button.btn-danger').nth(1).click();
    await expect(attributes.getByPlaceholder('Key')).toHaveCount(2);
    matchBaseline('incoming-payload', await form.locator('pre').innerText());

    const withoutIds = (post: Record<string, any>) => {
        post.configuration.json.attr?.forEach((attribute: any) => (attribute.id = attribute.id.replace(/^temp\d+$/, 'temp')));
        return post;
    };
    matchBaseline('incoming-new-post', withoutIds(await submitted(page, () => form.locator('input[name="Update_action"]').click())));

    await show();
    for (const id of ['main_message_attributes', 'img-attachments_4', 'msg-delivery-status', 'chat_options', 'wh_attributes']) {
        await openTab(id);
        matchBaseline(`incoming-edit-${id}`, fixed(await visibleState(form.locator(`#${id}`))));
    }
    await openTab('main_message_attributes');
    await form.locator('#main_message_attributes input[type="text"]').first().fill('');
    await form.locator('#main_message_attributes input[type="checkbox"]').first().uncheck();
    matchBaseline('incoming-edit-post', withoutIds(await submitted(page, () => form.locator('input[name="Update_action"]').click())));
    await show();
    await openTab('chat_options');
    await form.locator('#chat_options select').selectOption({ label: 'Create a new chat.' });
    const reset = withoutIds(await submitted(page, () => form.locator('input[name="Update_action"]').click()));
    matchBaseline('incoming-chat-status', { chat_status: (reset.configuration as any).json.chat_status });
    matchBaseline('incoming-untouched-post', withoutIds(await submitted(page, () => form.locator('input[name="Update_action"]').click())));
});
