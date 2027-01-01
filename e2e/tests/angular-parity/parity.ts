import { test as base, expect as baseExpect, type Locator, type Page, type Request } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

/**
 * Behaviour recorded from the AngularJS version of the back office.
 *
 * The files in `__baseline__` were captured by running these same specs against
 * the last commit which used AngularJS (8f7c0db1d). Record them again only from
 * a known good version:
 *
 *   PARITY=1 PARITY_RECORD=1 BASE_URL=http://127.0.0.1:8001 npx playwright test --project=angular-parity
 */
const BASELINE_DIR = process.env.PARITY_BASELINE_DIR || path.join(import.meta.dirname, '__baseline__');
const RECORD = process.env.PARITY_RECORD === '1';

/** Pages are local and small, a missing element should fail fast. */
export const expect = baseExpect.configure({ timeout: 10_000 });

export type Posted = Record<string, unknown>;

type ParityFixtures = {
    /** JavaScript errors raised by the page. */
    pageErrors: string[];
    noAngular: void;
};

export const test = base.extend<ParityFixtures>({
    // Fixed zone, stored dates depend on it.
    timezoneId: 'Europe/Vilnius',
    actionTimeout: 10_000,

    pageErrors: [
        async ({ page }, use) => {
            const errors: string[] = [];
            page.on('pageerror', (error) => errors.push(error.message));
            await use(errors);
            if (!RECORD) {
                expect(errors, 'page raised JavaScript errors').toEqual([]);
            }
        },
        { auto: true },
    ],

    noAngular: [
        async ({ page }, use) => {
            await use();
            if (!RECORD) {
                // Bundles have hashed names, only the global tells if AngularJS was loaded.
                expect(await page.evaluate(() => 'angular' in window), 'AngularJS was loaded').toBe(false);
            }
        },
        { auto: true },
    ],
});

/** Compares data with the recorded one, or records it. */
export function matchBaseline(name: string, data: unknown) {
    const file = path.join(BASELINE_DIR, `${name}.json`);
    // Both versions run on this computer, only the port differs
    const current = JSON.parse(JSON.stringify(data).replace(/https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?/g, '<host>'));

    if (RECORD) {
        fs.mkdirSync(BASELINE_DIR, { recursive: true });
        fs.writeFileSync(file, JSON.stringify(current, null, 2) + '\n');
        return;
    }

    expect(current, name).toEqual(JSON.parse(fs.readFileSync(file, 'utf8')));
}

function normaliseText(text: string) {
    return text
        .replace(/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/g, '<now>')
        .replace(/\s+/g, ' ')
        .trim();
}

/** Dates the back office fills in by default with the current time, `08:30:00.000` is shown as `08:30`. */
function normaliseNow(value: string) {
    value = value.replace(/^((?:\d{4}-\d{2}-\d{2}T)?\d{2}:\d{2}):00\.000$/, '$1');
    const date = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value) ? Date.parse(value) : NaN;
    return Math.abs(date - Date.now()) < 24 * 3600 * 1000 ? '<now>' : value;
}

function parseValue(value: string): unknown {
    if (/^\s*[[{]/.test(value)) {
        try {
            // AngularJS added its own row identifier to the saved data.
            return { json: JSON.parse(value, (key, item) => (key === '$$hashKey' ? undefined : item)) };
        } catch {
            return value;
        }
    }
    return normaliseNow(value.replace(/\r\n/g, '\n'));
}

function parseBody(request: Request): [string, string][] {
    const body = request.postDataBuffer()?.toString('utf8') ?? '';
    const type = request.headers()['content-type'] ?? '';
    const boundary = type.match(/boundary=(.+)$/)?.[1];

    if (!boundary) {
        return [...new URLSearchParams(body).entries()];
    }

    return body
        .split(`--${boundary}`)
        .slice(1, -1)
        .map((part) => {
            const [head, ...rest] = part.replace(/^\r\n/, '').split('\r\n\r\n');
            const name = head.match(/name="([^"]*)"/)?.[1] ?? '';
            const file = head.match(/filename="([^"]*)"/)?.[1];
            return [name, file !== undefined ? `<file:${file}>` : rest.join('\r\n\r\n').replace(/\r\n$/, '')] as [string, string];
        });
}

/** Runs the action which submits a form and returns the submitted fields. */
export async function submitted(page: Page, action: () => Promise<unknown>): Promise<Posted> {
    const [request] = await Promise.all([
        page.waitForRequest((candidate) => candidate.method() === 'POST' && candidate.isNavigationRequest()),
        action(),
    ]);
    await page.waitForLoadState('load');

    const fields: Record<string, unknown[]> = {};
    for (const [name, value] of parseBody(request)) {
        // Placeholder AngularJS submitted for a select without a matching option.
        if (/csfr|csrf/i.test(name) || /^\? .* \?$/.test(value)) {
            continue;
        }
        (fields[name] ??= []).push(parseValue(value));
    }

    return Object.fromEntries(
        Object.keys(fields)
            .sort()
            .map((name) => [name, fields[name].length === 1 ? fields[name][0] : fields[name]])
    );
}

/** What an operator sees in a container: its text and the state of every visible control. */
export async function visibleState(container: Locator) {
    const state = await container.evaluate((root) => {
        const visible = (element: Element) =>
            element.checkVisibility({ checkVisibilityCSS: true }) && element.getClientRects().length > 0;

        const controls = [...root.querySelectorAll('input,select,textarea,button')].filter(visible).map((element) => {
            const input = element as HTMLInputElement;
            const control: Record<string, unknown> = { tag: element.tagName.toLowerCase() };
            if (element.tagName === 'INPUT') control.type = input.type;
            if (input.name) control.name = input.name;
            if (input.placeholder) control.placeholder = input.placeholder;
            if (element.title) control.title = element.title;
            if (input.disabled) control.disabled = true;
            if (element.tagName === 'BUTTON' || /^(button|submit)$/.test(input.type)) {
                return {
                    tag: 'button',
                    ...(input.name && { name: input.name }),
                    ...(element.title && { title: element.title }),
                    ...(input.disabled && { disabled: true }),
                    text: element.tagName === 'BUTTON' ? element.textContent : input.value,
                };
            } else if (element.tagName === 'SELECT') {
                const select = element as HTMLSelectElement;
                const real = [...select.options].filter((option) => !/^\? .* \?$/.test(option.value));
                const selected = [...select.selectedOptions].filter((option) => real.includes(option));
                control.value = selected.map((option) => option.text);
                control.options = real.length > 60 ? real.length : real.map((option) => `${option.value}|${option.text.trim()}`);
            } else if (input.type === 'checkbox' || input.type === 'radio') {
                control.value = input.value;
                control.checked = input.checked;
            } else {
                control.value = input.value;
            }
            return control;
        });

        // Buttons and lists are described by the controls.
        const hidden = [...root.querySelectorAll<HTMLElement>('button,select')];
        const before = hidden.map((element) => element.style.visibility);
        hidden.forEach((element) => (element.style.visibility = 'hidden'));
        const text = (root as HTMLElement).innerText;
        hidden.forEach((element, index) => (element.style.visibility = before[index]));

        return { text, controls };
    });

    return {
        text: normaliseText(state.text.replace(/\u00a0/g, ' ')),
        controls: state.controls.map((control) =>
            Object.fromEntries(
                Object.entries(control).map(([key, value]) => [
                    key,
                    typeof value !== 'string' ? value : key === 'text' ? normaliseText(value) : normaliseNow(value),
                ])
            )
        ),
    };
}

/** Accepts every confirm() raised by the page. */
export function acceptDialogs(page: Page) {
    page.on('dialog', (dialog) => dialog.accept());
}
