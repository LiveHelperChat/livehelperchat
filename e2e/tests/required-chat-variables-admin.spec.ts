import { test, expect, type Page } from '@playwright/test';

/**
 * Department edit -> Miscellaneous -> "Required chat variables" checkbox list.
 *
 * Fixture data (lhc_web/tests/fixtures/schema.sql):
 *   - department 1 "default" has no chat variables applicable to it
 *   - department 2 requires variables 1 (`req_plain`) and 2 (`req_secure`), variable 3 (`opt_note`) is optional.
 *     Used by required-chat-variables-widget.spec.ts, so it is only read here.
 *   - department 3 has variables 4 (`admin_plain`) and 5 (`admin_secure`, encrypted) and no requirement.
 *     This spec edits it and leaves it without requirement again.
 *
 * Runs in the authenticated `chromium` project using the admin session
 * captured by `auth.setup.ts`.
 */
const requiredVar = (page: Page, id: number) =>
    page.locator(`#miscellaneous input[name="required_chat_vars[]"][value="${id}"]`);

async function openMiscellaneous(page: Page, departmentId: number) {
    await page.goto(`/site_admin/department/edit/${departmentId}`);
    await page.getByRole('tab', { name: 'Miscellaneous' }).click();
    await expect(page.locator('#miscellaneous')).toBeVisible();
}

async function saveDepartment(page: Page) {
    await Promise.all([page.waitForLoadState('load'), page.locator('input[name="Update_departament"]').first().click()]);
    await expect(page.locator('.alert-success')).toBeVisible();
}

test.describe('Department required chat variables', () => {
    test('lists only variables applicable to the department', async ({ page }) => {
        await openMiscellaneous(page, 3);

        await expect(page.locator('#miscellaneous input[name="required_chat_vars[]"]')).toHaveCount(2);
        await expect(requiredVar(page, 4)).toBeVisible();
        await expect(requiredVar(page, 5)).toBeVisible();

        // Variables of another department are not offered
        for (const id of [1, 2, 3]) {
            await expect(requiredVar(page, id)).toHaveCount(0);
        }

        // Label shows variable name and identifier, encrypted variable is marked
        const secureLabel = page
            .locator('#miscellaneous label')
            .filter({ has: page.locator('input[name="required_chat_vars[]"][value="5"]') });
        await expect(secureLabel).toContainText('Admin secure');
        await expect(secureLabel).toContainText('admin_secure');
        await expect(secureLabel.locator('.badge')).toContainText('encrypted');
    });

    test('shows saved requirement of the department', async ({ page }) => {
        await openMiscellaneous(page, 2);

        await expect(requiredVar(page, 1)).toBeChecked();
        await expect(requiredVar(page, 2)).toBeChecked();
        await expect(requiredVar(page, 3)).not.toBeChecked();
    });

    test('department without applicable variables shows a notice', async ({ page }) => {
        await openMiscellaneous(page, 1);

        await expect(page.locator('#miscellaneous input[name="required_chat_vars[]"]')).toHaveCount(0);
        await expect(page.locator('#miscellaneous')).toContainText('There are no chat variables applicable to this department.');
    });

    test('checked variables are saved and can be removed again', async ({ page }) => {
        await openMiscellaneous(page, 3);

        // Require both variables
        await requiredVar(page, 4).check();
        await requiredVar(page, 5).check();
        await saveDepartment(page);

        await openMiscellaneous(page, 3);
        await expect(requiredVar(page, 4)).toBeChecked();
        await expect(requiredVar(page, 5)).toBeChecked();

        // Keep only one
        await requiredVar(page, 5).uncheck();
        await saveDepartment(page);

        await openMiscellaneous(page, 3);
        await expect(requiredVar(page, 4)).toBeChecked();
        await expect(requiredVar(page, 5)).not.toBeChecked();

        // Remove requirement, department is left as in the fixture
        await requiredVar(page, 4).uncheck();
        await saveDepartment(page);

        await openMiscellaneous(page, 3);
        await expect(requiredVar(page, 4)).not.toBeChecked();
        await expect(requiredVar(page, 5)).not.toBeChecked();
    });
});
