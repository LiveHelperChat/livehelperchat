import type { Page } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** Webhooks and mail matching rules share the editor of conditions. */
const editors = [
    {
        name: 'webhook',
        url: '/site_admin/webhooks/new',
        field: 'configuration',
        save: 'Save_action',
        update: 'Update_action',
        operators: ['notempty', 'not_in_list'],
        edit: (page: Page) => page.locator('a[href*="webhooks/edit/"]').first(),
        fill: async (page: Page) => {
            await page.locator('input[name="name"]').fill('Parity webhook');
            await page.locator('input[name="event"]').fill('chat.chat_started');
            await page.locator('select[name="bot_id"]').selectOption({ index: 1 });
            await page.waitForLoadState('networkidle');
        },
    },
    {
        name: 'match-rule',
        url: '/site_admin/mailconv/newmatchrule',
        field: 'conditions',
        save: 'Save_page',
        update: 'Update_page',
        operators: ['notempty', 'notlike'],
        edit: (page: Page) => page.locator('a[href*="mailconv/editmatchrule/"]').first(),
        fill: async (page: Page) => {
            await page.locator('input[name="name"]').fill('Parity rule');
            await page.locator('select[name="dep_id"]').selectOption('1');
        },
    },
];

/** Identifier of a condition is random. */
const withoutIds = (posted: Record<string, any>, field: string) => {
    for (const condition of posted[field]?.json ?? []) {
        expect(condition._id).toMatch(/^[A-Za-z0-9]{10}$/);
        condition._id = '<id>';
    }
    return posted;
};

for (const editor of editors) {
    test(editor.name, async ({ page }) => {
        acceptDialogs(page);
        const form = page.locator(`form:has(textarea[name="${editor.field}"])`);
        const type = form.locator('select:has(option:text-is("Compare attribute"))');
        const add = form.getByRole('button', { name: 'Add', exact: true });
        const remove = form.locator('button.btn-danger', { hasText: 'delete' });

        await page.goto(editor.url);
        await expect(add).toBeVisible();
        await page.waitForLoadState('networkidle');
        matchBaseline(`${editor.name}-new`, await visibleState(form));
        await editor.fill(page);

        await add.click();
        await form.locator('.input-group:has(.input-group-text) input').last().fill('  hello,help ');
        await type.selectOption('3');
        await add.click();
        await form.getByPlaceholder('yes, thanks').nth(0).fill('{args.chat.nick} ');
        await form.locator('select:has(option[value="notempty"])').nth(0).selectOption(editor.operators[0]);
        await add.click();
        await form.getByPlaceholder('yes, thanks').nth(2).fill('{args.chat.dep_id}');
        await form.getByPlaceholder('yes, thanks').nth(3).fill('1');
        await form.locator('select:has(option[value="notempty"])').nth(1).selectOption(editor.operators[1]);
        await form.locator('select:has(option[value="or"]):not(:has(option[value="gt"]))').nth(1).selectOption('or');
        await type.selectOption('4');
        await add.click();
        await type.selectOption('1');
        await add.click();
        await expect(remove).toHaveCount(5);
        matchBaseline(`${editor.name}-conditions`, await visibleState(form));

        await form.locator('button', { hasText: 'keyboard_arrow_down' }).first().click();
        await form.locator('button', { hasText: 'keyboard_arrow_up' }).last().click();
        await remove.nth(2).click();
        await expect(remove).toHaveCount(4);
        matchBaseline(`${editor.name}-moved`, await visibleState(form));

        matchBaseline(`${editor.name}-new-post`, withoutIds(await submitted(page, () => form.locator(`input[name="${editor.save}"]`).click()), editor.field));

        await editor.edit(page).click();
        await expect(remove).toHaveCount(4);
        await page.waitForLoadState('networkidle');
        matchBaseline(`${editor.name}-edit`, await visibleState(form));
        matchBaseline(`${editor.name}-edit-post`, withoutIds(await submitted(page, () => form.locator(`input[name="${editor.update}"]`).click()), editor.field));

        for (let left = 3; left >= 0; left--) {
            await expect(remove).toHaveCount(left + 1);
            await remove.first().click();
        }
        await expect(remove).toHaveCount(0);
        matchBaseline(`${editor.name}-empty-post`, await submitted(page, () => form.locator(`input[name="${editor.update}"]`).click()));
    });
}
