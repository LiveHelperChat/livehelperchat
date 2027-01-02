import { tick } from 'svelte';

/**
 * Loads translations and allows the form to be submitted.
 *
 * Until then lhkernel/component_guard.tpl.php holds back the submit, fields the
 * component renders would be missing in the request.
 */
export async function componentReady(host, initTranslations, render) {
    await initTranslations();
    render();
    await tick();
    host.removeAttribute('data-lhc-loading');
    // The opened tab of the page can be one the component has just rendered, see LHC.svelte
    host.dispatchEvent(new CustomEvent('lhcComponentReady', { bubbles: true }));
}

/** JSON passed by the back office, `fallback` if it is empty or not valid. */
export function parseJSON(value, fallback) {
    if (typeof value !== 'string') {
        return value ?? fallback;
    }
    try {
        return JSON.parse(value) ?? fallback;
    } catch (e) {
        return fallback;
    }
}

/** Keeps a hidden form field in sync with the edited data. */
export function setField(selector, value) {
    const field = document.querySelector(selector);
    if (field) {
        field.value = typeof value === 'string' ? value : JSON.stringify(value);
    }
}

/** Moves a list item by `offset`, does nothing at the ends of the list. */
export function moveItem(list, item, offset) {
    const index = list.indexOf(item);
    const target = index + offset;
    if (index > -1 && target > -1 && target < list.length) {
        list.splice(target, 0, list.splice(index, 1)[0]);
    }
}
