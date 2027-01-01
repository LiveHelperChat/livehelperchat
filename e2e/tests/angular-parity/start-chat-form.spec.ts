import type { Locator } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState as allState } from './parity.ts';

/** Inputs PHP does not read used to have these names. */
const UNUSED = /^((field|value)\[\d+\]|prec_enable_(offline|disable)|maintenance_mode(_widget)?|isRequired|hidePrefilled|)$/;

async function visibleState(container: Locator) {
    const state = await allState(container);
    state.controls.forEach((control) => {
        if (UNUSED.test(String(control.name ?? 'none'))) delete control.name;
        // Typed spaces are not saved, AngularJS also took them away from the input once a row was moved
        if (control.placeholder === 'field') control.value = String(control.value).trim();
    });
    return state;
}

const read = (post: Record<string, unknown>) => Object.fromEntries(Object.entries(post).filter(([name]) => !UNUSED.test(name)));

for (const view of ['default', 'department'] as const) {
    test(`start chat form ${view}`, async ({ page }) => {
        test.setTimeout(60_000);
        acceptDialogs(page);
        const form = page.locator('form:has([name="pre_conditions"])');
        const openTab = async (id: string) => {
            await form.locator(`a[href="#${id}"]`).click();
            await expect(form.locator(`#${id}`)).toBeVisible();
            return form.locator(`#${id}`);
        };
        const save = async () => read(await submitted(page, () => form.locator('input[name="UpdateConfig"]').click()));
        const match = (name: string, data: unknown) => matchBaseline(`start-chat-${view}-${name}`, data);

        await page.goto(view === 'default' ? '/site_admin/chatsettings/startchatformsettings' : '/site_admin/chatsettings/newstartsettings');
        await expect(form.locator('.nav-tabs')).toBeVisible();
        if (view === 'department') {
            await form.locator('input[name="name"]').fill('Parity form');
            await form.locator('select[name="DepartmentID"]').selectOption({ index: 1 });
        }

        const fields = await openTab('customfields');
        match('fields-empty', await visibleState(fields));
        const draft = fields.locator('.row').first();
        const inField = (container: Locator, label: string, tag: string) => container.locator('.form-group', { hasText: label }).locator(tag).first();
        await fields.locator('text="Add a field"').or(fields.locator('input[value="Add a field"]')).click();
        for (const [index, type] of ['password', 'hidden', 'dropdown'].entries()) {
            await inField(draft, 'Field label', 'input').fill(` Label ${index} "quoted" `);
            await inField(draft, 'Default value', 'input').fill(`{{default ${index}}}`);
            await inField(draft, 'Type', 'select').selectOption(type);
            await inField(draft, 'Visible on', 'select').selectOption({ index: index });
            await inField(draft, 'Show if', 'select').selectOption({ index: index % 2 });
            await inField(draft, 'Size', 'input').fill(String(index + 3));
            await inField(draft, 'Field identifier', 'input').fill(`id_${index}`);
            await inField(draft, 'Options', 'textarea').fill(`one ${index}\ntwo\n`);
            await draft.locator('input[type="checkbox"]').nth(0).setChecked(index !== 1);
            await draft.locator('input[type="checkbox"]').nth(1).setChecked(index === 1);
            await fields.locator('text="Add a field"').or(fields.locator('input[value="Add a field"]')).click();
        }
        const labels = fields.locator('[name="customFieldLabel[]"]');
        await expect(labels).toHaveCount(4);
        match('fields-added', await visibleState(fields));
        // An added field does not follow the form above it
        await labels.nth(1).fill('Renamed');
        await fields.locator('button:visible', { hasText: 'right' }).nth(1).click();
        await expect(labels.nth(2)).toHaveValue('Renamed');
        await fields.locator('button:visible', { hasText: 'left' }).nth(2).click();
        await fields.locator('button:visible', { hasText: 'Remove' }).first().click();
        await expect(labels).toHaveCount(3);
        match('fields-moved', await visibleState(fields));

        const url = await openTab('urlfields');
        match('url-empty', await visibleState(url));
        const add = url.locator('text="Add a field"').or(url.locator('input[value="Add a field"]'));
        for (let index = 0; index < 3; index++) {
            await url.getByPlaceholder('id', { exact: true }).fill(`arg_${index}`);
            await url.getByPlaceholder('ID', { exact: true }).fill(`Argument ${index}`);
            await add.click();
        }
        await expect(url.locator('[name="customFieldURLName[]"]')).toHaveCount(3);
        await url.locator('button', { hasText: 'right' }).first().click();
        await url.locator('button', { hasText: 'left' }).last().click();
        await url.locator('button', { hasText: 'Remove' }).nth(1).click();
        await expect(url.locator('[name="customFieldURLName[]"]')).toHaveCount(2);
        match('url-moved', await visibleState(url));

        const conditions = await openTab('prechatconditions');
        match('conditions-empty', await visibleState(conditions));
        await conditions.locator('label', { hasText: 'Enable offline mode' }).locator('input').check();
        await conditions.locator('label', { hasText: 'Enable disable mode' }).locator('input').check();
        await conditions.locator('label', { hasText: 'Activate maintenance mode' }).locator('input').check();
        const buttons = conditions.locator('button:visible', { hasText: 'Add condition' });
        await expect(buttons).toHaveCount(4);
        match('conditions-shown', await visibleState(conditions));
        // From the last list to the first one, rows move the buttons below them
        for (const list of [3, 2, 1, 0]) {
            for (let index = 0; index < 4 - (list % 2); index++) {
                await buttons.nth(list).click();
            }
        }
        const rows = conditions.getByPlaceholder('field', { exact: true });
        await expect(rows).toHaveCount(14);
        for (let index = 0; index < 14; index++) {
            await rows.nth(index).fill(` {args.field_${index}} `);
            await conditions.getByPlaceholder('value', { exact: true }).nth(index).fill(`value ${index}`);
            await conditions.locator('select').nth(index * 2).selectOption({ index: index % 10 });
            await conditions.locator('select').nth(index * 2 + 1).selectOption(index % 3 ? 'or' : 'and');
        }
        await conditions.locator('textarea:visible').first().fill('Disabled {{now}}');
        await conditions.locator('textarea:visible').last().fill('Maintenance\nnow');
        await conditions.locator('label', { hasText: 'Show widget in maintenance' }).locator('input').check();
        match('conditions-filled', await visibleState(conditions));
        await conditions.locator('button', { hasText: 'keyboard_arrow_down' }).first().click();
        await conditions.locator('button', { hasText: 'keyboard_arrow_up' }).last().click();
        await conditions.locator('button', { hasText: 'delete' }).nth(2).click();
        await expect(rows).toHaveCount(13);
        match('conditions-moved', await visibleState(conditions));
        match('post', await save());

        await expect(form.locator('.nav-tabs')).toBeVisible();
        for (const id of ['customfields', 'urlfields', 'prechatconditions']) {
            match(`saved-${id}`, await visibleState(await openTab(id)));
        }
        await form.locator('#prechatconditions label', { hasText: 'Enable offline mode' }).locator('input').uncheck();
        match('post-changed', await save());
        match('post-untouched', await save());

        await openTab('customfields');
        for (let left = 3; left > 0; left--) {
            await form.locator('#customfields button:visible', { hasText: 'Remove' }).first().click();
            await expect(labels).toHaveCount(left - 1);
        }
        match('post-no-fields', await save());
    });
}
