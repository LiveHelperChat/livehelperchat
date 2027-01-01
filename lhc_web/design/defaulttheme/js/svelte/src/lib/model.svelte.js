/**
 * Two way binding of a form control and `object[key]`.
 *
 * Differs from `bind:value` in the way existing configurations depend on:
 *  - typed text is trimmed, unless `trim: false` is passed or it is a password;
 *  - a control the operator did not touch never adds or changes a property;
 *  - an empty number is `null`, dates are `Date` objects in the browser time zone.
 *
 * Usage: <input type="text" {@attach model(item, 'name')}>
 *
 * @param {Object} object
 * @param {string|number} key
 * @param {{trim?: boolean, change?: Function, event?: string}} options - `change` runs after the operator changed
 *  the value, `event` is the event which takes the value over
 */
export function model(object, key, { trim = true, change = null, event = null } = {}) {
    return (node) => {
        trim = trim && node.type !== 'password';
        const control = controls[node.tagName === 'SELECT' ? 'select' : node.type] || controls.text;

        const onChange = () => {
            object[key] = control.read(node, trim, object[key]);
            if (change) {
                change(object[key]);
            }
        };

        node.addEventListener(event || control.event, onChange);

        $effect(() => {
            const value = object[key];
            control.write(node, value, trim);
        });

        // Options can be rendered after the value was set.
        let observer = null;
        if (node.tagName === 'SELECT') {
            observer = new MutationObserver(() => control.write(node, object[key]));
            observer.observe(node, { childList: true, subtree: true });
        }

        return () => {
            node.removeEventListener(event || control.event, onChange);
            observer?.disconnect();
        };
    };
}

const pad = (number, length = 2) => String(number).padStart(length, '0');

const time = (date) => pad(date.getHours()) + ':' + pad(date.getMinutes()) + (date.getSeconds() ? ':' + pad(date.getSeconds()) : '');

const isValidDate = (value) => value instanceof Date && !isNaN(value.getTime());

const write = (node, text) => {
    if (node.value !== text) {
        node.value = text;
    }
};

const controls = {
    text: {
        event: 'input',
        read: (node, trim) => (trim ? node.value.trim() : node.value),
        write: (node, value, trim) => {
            const text = value === null || value === undefined ? '' : String(value);
            // Do not take away the space operator has just typed.
            if ((trim ? node.value.trim() : node.value) !== text) {
                node.value = text;
            }
        }
    },
    number: {
        event: 'input',
        read: (node) => (node.value === '' ? null : parseFloat(node.value)),
        write: (node, value) => {
            if ((node.value === '' ? null : parseFloat(node.value)) !== (value ?? null)) {
                node.value = value ?? '';
            }
        }
    },
    checkbox: {
        event: 'change',
        read: (node) => node.checked,
        write: (node, value) => {
            node.checked = value === true;
        }
    },
    radio: {
        event: 'change',
        read: (node) => node.value,
        write: (node, value) => {
            node.checked = String(value) === node.value;
        }
    },
    select: {
        event: 'change',
        read: (node) => node.value,
        write: (node, value) => {
            const text = value === null || value === undefined ? '' : String(value);
            if (node.selectedIndex === -1 || node.value !== text) {
                node.selectedIndex = [...node.options].findIndex((option) => option.value === text);
            }
        }
    },
    'datetime-local': {
        event: 'input',
        read: (node) => (node.value === '' ? null : new Date(node.value)),
        write: (node, value) =>
            write(
                node,
                isValidDate(value)
                    ? pad(value.getFullYear(), 4) + '-' + pad(value.getMonth() + 1) + '-' + pad(value.getDate()) + 'T' + time(value)
                    : ''
            )
    },
    time: {
        event: 'input',
        read: (node, trim, previous) => {
            if (node.value === '') {
                return null;
            }
            const [hours, minutes, seconds] = node.value.split(':');
            const day = isValidDate(previous) ? previous : new Date(1970, 0, 1);
            return new Date(day.getFullYear(), day.getMonth(), day.getDate(), hours, minutes, seconds || 0);
        },
        write: (node, value) => write(node, isValidDate(value) ? time(value) : '')
    }
};
