import { afterEach, describe, expect, it } from 'vitest';
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { t, setLocale, intlLocale, LOCALES } from '@/i18n';
import es from '../../../lang/es.json';
import itDict from '../../../lang/it.json';

afterEach(() => setLocale('en'));

describe('t()', () => {
    it('translates per locale and falls back to English', () => {
        setLocale('es');
        expect(t('Administrator')).toBe('Administrador');
        setLocale('it');
        expect(t('Administrator')).toBe('Amministratore');
        expect(t('A string nobody translated')).toBe('A string nobody translated');
        setLocale('en');
        expect(t('Administrator')).toBe('Administrator');
    });

    it('replaces Laravel-style placeholders, longest name first', () => {
        expect(t(':count of :count_total', { count: 2, count_total: 9 })).toBe('2 of 9');
    });

    it('rejects unsupported locales and maps Intl tags', () => {
        setLocale('de');
        expect(intlLocale()).toBe('en-GB');
        setLocale('it');
        expect(intlLocale()).toBe('it-IT');
        expect(Object.keys(LOCALES).sort()).toEqual(['en', 'es', 'it']);
    });
});

describe('dictionary coverage', () => {
    const files = [];
    const walk = (dir) => readdirSync(dir).forEach((f) => {
        const p = join(dir, f);
        if (statSync(p).isDirectory()) { if (f !== '__tests__' && f !== 'i18n') walk(p); } else if (/\.(vue|js)$/.test(f)) files.push(p);
    });
    walk(resolve(__dirname, '..'));

    it('every literal $t()/t() key in the frontend exists in es.json and it.json', () => {
        const missing = new Set();
        const re = /(?:\$t|\bt)\(\s*(['"])((?:\\.|(?!\1).)+)\1/g;
        for (const file of files) {
            const src = readFileSync(file, 'utf8');
            for (const m of src.matchAll(re)) {
                const key = m[2].replace(/\\(['"\\])/g, '$1');
                if (!(key in es) || !(key in itDict)) missing.add(`${key}  (${file.split('/js/')[1]})`);
            }
        }
        expect([...missing]).toEqual([]);
    });
});
