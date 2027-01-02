import { createI18n } from '../i18n/createI18n.js';

export const { t, initTranslations } = createI18n('bo_translations');

/** Languages and their dialects, `[{lang: {id, name}, items: [{lang_code, short_code, lang_name}]}]`. */
export const dialects = () => window['languageDialects'] || [];

const groups = {};

/** Translations of one field, shared by the elements rendering its tabs and its tab panes. */
export function translationGroup(identifier) {
    return (groups[identifier] ??= new TranslationGroup());
}

class TranslationGroup {
    translations = $state([]);

    // One search for all the tabs of the field, "*" lists every language
    query = $state('');

    load(translations) {
        this.translations = translations.map((translation) => this.#row(translation));
        this.query = this.translations.at(-1)?.languages.length === 0 ? '*' : '';
    }

    add() {
        this.translations.push(this.#row({ content: '', languages: [] }));
        this.query = '*';
    }

    remove(translation) {
        this.translations.splice(this.translations.indexOf(translation), 1);
    }

    #row({ content, languages }) {
        languages = Object.values(languages ?? []);
        return {
            content: content ?? '',
            languages,
            // Languages with their dialects unfolded
            unfolded: {},
            // Languages ticked as a whole, they stay listed while the search is empty
            complete: Object.fromEntries(
                dialects().map((dialect) => [dialect.lang.id, codes(dialect).every((code) => languages.includes(code))])
            )
        };
    }
}

const codes = (dialect) => dialect.items.flatMap((item) => (item.short_code ? [item.lang_code, item.short_code] : [item.lang_code]));

/** Ticks one code of a language. */
export function toggleCode(translation, code) {
    const index = translation.languages.indexOf(code);
    if (index > -1) {
        translation.languages.splice(index, 1);
    } else {
        translation.languages.push(code);
    }
}

/** Ticks every code of a language. */
export function toggleDialect(translation, dialect, checked) {
    translation.complete[dialect.lang.id] = checked;
    const changed = codes(dialect);
    if (checked) {
        translation.languages.push(...new Set(changed.filter((code) => !translation.languages.includes(code))));
    } else {
        translation.languages = translation.languages.filter((code) => !changed.includes(code));
    }
}

/** Codes shown in a tab, only the short ones if there are any. */
export function languageSummary({ languages }) {
    const short = languages.filter((code) => code.length === 2);
    return (short.length > 0 ? short : languages).join(', ');
}
