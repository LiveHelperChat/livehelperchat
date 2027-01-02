/** Comparison operators, `label` is set if the operator has a translated name. */
export const OPERATORS = [
    { value: 'gt', sign: '>' },
    { value: 'gte', sign: '>=' },
    { value: 'lt', sign: '<' },
    { value: 'lte', sign: '<=' },
    { value: 'eq', sign: '=' },
    { value: 'neq', sign: '!=' },
    { value: 'like', label: /* t */ 'text_like' },
    { value: 'notlike', label: /* t */ 'text_not_like' }
];

/** Identifier of a new row, bot triggers refer to responses by it. */
export function temporaryId(list = []) {
    let id = 'temp' + new Date().getTime();
    while (list.some((item) => item.id == id)) {
        id += '1';
    }
    return id;
}

/** Adds an empty row to `object[name]`, configurations saved by older versions can miss the list. */
export function addRow(object, name) {
    object[name] ??= [];
    object[name].push({ key: '', value: '', id: temporaryId(object[name]) });
}

export function removeRow(list, row) {
    list.splice(list.indexOf(row), 1);
}

/** Calls `opened` with the link of a tab opened by a click or a keyboard, usage: <ul {@attach onTab(...)}> */
export const onTab = (opened) => (node) => {
    const listener = (event) => event.target.closest('[role="tablist"]') === node && opened(event.target);
    node.addEventListener('shown.bs.tab', listener);
    return () => node.removeEventListener('shown.bs.tab', listener);
};
