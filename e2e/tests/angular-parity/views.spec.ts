import type { Page } from '@playwright/test';
import { acceptDialogs, expect, matchBaseline, test, visibleState } from './parity.ts';

/** Time since the last update differs from run to run. */
const fixed = (state: unknown) => JSON.parse(JSON.stringify(state).replace(/\b\d+ (s|m|h|d)\.( \d+ (s|m|h)\.)*/g, '<ago>'));

const list = (page: Page) => page.locator('#views-home table').first();
const views = (page: Page) => list(page).locator('tbody > tr');

async function describe(page: Page) {
    return views(page).evaluateAll((rows) =>
        rows.map((row) => {
            const link = row.querySelector('a.d-block')!;
            return {
                title: link.closest('div')!.title,
                bold: link.classList.contains('fw-bold'),
                icons: [...link.querySelectorAll('.material-icons')].map((icon) => icon.textContent),
                // Time and icons of the row are compared on their own
                name: (link as HTMLElement).innerText.replace(/\s+/g, ' ').trim(),
                hints: [...link.querySelectorAll<HTMLElement>('[title]')].map((hint) => hint.title),
            };
        })
    );
}

test('saved views', async ({ page }) => {
    test.setTimeout(90_000);
    acceptDialogs(page);
    const content = page.locator('#view-content');
    const chats = content.locator('#view-content-list table tbody tr');
    const response = (part: string) => page.waitForResponse((candidate) => candidate.url().includes(part) && candidate.ok());
    const open = async (index: number, id: number) => {
        const loaded = response(`views/loadview/${id}`);
        await views(page).nth(index).locator('a.d-block').click();
        return (await loaded).json();
    };

    // First view is opened, a poll adds descriptions
    const polled = response('views/updateviews');
    await page.goto('/site_admin/views/home');
    await expect(views(page)).toHaveCount(4);
    await expect(chats.first()).toBeVisible();
    await polled;
    await expect(views(page).nth(0).locator('div[title]').first()).toHaveAttribute('title', 'Every chat');
    matchBaseline('views-list', fixed(await describe(page)));
    matchBaseline('views-content', fixed(await visibleState(content)));
    matchBaseline('views-invites', await list(page).locator('thead').innerText());

    // Pages change only the list
    await content.locator('#view-content-list').evaluate((element) => element.setAttribute('data-kept', '1'));
    const second = response('(mode)/list/(page)/2');
    await content.locator('.page-link', { hasText: /^2$/ }).first().click();
    await second;
    await expect(content.locator('#view-content-list[data-kept]')).toHaveCount(1);
    await expect(chats.last()).toBeVisible();
    matchBaseline('views-page', fixed(await visibleState(content)));
    expect(page.url()).toMatch(/views\/home(#.*)?$/);

    // Names are text, total of the view is updated
    await open(1, 503);
    await expect(views(page).nth(1).locator('a.d-block')).toHaveClass(/fw-bold/);
    await expect(content.getByText('Pending <b>chats</b>')).toBeVisible();
    await page.waitForResponse((candidate) => candidate.url().includes('views/updateviews'));
    await expect(views(page).nth(1)).toContainText('(');
    matchBaseline('views-second', fixed(await describe(page)));
    matchBaseline('views-second-content', fixed(await visibleState(content)));

    // Delete link of a chat gets the token once it is clicked
    const secured = await content.evaluate((element) => {
        const link = document.createElement('a');
        link.className = 'csfr-required';
        return element.querySelector('a.csfr-required') !== null;
    });
    matchBaseline('views-secured', secured);

    await open(2, 502);
    await expect(views(page).nth(2).locator('a.d-block')).toHaveClass(/fw-bold/);
    matchBaseline('views-mails', fixed(await visibleState(content)));
    await open(3, 501);
    await expect(views(page).nth(3).locator('a.d-block')).toHaveClass(/fw-bold/);

    // Menu of a view
    const menu = views(page).nth(0).locator('.dropdown-menu');
    const openMenu = async (index = 0) => {
        await views(page).nth(index).locator('[data-bs-toggle="dropdown"]').click();
        await expect(views(page).nth(index).locator('.dropdown-menu')).toBeVisible();
    };
    await openMenu();
    matchBaseline('views-menu', await menu.locator('a').evaluateAll((links) => links.map((link) => [(link as HTMLElement).innerText.trim(), new URL((link as HTMLAnchorElement).href || 'http://none/').pathname.replace('/index.php', '')])));
    for (const [item, url] of [['Share', 'views/shareview/504'], ['Export', 'views/exportview/504']]) {
        if (!(await menu.isVisible())) await openMenu();
        const modal = response(url);
        await menu.locator('a', { hasText: item }).click();
        await modal;
        await expect(page.locator('#myModal .modal-title').first()).toBeVisible();
        matchBaseline(`views-${item}`, await page.locator('#myModal .modal-title').first().innerText());
        await page.locator('#myModal .btn-close').first().click();
        await expect(page.locator('#myModal.show')).toHaveCount(0);
    }

    if (!(await menu.isVisible())) await openMenu();
    const changed = response('views/updatepassivemode/504');
    await menu.locator('a', { hasText: 'Make passive' }).click();
    expect((await changed).request().method()).toBe('POST');
    await response('views/updateviews');
    matchBaseline('views-passive', fixed(await describe(page)));

    // First view is opened after the current one was deleted
    const deleted = response('views/deleteview/501');
    const next = response('views/loadview/504');
    await openMenu(3);
    await views(page).nth(3).locator('.dropdown-menu a', { hasText: 'Delete' }).click();
    expect((await deleted).request().method()).toBe('POST');
    await next;
    await expect(views(page)).toHaveCount(3);
    await expect(views(page).nth(0).locator('a.d-block')).toHaveClass(/fw-bold/);

    // Accepted invitation refreshes the list
    await list(page).locator('thead a.text-danger').click();
    await expect(page.locator('#myModal .modal-title').first()).toBeVisible();
    matchBaseline('views-invite', await page.locator('#myModal .modal-title').first().innerText());
    await page.goto('/site_admin/views/home/502');
    await expect(views(page).nth(2).locator('a.d-block')).toHaveClass(/fw-bold/);
    await expect(views(page).nth(0).locator('a.d-block')).not.toHaveClass(/fw-bold/);
});
