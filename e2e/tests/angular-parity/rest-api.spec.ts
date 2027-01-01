import type { Locator } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, submitted, test, visibleState as allState } from './parity.ts';

const TABS = ['params-rest', 'authorization-rest', 'headers-rest', 'body-rest', 'userparams-rest', 'outputrest-rest', 'conditions-rest', 'remote-msg', 'polling', 'streaming'];

/** Fields of the editor used to have names which are not read by PHP. */
async function visibleState(container: Locator) {
    const state = await allState(container);
    state.controls.forEach((control) => /^(configuration|log_code|method)$/.test(String(control.name)) && delete control.name);
    return state;
}

/** Every field gets a value of its own, so a mixed up name can not stay unnoticed. */
async function fillAll(container: Locator, prefix: string) {
    const texts = container.locator('input[type="text"]:visible, input[type="password"]:visible, textarea:visible');
    for (let index = 0; index < (await texts.count()); index++) {
        await texts.nth(index).fill(` ${prefix} ${index} `);
    }
    const numbers = container.locator('input[type="number"]:visible');
    for (let index = 0; index < (await numbers.count()); index++) {
        await numbers.nth(index).fill(String(index + 2));
    }
    const checks = container.locator('input[type="checkbox"]:visible:enabled');
    for (let index = 0; index < (await checks.count()); index++) {
        await checks.nth(index).check();
    }
}

/** Only these fields are saved, the configuration used to be submitted twice and PHP takes the last one. */
function saved(post: Record<string, any>) {
    const { name, description } = post;
    const configuration = [post.configuration].flat().at(-1).json;
    const ids: string[] = [];
    // Identifiers have a time in them, only references are compared
    const json = JSON.parse(
        JSON.stringify(configuration).replace(/"(temp\d+)"/g, (match, id) => {
            if (!ids.includes(id)) ids.push(id);
            return `"id ${ids.indexOf(id)}"`;
        })
    );
    return { name, description, configuration: json };
}

test('rest api', async ({ page }) => {
    test.setTimeout(90_000);
    acceptDialogs(page);
    const form = page.locator('form:has([name="configuration"])');
    const requests = form.locator('a[href^="#param-tab-"]');
    const request = form.locator('.tab-pane[id^="param-tab-"]:visible');
    const button = (container: Locator, name: string) => container.locator('button:visible', { hasText: name });
    const openTab = async (id: string, index = 0) => {
        await request.locator(`a[href="#${id}-${index}"]`).click();
        await expect(form.locator(`#${id}-${index}`)).toBeVisible();
        return form.locator(`#${id}-${index}`);
    };
    const save = async () => saved(await submitted(page, () => form.locator('input[name="Update_bot"]').click()));

    await page.goto('/site_admin/genericbot/newrestapi');
    await expect(form.getByText('Add request')).toBeVisible();
    matchBaseline('rest-new', await visibleState(form));

    await form.locator('input[name="name"]').fill('Parity API');
    await form.locator('input[name="description"]').fill('Parity description');
    await form.locator('.form-group', { hasText: /^\s*Host/ }).locator('input').fill(' https://example.org ');
    await form.locator('label', { hasText: 'in audit log' }).locator('input').check();
    matchBaseline('rest-logging', await visibleState(form));
    await form.locator('label', { hasText: 'as system messages' }).locator('input').check();
    await form.getByPlaceholder('200', { exact: true }).fill(' 200,404 ');
    await form.locator('label', { hasText: 'Skip request body' }).locator('input').check();
    await form.locator('label', { hasText: 'Enable cache' }).locator('input').check();

    await button(form, 'Add request').click();
    await expect(requests).toHaveCount(1);
    await expect(requests).toHaveText(/Request 1/);
    for (const id of TABS) {
        await openTab(id);
        matchBaseline(`rest-empty-${id}`, await visibleState(request));
    }

    await request.locator('.form-group', { hasText: 'Name of the request' }).locator('input').last().fill('Beta');
    await expect(requests).toHaveText(/Beta/);
    await request.getByText('Tab position').locator('xpath=..').locator('input').fill('5');
    await request.locator('.form-group', { hasText: 'Method' }).locator('select').first().selectOption('POST');
    await request.locator('.form-group', { hasText: 'Protocol' }).locator('select').last().selectOption('3');
    await request.locator('.form-group', { hasText: 'Sub URL' }).locator('input').last().fill('/v1 ');
    await request.getByText('Maximum execution time').locator('xpath=..').locator('input').fill('30');
    await request.locator('label', { hasText: 'Split message' }).locator('input').check();

    for (const id of ['params-rest', 'headers-rest', 'conditions-rest']) {
        const pane = await openTab(id);
        for (let row = 0; row < 3; row++) {
            await button(pane, 'Add').click();
            await expect(pane.getByPlaceholder('Key')).toHaveCount(row + 1);
        }
        await fillAll(pane, id);
        await pane.locator('button.btn-danger').nth(1).click();
        await expect(pane.getByPlaceholder('Key')).toHaveCount(2);
        if (id === 'conditions-rest') {
            await pane.locator('select').first().selectOption('gte');
        }
        matchBaseline(`rest-rows-${id}`, await visibleState(pane));
    }

    const authorization = await openTab('authorization-rest');
    for (const method of ['basicauth', 'NTLMauth', 'bearer', 'apikey']) {
        await authorization.locator('select').first().selectOption(method);
        await expect(authorization.locator('input[type="password"]')).toHaveCount(1);
        matchBaseline(`rest-auth-${method}`, await visibleState(authorization));
        await fillAll(authorization, method);
    }
    await authorization.locator('select').nth(1).selectOption('queryparams');

    const body = await openTab('body-rest');
    await body.locator('select').first().selectOption('form-data');
    await button(body, 'Add param').click();
    await fillAll(body, 'post');
    matchBaseline('rest-body-form', await visibleState(body));
    await body.locator('select').first().selectOption('raw');
    await expect(body.locator('textarea')).toHaveCount(2);
    await fillAll(body, 'raw');
    await body.locator('select').nth(1).selectOption('json');
    matchBaseline('rest-body-raw', await visibleState(body));

    const user = await openTab('userparams-rest');
    await button(user, 'Add param').click();
    await button(user, 'Add param').click();
    await expect(user.locator('select')).toHaveCount(2);
    await fillAll(user, 'user');
    await user.locator('select').last().selectOption('body_param');
    matchBaseline('rest-user', await visibleState(user));

    const output = await openTab('outputrest-rest');
    await button(output, 'Add combination').click();
    await button(output, 'Add combination').click();
    await button(output, 'Add combination').click();
    await expect(output.locator('.nav-link')).toHaveCount(3);
    matchBaseline('rest-output-empty', await visibleState(output));
    const pane = output.locator('.tab-pane:visible');
    for (let index = 0; index < 2; index++) {
        await output.locator('.nav-link').nth(index).click();
        await expect(output.locator('.nav-link').nth(index)).toHaveClass(/active/);
        await expect(pane).toHaveCount(1);
        await pane.locator('select').nth(1).selectOption('eq');
        await pane.locator('select').nth(2).selectOption('like');
        await fillAll(pane, `output ${index}`);
        // Enabled only after other options were chosen
        await fillAll(pane, `output ${index}`);
        await pane.locator('select').first().selectOption(index ? 'xml' : '');
        matchBaseline(`rest-output-${index}`, await visibleState(output));
    }
    await output.locator('.nav-link').first().click();
    await pane.locator('select').nth(1).selectOption('notempty');
    await pane.locator('label', { hasText: 'Content of response is streamed' }).locator('input').uncheck();
    matchBaseline('rest-output-changed', await visibleState(output));

    for (const id of ['remote-msg', 'polling', 'streaming']) {
        const container = await openTab(id);
        await fillAll(container, id);
        matchBaseline(`rest-filled-${id}`, await visibleState(container));
    }

    // Second request is shown before the first one because of its position
    await button(form, 'Add request').click();
    await expect(requests).toHaveCount(2);
    await expect(requests.first()).toHaveClass(/active/);
    await request.locator('.form-group', { hasText: 'Name of the request' }).locator('input').last().fill('Alpha');
    matchBaseline('rest-two', await requests.allInnerTexts());

    // Clone keeps everything except the identifier
    await requests.nth(1).click();
    await expect(requests.nth(1)).toHaveClass(/active/);
    await button(request, 'Clone').click();
    await expect(requests).toHaveCount(3);
    await expect(requests.nth(2)).toHaveClass(/active/);
    await request.locator('.form-group', { hasText: 'Name of the request' }).locator('input').last().fill('Gamma');
    await request.getByText('Tab position').locator('xpath=..').locator('input').fill('1');
    await request.getByText('Tab position').locator('xpath=..').locator('input').blur();
    await expect(requests.nth(1)).toHaveText(/Gamma/);
    matchBaseline('rest-three', await requests.allInnerTexts());
    matchBaseline('rest-new-post', await save());

    // Saved secrets are only marked as configured
    await expect(requests).toHaveCount(3);
    matchBaseline('rest-edit', await visibleState(form));
    await requests.nth(2).click();
    await expect(requests.nth(2)).toHaveClass(/active/);
    await expect(request.locator('a[href="#authorization-rest-2"]')).toBeVisible();
    await openTab('authorization-rest', 2);
    const secret = form.locator('#authorization-rest-2');
    matchBaseline('rest-secret', await visibleState(secret));
    await secret.locator('input[type="checkbox"]').check();
    matchBaseline('rest-secret-clear', await visibleState(secret));
    await secret.locator('input[type="checkbox"]').uncheck();
    await secret.locator('input[type="password"]').fill(' new secret ');
    await requests.nth(1).click();
    await openTab('authorization-rest', 1);
    await form.locator('#authorization-rest-1 input[type="checkbox"]').check();
    matchBaseline('rest-edit-post', await save());

    // Address of the page remembers the opened tab
    expect(new URL(page.url()).hash.replace('!#', '')).toBe('#authorization-rest-1');
    await requests.nth(1).click();
    await expect(form.locator('#authorization-rest-1')).toBeVisible();
    matchBaseline('rest-remembered', await visibleState(form.locator('#authorization-rest-1')));

    await button(request, 'Delete').first().click();
    await expect(requests).toHaveCount(2);
    matchBaseline('rest-deleted-post', await save());
    matchBaseline('rest-untouched-post', await save());
});
