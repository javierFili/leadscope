import { computed, reactive } from 'vue';
import en from '../../../lang/en.json';
import es from '../../../lang/es.json';
import it from '../../../lang/it.json';

/**
 * Single translation source shared with Laravel: lang/{es,it}.json.
 * Keys are the English strings; missing keys fall back to the key itself (English).
 * Placeholders use Laravel's syntax: t('Hello :name', { name: 'Ana' }).
 */
const dictionaries = { en, es, it };
export const LOCALES = { es: 'Español', it: 'Italiano', en: 'English' };
const INTL = { en: 'en-GB', es: 'es-ES', it: 'it-IT' };

export const i18nState = reactive({ locale: 'en' });

export function setLocale(locale) {
    i18nState.locale = dictionaries[locale] ? locale : 'en';
    if (typeof document !== 'undefined') document.documentElement.lang = i18nState.locale;
}

export function t(key, params = {}) {
    if (key === null || key === undefined) return '';
    let text = dictionaries[i18nState.locale]?.[key] ?? key;
    Object.keys(params).sort((a, b) => b.length - a.length).forEach((name) => {
        text = text.split(`:${name}`).join(String(params[name] ?? ''));
    });
    return text;
}

/** Intl locale tag for dates/numbers (es-ES, it-IT, en-GB). */
export function intlLocale() {
    return INTL[i18nState.locale] ?? 'en-GB';
}

export function useI18n() {
    return { t, locale: computed(() => i18nState.locale), intlLocale };
}

export const i18nPlugin = {
    install(app) {
        app.config.globalProperties.$t = t;
    },
};
