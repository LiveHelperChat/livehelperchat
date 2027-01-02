/**
 * Small expression language for bindings in HTML, `amount > 10 && type == 'other'`.
 *
 * Expressions are parsed, never evaluated as JavaScript. They can read and assign
 * values of the page and nothing else: there are no function calls, and only own
 * properties are reachable, so `constructor` or `window` do not lead anywhere.
 */
const TOKEN = /\s*(?:(\d+\.?\d*|\.\d+)|('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")|([A-Za-z_$][\w$]*)|(===|!==|==|!=|<=|>=|&&|\|\||[-+*/%<>!=?:;,.()[\]{}]))/y;

const PRECEDENCE = { '||': 1, '&&': 2, '==': 3, '!=': 3, '===': 3, '!==': 3, '<': 4, '>': 4, '<=': 4, '>=': 4, '+': 5, '-': 5, '*': 6, '/': 6, '%': 6 };

const LITERALS = { true: true, false: false, null: null, undefined: undefined };

const OPERATORS = {
    // eslint-disable-next-line eqeqeq
    '==': (a, b) => a == b,
    // eslint-disable-next-line eqeqeq
    '!=': (a, b) => a != b,
    '===': (a, b) => a === b,
    '!==': (a, b) => a !== b,
    '<': (a, b) => a < b,
    '>': (a, b) => a > b,
    '<=': (a, b) => a <= b,
    '>=': (a, b) => a >= b,
    // A value which is not set yet does not turn the result into "undefined10" or NaN
    '+': (a, b) => (a === undefined ? b : b === undefined ? a : a + b),
    '-': (a, b) => (a ?? 0) - (b ?? 0),
    '*': (a, b) => a * b,
    '/': (a, b) => a / b,
    '%': (a, b) => a % b
};

const read = (object, key) => {
    if (object === null || object === undefined || !Object.hasOwn(Object(object), key)) {
        return undefined;
    }
    return object[key];
};

function tokenize(source) {
    const tokens = [];
    TOKEN.lastIndex = 0;
    while (TOKEN.lastIndex < source.trimEnd().length) {
        const position = TOKEN.lastIndex;
        const match = TOKEN.exec(source);
        if (!match) {
            throw new SyntaxError(`Unexpected "${source.slice(position).trim()[0]}"`);
        }
        const [, number, string, name, operator] = match;
        if (number !== undefined) {
            tokens.push({ type: 'value', value: parseFloat(number) });
        } else if (string !== undefined) {
            const escapes = { n: '\n', r: '\r', t: '\t' };
            tokens.push({ type: 'value', value: string.slice(1, -1).replace(/\\(.)/gs, (all, char) => escapes[char] ?? char) });
        } else if (name !== undefined) {
            tokens.push({ type: 'name', value: name });
        } else {
            tokens.push({ type: 'operator', value: operator });
        }
    }
    return tokens;
}

function parse(source) {
    const tokens = tokenize(source);
    let position = 0;

    const peek = (value) => tokens[position]?.type === 'operator' && tokens[position].value === value;
    const accept = (value) => peek(value) && ++position > 0;
    const expect = (value) => {
        if (!accept(value)) {
            throw new SyntaxError(`Expected "${value}"`);
        }
    };

    function statements() {
        const list = [];
        while (position < tokens.length) {
            if (!accept(';')) {
                list.push(assignment());
                if (position < tokens.length) {
                    expect(';');
                }
            }
        }
        return (scope) => list.reduce((result, statement) => statement.get(scope), undefined);
    }

    function assignment() {
        const target = conditional();
        if (!accept('=')) {
            return target;
        }
        if (!target.set) {
            throw new SyntaxError('Only a value can be assigned');
        }
        const value = assignment();
        return {
            get: (scope) => {
                const result = value.get(scope);
                target.set(scope, result);
                return result;
            }
        };
    }

    function conditional() {
        const condition = binary(1);
        if (!accept('?')) {
            return condition;
        }
        const yes = assignment();
        expect(':');
        const no = assignment();
        return { get: (scope) => (condition.get(scope) ? yes.get(scope) : no.get(scope)) };
    }

    function binary(precedence) {
        let left = unary();
        while (tokens[position]?.type === 'operator' && PRECEDENCE[tokens[position].value] >= precedence) {
            const operator = tokens[position++].value;
            const a = left;
            const b = binary(PRECEDENCE[operator] + 1);
            if (operator === '&&') {
                left = { get: (scope) => a.get(scope) && b.get(scope) };
            } else if (operator === '||') {
                left = { get: (scope) => a.get(scope) || b.get(scope) };
            } else {
                left = { get: (scope) => OPERATORS[operator](a.get(scope), b.get(scope)) };
            }
        }
        return left;
    }

    function unary() {
        if (accept('!')) {
            const value = unary();
            return { get: (scope) => !value.get(scope) };
        }
        if (accept('-')) {
            const value = unary();
            return { get: (scope) => -(value.get(scope) ?? 0) };
        }
        if (accept('+')) {
            const value = unary();
            return { get: (scope) => +(value.get(scope) ?? 0) };
        }
        return member(primary());
    }

    function member(object) {
        while (true) {
            let key;
            if (accept('.')) {
                const token = tokens[position++];
                if (token?.type !== 'name') {
                    throw new SyntaxError('Expected a name after "."');
                }
                key = () => token.value;
            } else if (accept('[')) {
                key = assignment().get;
                expect(']');
            } else if (peek('(')) {
                throw new SyntaxError('Functions are not supported');
            } else {
                return object;
            }
            const parent = object;
            object = {
                get: (scope) => read(parent.get(scope), key(scope)),
                set: (scope, value) => {
                    let container = parent.get(scope);
                    if (container === undefined && parent.set) {
                        container = Object.create(null);
                        parent.set(scope, container);
                    }
                    if (container !== null && typeof container === 'object') {
                        write(container, key(scope), value);
                    }
                }
            };
        }
    }

    function primary() {
        const token = tokens[position++];
        if (token === undefined) {
            throw new SyntaxError('Unexpected end');
        }
        if (token.type === 'value') {
            return { get: () => token.value };
        }
        if (token.type === 'name') {
            if (Object.hasOwn(LITERALS, token.value)) {
                return { get: () => LITERALS[token.value] };
            }
            return {
                get: (scope) => read(scope, token.value),
                set: (scope, value) => write(scope, token.value, value)
            };
        }
        if (token.value === '(') {
            const value = assignment();
            expect(')');
            return value;
        }
        if (token.value === '[') {
            const items = list(']', assignment);
            return { get: (scope) => items.map((item) => item.get(scope)) };
        }
        if (token.value === '{') {
            const entries = list('}', () => {
                const key = tokens[position++];
                if (key === undefined || key.type === 'operator') {
                    throw new SyntaxError('Expected a key');
                }
                expect(':');
                return [String(key.value), assignment()];
            });
            return {
                get: (scope) => {
                    const object = Object.create(null);
                    entries.forEach(([key, value]) => (object[key] = value.get(scope)));
                    return object;
                }
            };
        }
        throw new SyntaxError(`Unexpected "${token.value}"`);
    }

    function list(end, item) {
        const items = [];
        while (!accept(end)) {
            items.push(item());
            if (!peek(end)) {
                expect(',');
            }
        }
        return items;
    }

    return statements();
}

const write = (object, key, value) => {
    Object.defineProperty(object, key, { value, writable: true, enumerable: true, configurable: true });
};

const compiled = new Map();

/**
 * @param {string} source
 * @returns {Function|null} `(scope) => value`, null if the expression is not supported
 */
export function compile(source) {
    if (!compiled.has(source)) {
        let expression = null;
        try {
            expression = parse(source);
        } catch (e) {
            console.warn(`Expression "${source}" is not supported. ${e.message}`);
        }
        compiled.set(source, expression);
    }
    return compiled.get(source);
}

/**
 * Text with `{{ expression }}` in it. A not supported expression stays as it is written.
 *
 * @param {string} template
 * @returns {Function|null} `(scope) => string`, null if there is nothing to replace
 */
export function interpolate(template) {
    if (!template.includes('{{')) {
        return null;
    }
    const parts = template.split(/(\{\{[\s\S]*?\}\})/).map((part, index) => {
        const expression = index % 2 === 1 ? compile(part.slice(2, -2)) : null;
        return expression ? (scope) => format(expression(scope)) : () => part;
    });
    return (scope) => parts.map((part) => part(scope)).join('');
}

function format(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return typeof value === 'object' ? JSON.stringify(value) : String(value);
}
