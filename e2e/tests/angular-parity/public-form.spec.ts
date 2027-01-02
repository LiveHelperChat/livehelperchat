import type { Page } from '@playwright/test';
import { expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

const RECORD = process.env.PARITY_RECORD === '1';
const EXPRESSION = '{{ 7 * 191 }}';

/** Scripts evaluating the form, AngularJS used to be loaded for every form. */
const scripts = (page: Page) =>
    page.evaluate(() => performance.getEntriesByType('resource').map((entry) => entry.name).filter((name) => /formbindings|angular/.test(name)).length);

async function open(page: Page, id: number, query = '') {
    await page.goto(`/form/fill/${id}${query}`);
    await expect(page.locator('form button[name="SubmitForm"]')).toBeVisible();
    if (id !== 702) {
        await expect.poll(() => page.locator('body').innerText()).not.toContain('{{ng');
    }
    return page.locator(`form.form-submit-${id}`);
}

/** Selected dates, prefilled values, etc. are the same in both versions, only shown parts are compared. */
const state = (page: Page) =>
    page.evaluate(() =>
        Object.fromEntries(
            ['greeting', 'company', 'private', 'code', 'total', 'size', 'budget', 'literal'].map((id) => {
                const element = document.getElementById(id);
                return [id, element && element.checkVisibility() ? [element.innerText.trim(), element.classList.contains('text-danger')] : null];
            })
        )
    );

test.use({ storageState: { cookies: [], origins: [] } });

test('public form with expressions', async ({ page }) => {
    const form = await open(page, 701);
    const submit = form.locator('button[name="SubmitForm"]');
    matchBaseline('form-initial', await state(page));
    const controls = await visibleState(form);
    // AngularJS cleared an option chosen by the author of the form
    const kind = controls.controls.find((control) => control.name === 'kind')!;
    if (!RECORD) {
        expect(kind.value).toEqual(['Choose']);
    }
    delete kind.value;
    matchBaseline('form-initial-controls', controls);
    await expect(submit).toBeDisabled();

    await form.locator('[name="nick"]').pressSequentially(' Ann ');
    await expect(form.locator('#greeting')).toHaveText('Hello Ann!');
    await expect(submit).toBeEnabled();
    await form.locator('[name="kind"]').selectOption('Company');
    await expect(form.locator('#company')).toBeVisible();
    matchBaseline('form-company', await state(page));
    await form.locator('[name="vat"]').check();
    await form.locator('[name="vat_code"]').fill('LT100');
    await form.locator('[name="count"]').fill('5');
    await form.locator('[name="size"][value="l"]').check();
    matchBaseline('form-filled', await state(page));

    // Slider writes with jQuery
    await page.evaluate(() => {
        const slider = (window as any).jQuery('#budgetSlider');
        slider.slider('option', 'slide').call(slider[0], {}, { values: [150, 250] });
    });
    await expect(form.locator('#budget')).toHaveText('150 - 250');

    // A part removed from the page is not submitted
    await form.locator('[name="vat"]').uncheck();
    await expect(form.locator('[name="vat_code"]')).toHaveCount(0);
    await form.locator('[name="vat"]').check();
    await form.locator('[name="vat_code"]').fill('LT200');
    matchBaseline('form-changed', await state(page));
    matchBaseline('form-post', await submitted(page, () => submit.click()));
    matchBaseline('form-collected', await page.locator('body').innerText());
});

test('public form with a value of a visitor', async ({ page }) => {
    // Text of a visitor is never an expression
    const form = await open(page, 701, `?identifier=${encodeURIComponent(EXPRESSION)}`);
    await expect(form.locator('[name="identifier"]')).toHaveValue(EXPRESSION);
    await form.locator('[name="nick"]').fill(EXPRESSION);
    await expect(form.locator('#greeting')).toHaveText(`Hello ${EXPRESSION}!`);
});

test('plain public form', async ({ page }) => {
    const form = await open(page, 702);
    if (!RECORD) {
        expect(await scripts(page)).toBe(0);
    }
    await form.locator('[name="question"]').fill(EXPRESSION);
    // Not valid, values are shown again
    matchBaseline('form-plain-post', await submitted(page, () => form.locator('button[name="SubmitForm"]').click()));
    await expect(form.locator('[name="question"]')).toHaveValue(EXPRESSION);
    matchBaseline('form-plain-errors', await page.locator('.alert').first().innerText());
    await form.locator('[name="nick"]').fill(EXPRESSION);
    matchBaseline('form-plain-saved', await submitted(page, () => form.locator('button[name="SubmitForm"]').click()));
    matchBaseline('form-plain-collected', await page.locator('body').innerText());
});

test('public form with a range', async ({ page }) => {
    const form = await open(page, 703);
    if (!RECORD) {
        expect(await scripts(page)).toBeGreaterThan(0);
    }
    await expect(form.locator('[name="ageFrom"]')).toHaveValue('20');
    await form.locator('[name="ageTill"]').fill('55');
    matchBaseline('form-range-post', await submitted(page, () => form.locator('button[name="SubmitForm"]').click()));
});
