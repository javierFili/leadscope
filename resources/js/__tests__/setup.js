import { vi } from 'vitest';
import { config } from '@vue/test-utils';
import { t } from '@/i18n';

// Global $t as installed by i18nPlugin (locale defaults to English in tests).
config.global.mocks = { $t: t };

// jsdom lacks execCommand/queryCommandState: provide minimal stand-ins for the editor tests.
document.execCommand = vi.fn((cmd, ui, value) => {
    const sel = window.getSelection();
    if (cmd === 'insertHTML' && sel?.rangeCount) {
        const range = sel.getRangeAt(0);
        const tpl = document.createElement('template');
        tpl.innerHTML = value;
        range.insertNode(tpl.content);
    }
    return true;
});
document.queryCommandState = vi.fn(() => false);

vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    Head: { name: 'Head', template: '<span />' },
    usePage: () => ({ props: { auth: { user: { permissions: ['leads.view', 'discovery.run'] } } }, url: '/leads' }),
    router: { visit: vi.fn(), on: vi.fn(() => () => {}), post: vi.fn(), reload: vi.fn() },
    useForm: (d) => ({ ...d, errors: {}, processing: false }),
}));
