import type { Page } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** Replaceable variables: cannedmsg/newreplace and cannedmsg/editreplace. */
const form = (page: Page) => page.locator('form:has(textarea[name="conditions"])');
const combination = (page: Page, index: number) => page.locator(`#cmb-${index}`);

async function openAccordion(page: Page, index: number, name: string) {
    const button = combination(page, index).getByRole('button', { name });
    await button.click();
    await expect(button).toHaveAttribute('aria-expanded', 'true');
    await expect(combination(page, index).locator('.accordion-collapse.show')).toBeVisible();
    await expect(combination(page, index).locator('.collapsing')).toHaveCount(0);
}

async function addCombination(page: Page, index: number) {
    await page.locator('a[href="#addcombination"]').click();
    await page.locator(`a[href="#cmb-${index}"]`).click();
    await expect(combination(page, index)).toBeVisible();
    await expect(combination(page, index).locator('.btn-department-dropdown')).toHaveAttribute('data-text', /.+/);
}

test('replaceable variable editor', async ({ page }) => {
    acceptDialogs(page);

    await page.goto('/site_admin/cannedmsg/newreplace');
    await expect(page.locator('a[href="#addcombination"]')).toBeVisible();
    matchBaseline('replace-new', await visibleState(form(page)));

    await page.locator('input[name="identifier"]').fill('parity_variable');
    await page.locator('textarea[name="default"]').fill('Default {{value}}\nsecond line ');

    // Two combinations, the first one with everything filled.
    await addCombination(page, 0);
    matchBaseline('replace-combination-empty', await visibleState(combination(page, 0)));

    await page.getByPlaceholder('Custom tab title').first().fill('Office hours');
    await page.getByPlaceholder('Put a custom value here').first().fill('  Custom {nick} value  ');
    await combination(page, 0).locator('input[type="number"]').fill('15');
    await expect(page.locator('a[href="#cmb-0"]')).toContainText('Office hours');

    await openAccordion(page, 0, 'Conditions');
    const addCondition = combination(page, 0).getByRole('button', { name: 'Add condition' });
    const rows = combination(page, 0).locator('.row:has(> .col-9)');
    for (const [index, [field, comparator, value, logic]] of [
        ['{args.chat.nick}', 'eq', '  Visitor ', 'and'],
        ['{args.chat.dep_id}', 'gte', '1', 'or'],
        ['{args.chat.email}', 'notlike', '@example', 'and'],
        ['lhc.status', 'contains', '', 'or'],
    ].entries()) {
        await addCondition.click();
        await rows.nth(index).getByPlaceholder('field').fill(field);
        await rows.nth(index).locator('select').first().selectOption(comparator);
        if (value) {
            await rows.nth(index).getByPlaceholder('value').fill(value);
        }
        await rows.nth(index).locator('select').last().selectOption(logic);
    }
    matchBaseline('replace-conditions', await visibleState(combination(page, 0).locator('.accordion')));

    await rows.nth(0).locator('button', { hasText: 'keyboard_arrow_down' }).click();
    await rows.nth(3).locator('button', { hasText: 'keyboard_arrow_up' }).click();
    await rows.nth(1).locator('button', { hasText: 'delete' }).click();
    matchBaseline('replace-conditions-moved', await visibleState(combination(page, 0).locator('.accordion')));

    // Departments
    const dropdown = combination(page, 0).locator('.btn-block-department');
    for (const department of ['Protected widget arguments', 'default', 'Protected widget arguments']) {
        await dropdown.locator('.btn-department-dropdown').click();
        await dropdown.locator('.search-option-item', { hasText: department }).locator('input').check();
        await page.keyboard.press('Escape');
    }
    const badges = combination(page, 0).locator('.badge.action-image');
    await expect(badges).toHaveCount(2);
    matchBaseline('replace-departments', await badges.allInnerTexts());
    await badges.first().click();
    await expect(badges).toHaveCount(1);

    // Activity period
    await openAccordion(page, 0, 'Activity period');
    const period = combination(page, 0).locator('.accordion-item').last();
    const states: Record<string, unknown> = {};
    for (const type of ['1', '2', '3']) {
        await period.locator('select').first().selectOption(type);
        states[type] = await visibleState(period);
    }
    matchBaseline('replace-period-types', states);
    await period.locator('input[type="datetime-local"]').first().fill('2031-03-04T10:15');
    await period.locator('input[type="datetime-local"]').last().fill('2031-11-05T18:45');
    await period.locator('select').last().selectOption('Europe/London');
    await period.locator('select').first().selectOption('1');
    await period.getByLabel('Monday').check();
    await period.locator('input[type="time"]:visible').first().fill('08:30');
    await period.locator('input[type="time"]:visible').last().fill('17:00');
    matchBaseline('replace-period-days', await visibleState(period));

    await addCombination(page, 1);
    await combination(page, 1).getByPlaceholder('Put a custom value here').fill('Second');
    matchBaseline('replace-tabs', await visibleState(page.locator('#canned-main-tabs')));

    // Period of the variable itself
    await page.locator('a[href="#activity-period"]').click();
    const global = page.locator('#activity-period');
    await expect(global).toBeVisible();
    const globalStates: Record<string, unknown> = {};
    for (const type of ['0', '2', '3', '1']) {
        await global.locator('select[name="repetitiveness"]').selectOption(type);
        globalStates[type] = await visibleState(global);
    }
    matchBaseline('replace-global-period', globalStates);
    await global.locator('input[name="mod"]').check();
    await global.locator('input[name="modStartTime"]').fill('09:00');
    await global.locator('input[name="modEndTime"]').fill('18:30');
    matchBaseline('replace-global-day', await visibleState(global));

    matchBaseline('replace-new-post', await submitted(page, () => page.locator('input[name="Save_action"]').click()));

    // Saved variable
    const edit = () => page.locator('tr', { hasText: 'parity_variable' }).locator('a[href*="editreplace"]').first();
    await edit().click();
    await expect(page.locator('a[href="#cmb-1"]')).toBeVisible();
    matchBaseline('replace-edit', {
        tabs: await visibleState(page.locator('#canned-main-tabs')),
        active: await visibleState(form(page).locator('.tab-content > .tab-pane.active')),
    });
    await page.locator('a[href="#cmb-0"]').click();
    await expect(page).toHaveURL(/#cmb-0$/);
    await expect(combination(page, 0).locator('.btn-department-dropdown')).toHaveAttribute('data-text', /.+/);
    await openAccordion(page, 0, 'Conditions');
    matchBaseline('replace-edit-conditions', await visibleState(combination(page, 0)));
    await openAccordion(page, 0, 'Activity period');
    matchBaseline('replace-edit-period', await visibleState(combination(page, 0).locator('.accordion-item').last()));

    // Update without a change, the opened tab stays opened after a reload.
    matchBaseline('replace-edit-post', await submitted(page, () => page.locator('input[name="Update_action"]').click()));
    await page.goto(page.url().replace(/#.*/, '') + '#cmb-1');
    await page.reload();
    await expect(combination(page, 1)).toBeVisible();
    await expect(combination(page, 0)).toBeHidden();

    // Delete a combination
    await page.locator('a[href="#cmb-0"] .icon-close-chat').click();
    await expect(page.locator('a[href="#cmb-1"]')).toHaveCount(0);
    matchBaseline('replace-delete-post', await submitted(page, () => page.locator('input[name="Save_action"]').click()));
});
