import type { Page } from '@playwright/test';
import { expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** Editors sharing the list of field, comparator and value rows. */
const editors = [
    {
        name: 'bot-condition',
        url: '/site_admin/genericbot/newcondition',
        field: 'configuration',
        save: 'Save_bot',
        update: 'Update_bot',
        edit: (page: Page) => page.locator('tr', { hasText: 'Parity condition' }).locator('a[href*="editcondition"]').first(),
        math: true,
        fill: async (page: Page) => {
            await page.locator('input[name="name"]').fill('Parity condition');
            await page.locator('input[name="identifier"]').fill('parity_condition');
        },
    },
    {
        name: 'chat-priority',
        url: '/site_admin/abstract/new/ChatPriority',
        field: 'AbstractInput_value',
        save: 'SaveClient',
        update: 'UpdateClient',
        edit: (page: Page) => page.locator('a[href*="abstract/edit/ChatPriority"]').first(),
        math: false,
        fill: async (page: Page) => {
            await page.locator('input[name="AbstractInput_priority"]').fill('7');
            await page.locator('input[name="AbstractInput_sort_priority"]').fill('3');
        },
    },
];

for (const editor of editors) {
    test(editor.name, async ({ page }) => {
        const form = page.locator(`form:has(textarea[name="${editor.field}"])`);
        const rows = form.locator('.row.form-group:has(select[name^="comparator"])');
        const add = form.locator('input[value="Add condition"], button:text-is("Add condition")');

        await page.goto(editor.url);
        await expect(add).toBeVisible();
        matchBaseline(`${editor.name}-new`, await visibleState(form));
        await editor.fill(page);

        const values = [
            ['  lhc.nick ', 'like', 'Visitor'],
            ['{args.chat.id}', '>=', ' 10 '],
            ['lhc.email', 'contains', '@example.com'],
            ['', '=', ''],
            ['lhc.country_code', 'in_list', 'lt||lv'],
        ];
        for (const [index, [field, comparator, value]] of values.entries()) {
            await add.click();
            await expect(rows).toHaveCount(index + 1);
            if (field) await rows.nth(index).getByPlaceholder('field').fill(field);
            await rows.nth(index).locator('select').selectOption(comparator);
            if (value) await rows.nth(index).getByPlaceholder('value').fill(value);
        }
        if (editor.math) {
            await rows.nth(1).locator('input[name^="field_math"]').check();
            await rows.nth(2).locator('input[name^="value_math"]').check();
            await rows.nth(3).locator('select').selectOption('start_or');
        }
        matchBaseline(`${editor.name}-rows`, await visibleState(form));

        // Removes only the row, form is not submitted.
        const url = page.url();
        await rows.nth(0).locator('button.btn-danger').click();
        await expect(rows).toHaveCount(4);
        await page.waitForTimeout(300);
        expect(page.url()).toBe(url);
        await expect(rows).toHaveCount(4);
        matchBaseline(`${editor.name}-removed`, await visibleState(form));

        matchBaseline(`${editor.name}-new-post`, await submitted(page, () => form.locator(`input[name="${editor.save}"]`).click()));

        await editor.edit(page).click();
        await expect(rows).toHaveCount(4);
        matchBaseline(`${editor.name}-edit`, await visibleState(form));

        // Saved again without a change.
        matchBaseline(`${editor.name}-edit-post`, await submitted(page, () => form.locator(`input[name="${editor.update}"]`).click()));
        await expect(rows).toHaveCount(4);

        for (let left = 3; left >= 0; left--) {
            await rows.first().locator('button.btn-danger').click();
            await expect(rows).toHaveCount(left);
        }
        matchBaseline(`${editor.name}-empty`, await visibleState(form));
        matchBaseline(`${editor.name}-empty-post`, await submitted(page, () => form.locator(`input[name="${editor.update}"]`).click()));
    });
}
