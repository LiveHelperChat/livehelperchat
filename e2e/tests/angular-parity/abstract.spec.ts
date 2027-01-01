import type { Page } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState } from './parity.ts';

/** What the live preview of a widget theme looks like. */
const themePreview = (page: Page) =>
    page.evaluate(() => {
        const root = document.querySelector('#lhc-theme-preview-container')!.shadowRoot!;
        const properties = ['color', 'background-color', 'border-top-color', 'border-top-width', 'border-bottom-color', 'border-bottom-width', 'box-shadow'];
        const describe = (element: Element) => {
            const style = getComputedStyle(element);
            return [
                element.tagName.toLowerCase(),
                element.id,
                element.getAttribute('data-preview-field') ?? '',
                element.checkVisibility() ? 'visible' : 'hidden',
                ...properties.map((property) => style.getPropertyValue(property)),
            ].join('|');
        };
        const classes = [...root.querySelectorAll('#root,#chat-status-container')].map((element) =>
            [...element.classList].filter((name) => !name.startsWith('ng-')).sort().join(' ')
        );
        return { classes, elements: [...root.querySelectorAll('[data-preview-field],.msg-body,.usr-tit *,.btn-bottom-scroll button,.message-send-area,#scroll-to-message span')].map(describe) };
    });

const botButton = (page: Page) =>
    page.locator('button.btn-bot').first().evaluate((element) => {
        const style = getComputedStyle(element);
        return ['color', 'background-color', 'border-top-color', 'border-top-left-radius', 'padding', 'font-size'].map((name) => style.getPropertyValue(name));
    });

test('widget theme', async ({ page }) => {
    test.setTimeout(60_000);
    // Colours are compared, not the transitions between them
    await page.emulateMedia({ reducedMotion: 'reduce' });
    const field = (name: string) => page.locator(`[name="AbstractInput_${name}"]`);
    // Fields are spread over the tabs of the form
    const set = (name: string, value: string | boolean) =>
        field(name).evaluate((element: HTMLInputElement, next) => {
            if (typeof next === 'boolean') {
                if (element.checked !== next) element.click();
            } else {
                element.value = next;
                element.dispatchEvent(new Event('input', { bubbles: true }));
                element.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }, value);

    const openPreview = async () => {
        await page.waitForLoadState('load');
        await page.locator('.nav-tabs a[href="#messagesstyle"]').click();
        await expect(page.locator('#lhc-theme-preview-startchat')).toBeVisible();
    };

    await page.goto('/site_admin/abstract/new/WidgetTheme');
    await openPreview();
    matchBaseline('widget-theme-new', await themePreview(page));
    matchBaseline('widget-theme-bot-new', await botButton(page));

    await set('name', 'Parity theme');
    const colours = await page.locator('input[id^="id_AbstractInput_"][name^="AbstractInput_"]').evaluateAll((inputs) =>
        inputs.filter((input) => input.previousElementSibling?.matches('span.input-group-text')).map((input) => (input as HTMLInputElement).name)
    );
    for (const [index, name] of colours.entries()) {
        await set(name.replace('AbstractInput_', ''), (0x102030 + index * 0x050709).toString(16));
    }
    await set('status_border_w', '3');
    await set('widget_border_width', '4');
    await set('send_area_border_w', '5');
    await set('bot_button_border_radius', '11');
    await set('bot_button_padding', '7');
    await set('bot_button_padding_left_right', '9');
    await set('bot_button_fs', '17');
    matchBaseline('widget-theme-colours', await themePreview(page));
    matchBaseline('widget-theme-bot-colours', await botButton(page));
    matchBaseline(
        'widget-theme-swatches',
        await page.locator('span.input-group-text:text-is("#")').evaluateAll((all) => all.map((element) => getComputedStyle(element).backgroundColor))
    );

    await set('bubble_style_profile', true);
    await set('hide_visitor_profile', true);
    await set('hide_delivery_status', true);
    await set('np_border', true);
    matchBaseline('widget-theme-toggles', await themePreview(page));

    // The colour picker reports its value only through jQuery
    await page.evaluate(() => (window as any).jQuery('#id_AbstractInput_header_background').val('abcdef').trigger('input').trigger('change'));
    matchBaseline('widget-theme-picker', await themePreview(page));

    matchBaseline('widget-theme-post', await submitted(page, () => page.locator('[name="UpdateClient"]').first().click()));
    await openPreview();
    matchBaseline('widget-theme-edit', await themePreview(page));
    matchBaseline('widget-theme-edit-post', await submitted(page, () => page.locator('[name="UpdateClient"]').first().click()));
});

test('survey', async ({ page }) => {
    const questions = page.locator('.form-elements');
    await page.goto('/site_admin/abstract/new/Survey');
    await expect(questions).toBeVisible();
    matchBaseline('survey-new', await visibleState(questions));

    await page.locator('[name="AbstractInput_name"]').fill('Parity questions');
    await page.locator('[name="AbstractInput_max_stars_1_enabled"]').check();
    await page.locator('[name="AbstractInput_question_plain_1_enabled"]').check();
    await page.locator('[name="AbstractInput_question_options_2_enabled"]').check();
    matchBaseline('survey-enabled', await visibleState(questions));
    await page.locator('[name="AbstractInput_max_stars_1_title"]').fill('Rate {{1+1}} us');
    await page.locator('[name="AbstractInput_question_plain_1"]').fill('Why?');
    await page.locator('[name="AbstractInput_question_options_2"]').fill('Which one?');
    await page.locator('[name="AbstractInput_question_options_2_items"]').fill('A\nB');
    await page.locator('[name="AbstractInput_question_plain_1_enabled"]').uncheck();
    matchBaseline('survey-post', await submitted(page, () => page.locator('[name="SaveClient"]').click()));

    await page.locator('a[href*="abstract/edit/Survey"]').first().click();
    await expect(questions).toBeVisible();
    matchBaseline('survey-edit', await visibleState(questions));
});

test('proactive invitation', async ({ page }) => {
    acceptDialogs(page);
    const tab = (id: string) => page.locator(`.nav-tabs a[href="#${id}"]`).click();
    const events = page.locator('#events');
    const rows = events.locator('.row > .col-12');
    const preview = page.locator('#lhc-mobile-invitation');

    await page.goto('/site_admin/abstract/new/ProactiveChatInvitation');
    await page.locator('[name="AbstractInput_name"]').fill('Parity invitation');
    await page.locator('[name="AbstractInput_message"]').fill('Hello');
    // Events can be added only to a saved invitation
    await submitted(page, () => page.locator('[name="UpdateClient"]').first().click());

    await tab('events');
    matchBaseline('invitation-events-new', await visibleState(events));
    const add = events.locator('input[value="Add event"]');
    await add.click();
    await add.click();
    await add.click();
    await expect(rows).toHaveCount(3);
    // AngularJS submitted "? number:0 ?" for an event without a type, now it is 0
    await rows.nth(1).locator('select').selectOption({ label: 'Select event' });
    await rows.nth(0).locator('select').selectOption({ label: 'Viewed pricing' });
    await rows.nth(2).locator('select').selectOption({ label: 'Opened basket' });
    matchBaseline('invitation-events-added', await visibleState(events));
    await rows.nth(0).locator('input[name="min_number[]"]').fill('3');
    await rows.nth(0).locator('input[name="during_seconds[]"]').fill('600');
    await rows.nth(2).locator('input[name="min_number[]"]').fill('5');
    await rows.nth(1).locator('button').click();
    await expect(rows).toHaveCount(2);

    await tab('design');
    await page.locator('[name="AbstractInput_mobile_html"]').fill(
        '<div class="invite" onclick="alert(1)" style="color:red"><b>Hi</b> <a href="javascript:alert(1)">bad</a> <a href="https://example.com/a?b=1">good</a><script>window.injected = 1</script><img src="{proactive_img_1}" onerror="window.injected=1" alt="x"></div>'
    );
    await expect(preview.locator('b')).toHaveText('Hi');
    matchBaseline('invitation-preview', {
        text: await preview.innerText(),
        links: await preview.locator('a').evaluateAll((all) => all.map((link) => [link.textContent, (link.getAttribute('href') ?? '').replace(/^unsafe:.*/, '')])),
        handlers: await preview.locator('[onclick],[onerror],[style],script').count(),
        injected: await page.evaluate(() => (window as any).injected ?? null),
    });

    const conditions = page.locator('#active-conditions');
    await tab('active-conditions');
    matchBaseline('invitation-conditions', await visibleState(conditions));
    for (const period of ['1', '2']) {
        await page.locator('#canned-repeat-period').selectOption(period);
        matchBaseline(`invitation-conditions-${period}`, await visibleState(conditions));
    }

    const post = await submitted(page, () => page.locator('[name="UpdateClient"]').first().click());
    // New events get an identifier made of the current time
    post['event_id[]'] = (post['event_id[]'] as string[]).map((id) => id.replace(/^temp\d+$/, 'temp'));
    matchBaseline('invitation-post', post);

    await tab('events');
    await expect(rows).toHaveCount(2);
    matchBaseline('invitation-events-edit', await visibleState(events));
    matchBaseline('invitation-edit-post', await submitted(page, () => page.locator('[name="UpdateClient"]').first().click()));
});

test('translation settings', async ({ page }) => {
    const enable = page.locator('input[name="enable_translations"]');
    const content = page.locator('div:has(> form input[name="enable_translations"])').last();
    await page.goto('/site_admin/translation/configuration');
    await expect(enable).toBeVisible();
    matchBaseline('translation-settings', await visibleState(content));
    await enable.check();
    await page.locator('a[href="#google"]').click();
    matchBaseline('translation-settings-enabled', await visibleState(content));
    await page.locator('input[name="translation_handler"][value="google"]').check();
    matchBaseline('translation-settings-post', await submitted(page, () => page.locator('#google [name="StoreLanguageSettings"]').click()));
    await expect(page.locator('[name="DetectLanguageText"]')).toBeVisible();
    matchBaseline('translation-settings-edit', await visibleState(content));
});
