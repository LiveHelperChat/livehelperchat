import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

test('department brand', async ({ page }) => {
    acceptDialogs(page);
    const form = page.locator('form:has(input[name="Name"])');
    const members = form.locator('.badge.action-image');
    const dropdown = form.locator('.btn-block-department');

    await page.goto('/site_admin/department/newbrand');
    await expect(dropdown.locator('.btn-department-dropdown')).toHaveAttribute('data-text', /.+/);
    matchBaseline('brand-new', await visibleState(form));

    await form.locator('input[name="Name"]').fill('Parity brand');
    for (const department of ['Protected widget arguments', 'default', 'Required chat variables admin', 'default']) {
        await dropdown.locator('.btn-department-dropdown').click();
        await dropdown.locator('.search-option-item', { hasText: department }).first().locator('input').check();
        await page.keyboard.press('Escape');
    }
    await expect(members).toHaveCount(3);
    await members.nth(0).locator('input[type="text"]').fill('sales');
    await members.nth(1).locator('input[type="text"]').fill(' support ');
    matchBaseline('brand-members', await visibleState(form));

    await members.nth(2).locator('.material-icons').click();
    await expect(members).toHaveCount(2);
    matchBaseline('brand-new-post', await submitted(page, () => form.locator('input[name="Save_departament"]').click()));

    await page.locator('tr', { hasText: 'Parity brand' }).locator('a[href*="editbrand"]').first().click();
    await expect(members).toHaveCount(2);
    await expect(dropdown.locator('.btn-department-dropdown')).toHaveAttribute('data-text', /.+/);
    matchBaseline('brand-edit', await visibleState(form));
    matchBaseline('brand-edit-post', await submitted(page, () => form.locator('input[name="Update_departament"]').click()));

    await expect(members).toHaveCount(2);
    await members.nth(0).locator('.material-icons').click();
    await expect(members).toHaveCount(1);
    matchBaseline('brand-remove-post', await submitted(page, () => form.locator('input[name="Update_departament"]').click()));
    await expect(members).toHaveCount(1);
});
