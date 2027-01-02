import { compile, interpolate } from './expression.js';

/** Attributes which are only set while the expression is true. */
const FLAGS = ['checked', 'disabled', 'readonly', 'required', 'selected'];

/** Attributes of AngularJS which need no handling. */
const IGNORED = ['non-bindable', 'cloak', 'app', 'form', 'trim'];

/**
 * Connects form controls with the parts of a server rendered page depending on them.
 *
 *   model="name"          value of a form control
 *   init="name = 1"       initial values
 *   show, hide, if        the element is visible, hidden, a part of the page
 *   class="{'a': name}"   classes, any other class of the element is kept
 *   style="color:{{a}}"   style attribute with expressions
 *   bind="name"           text of the element
 *   template              own text of the element has {{ expressions }}, for <style>
 *   change, click         expression to run on the event
 *   checked, disabled, readonly, required, selected
 *
 * @param {Element} root
 * @param {string} prefix - prefix of the attributes, `data-lhc-` or `ng-`
 * @param {boolean} everywhere - replace {{ expressions }} in any text and attribute
 */
export function bind(root, prefix, everywhere = false) {
    const scope = Object.create(null);
    const views = [];
    const models = [];

    const render = () => views.forEach((view) => view());

    const view = (source, apply) => {
        const expression = compile(source);
        expression && views.push(() => apply(expression(scope)));
    };

    const directives = {
        init: (node, source) => compile(source)?.(scope),
        model: (node, source) => bindModel(node, source),
        show: (node, source) => view(source, visibility(node)),
        hide: (node, source) => {
            const setVisible = visibility(node);
            view(source, (value) => setVisible(!value));
        },
        if: (node, source) => {
            const place = document.createComment(source);
            view(source, (value) => {
                if (value && place.isConnected) {
                    place.replaceWith(node);
                } else if (!value && node.isConnected) {
                    node.replaceWith(place);
                }
            });
        },
        class: (node, source) =>
            view(source, (classes) =>
                Object.entries(classes ?? {}).forEach(([names, value]) =>
                    names.split(' ').forEach((name) => name && node.classList.toggle(name, !!value))
                )
            ),
        style: (node, source) => {
            const text = interpolate(source);
            text &&
                views.push(() => {
                    node.setAttribute('style', text(scope));
                    node.hidden && hideElement(node);
                });
        },
        bind: (node, source) => view(source, (value) => (node.textContent = value ?? '')),
        template: (node) => {
            const text = interpolate(node.textContent);
            text && views.push(() => setIfChanged(node, 'textContent', text(scope)));
        },
        change: (node, source) => listen(node, 'change', source),
        click: (node, source) => listen(node, 'click', source)
    };

    FLAGS.forEach((name) => {
        directives[name] = (node, source) =>
            view(source, (value) => (name in node ? (node[name] = !!value) : node.toggleAttribute(name, !!value)));
    });

    function listen(node, event, source) {
        const expression = compile(source);
        // jQuery also reports the events which plugins trigger with it
        expression &&
            jQuery(node).on(event, () => {
                expression(scope);
                render();
            });
    }

    function bindModel(node, source) {
        const get = compile(source);
        // A temporary value is assigned to `source`, so the target can be any property
        const set = compile(`${source} = $value`);
        if (!get || !set) {
            return;
        }

        const assign = (value) => {
            scope.$value = value;
            set(scope);
        };

        models.push(() => {
            const initial = get(scope) === undefined ? initialValue(node) : undefined;
            if (initial !== undefined) {
                assign(initial);
            }
        });
        views.push(() => writeControl(node, get(scope)));

        jQuery(node).on(node.tagName === 'SELECT' || /^(checkbox|radio)$/.test(node.type) ? 'change' : 'input change', () => {
            assign(readControl(node));
            render();
        });
    }

    function bindText(node) {
        const text = interpolate(node.data);
        text && views.push(() => setIfChanged(node, 'data', text(scope)));
    }

    function visit(node) {
        if (node.nodeType === Node.TEXT_NODE) {
            everywhere && bindText(node);
            return;
        }
        if (node.nodeType !== Node.ELEMENT_NODE || node.tagName === 'SCRIPT' || node.hasAttribute('ng-non-bindable')) {
            return;
        }

        [...node.attributes].forEach(({ name, value }) => {
            if (name.startsWith(prefix)) {
                const directive = name.slice(prefix.length);
                if (Object.hasOwn(directives, directive)) {
                    directives[directive](node, value);
                } else if (everywhere && !IGNORED.includes(directive)) {
                    console.warn(`Attribute "${name}" is not supported.`, node);
                }
            } else if (everywhere) {
                const text = interpolate(value);
                text && views.push(() => node.getAttribute(name) !== text(scope) && node.setAttribute(name, text(scope)));
            }
        });

        [...node.childNodes].forEach(visit);
    }

    visit(root);
    models.forEach((initialise) => initialise());
    render();
}

// The attribute alone is not enough, classes like d-flex would show the element again
const hideElement = (node) => node.style.setProperty('display', 'none', 'important');

function visibility(node) {
    const display = node.style.display;
    return (visible) => {
        node.hidden = !visible;
        if (visible) {
            node.style.display = display;
        } else {
            hideElement(node);
        }
    };
}

function setIfChanged(node, property, value) {
    if (node[property] !== value) {
        node[property] = value;
    }
}

function readControl(node) {
    switch (node.type) {
        case 'checkbox':
            return node.checked;
        case 'number':
        case 'range':
            return node.value === '' ? null : parseFloat(node.value);
        case 'radio':
        case 'password':
            return node.value;
        case 'select-multiple':
            return [...node.selectedOptions].map((option) => option.value);
        default:
            return node.value.trim();
    }
}

/** Value the page was rendered with, undefined if nothing was set. */
function initialValue(node) {
    if (node.type === 'checkbox') {
        return node.checked || undefined;
    }
    if (node.type === 'radio') {
        return node.checked ? node.value : undefined;
    }
    if (node.tagName === 'SELECT') {
        return node.querySelector('option[selected]') ? readControl(node) : undefined;
    }
    return node.value === '' ? undefined : readControl(node);
}

function writeControl(node, value) {
    if (node.type === 'file') {
        return;
    }
    if (node.type === 'checkbox') {
        node.checked = !!value;
    } else if (node.type === 'radio') {
        node.checked = value !== undefined && String(value) === node.value;
    } else if (node.type === 'select-multiple') {
        [...node.options].forEach((option) => (option.selected = (value ?? []).includes(option.value)));
    } else if (node.tagName === 'SELECT') {
        const text = String(value ?? '');
        node.selectedIndex = [...node.options].findIndex((option) => option.value === text);
    } else if (readControl(node) !== (value ?? (node.type === 'number' || node.type === 'range' ? null : ''))) {
        // Text being typed is not replaced by its trimmed version
        node.value = value ?? '';
    }
}
