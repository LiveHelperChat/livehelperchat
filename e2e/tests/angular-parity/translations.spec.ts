import type { Locator, Page } from '@playwright/test';
import { expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** Fields with a tab per translation, in every form which has them. */
const editors = [
    {
        name: 'bot-translation',
        open: async (page: Page) => {
            await page.goto('/site_admin/genericbot/newtrgroup');
            await page.locator('input[name="name"]').fill('Parity translations');
            await page.locator('input[name="Save_bot"], button[name="Save_bot"]').first().click();
            await page.goto('/site_admin/genericbot/newtritem');
            await page.locator('select[name="group_id"]').selectOption({ label: 'Parity translations' });
            await page.locator('input[name="identifier"]').fill('parity_translation');
            await page.locator('textarea[name="default_message"]').fill('Default text');
        },
        // One translatable field in the page
        field: (page: Page) => page.locator('div:has(> .nav-tabs):has(textarea[name="default_message"])').last(),
        text: 'textarea[name^="message_item"]',
        opensNewTab: false,
        save: 'Save_bot',
        update: 'Update_bot',
        edit: (page: Page) => page.locator('a[href*="edittritem"]').first(),
    },
    {
        name: 'email-template',
        open: async (page: Page) => {
            await page.goto('/site_admin/abstract/edit/EmailTemplate/1');
        },
        field: (page: Page) => page.locator('div:has(> #translate-tabs-subject)'),
        text: 'input[name^="AbstractInput_subject_content"]',
        opensNewTab: true,
        save: 'SaveClient',
        update: 'UpdateClient',
        edit: (page: Page) => page.locator('a[href$="abstract/edit/EmailTemplate/1"]').first(),
    },
    {
        name: 'survey-feedback',
        open: async (page: Page) => {
            await page.goto('/site_admin/abstract/new/Survey');
            await page.locator('input[name="AbstractInput_name"]').fill('Parity survey');
        },
        field: (page: Page) => page.locator('div:has(> #translate-tabs-feedback_text)'),
        text: '[name^="AbstractInput_feedback_text_content"]',
        opensNewTab: true,
        save: 'SaveClient',
        update: 'UpdateClient',
        edit: (page: Page) => page.locator('a[href*="abstract/edit/Survey"]').first(),
    },
];

const tabs = (field: Locator) => field.locator('.nav-tabs a.nav-link[href^="#lang-"]');
const pane = (field: Locator) => field.locator('.tab-pane.active');
const language = (field: Locator, name: string) =>
    pane(field).locator('label', { hasText: new RegExp(`^\\s*${name}\\s*$`) }).locator('input[type="checkbox"]');

for (const editor of editors) {
    test(editor.name, async ({ page }) => {
        await editor.open(page);
        const field = editor.field(page);
        const search = pane(field).getByPlaceholder('Search for language');
        const add = field.locator('.nav-tabs a', { hasText: 'Add translation' });
        await expect(add).toBeVisible();
        matchBaseline(`${editor.name}-new`, await visibleState(field));

        const addTranslation = async (index: number) => {
            await add.click();
            await expect(tabs(field)).toHaveCount(index + 1);
            if (!editor.opensNewTab) await tabs(field).nth(index).click();
            await expect(tabs(field).nth(index)).toHaveClass(/active/);
            await expect(search).toBeVisible();
        };

        // The first translation, languages are found by name.
        await addTranslation(0);
        await expect(search).toHaveValue('*');
        matchBaseline(`${editor.name}-all-languages`, await visibleState(field));
        await search.fill('lith');
        await expect(language(field, 'Lithuanian')).toBeVisible();
        matchBaseline(`${editor.name}-search`, await visibleState(field));
        await language(field, 'Lithuanian').check();
        await pane(field).locator(editor.text).fill('  Labas  ');

        // The second one, a single dialect out of many.
        await addTranslation(1);
        await expect(search).toHaveValue('*');
        await search.fill('english');
        await pane(field).locator('.col-3:visible', { hasText: 'English' }).locator('a').click();
        await expect(pane(field).locator('input[value="en-GB"]')).toBeVisible();
        matchBaseline(`${editor.name}-dialects`, await visibleState(field));
        await pane(field).locator('input[value="en-GB"]').check();
        await pane(field).locator(editor.text).fill('Hello [b]world[/b]');
        await search.fill('');
        matchBaseline(`${editor.name}-selected`, await visibleState(field));

        const form = page.locator('form', { has: page.locator(`[name="${editor.update}"]`) });
        matchBaseline(
            `${editor.name}-post`,
            await submitted(page, () => form.locator(`[name="${editor.save}"]`).first().click())
        );

        await editor.edit(page).click();
        await expect(tabs(field)).toHaveCount(2);
        await tabs(field).nth(0).click();
        await expect(search).toHaveValue('');
        matchBaseline(`${editor.name}-edit`, await visibleState(field));
        await tabs(field).nth(1).click();
        matchBaseline(`${editor.name}-edit-second`, await visibleState(field));

        // Unticking a language takes away all its codes, a removed tab its fields.
        await tabs(field).nth(0).click();
        await language(field, 'Lithuanian').uncheck();
        matchBaseline(`${editor.name}-unselected`, await visibleState(field));
        await pane(field).locator('a.btn-danger').click();
        await expect(tabs(field)).toHaveCount(1);
        matchBaseline(
            `${editor.name}-edit-post`,
            await submitted(page, () => form.locator(`[name="${editor.update}"]`).first().click())
        );
        await expect(tabs(field)).toHaveCount(1);
    });
}
