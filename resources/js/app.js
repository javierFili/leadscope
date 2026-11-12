import 'bootstrap/js/dist/dropdown';
import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { i18nPlugin, setLocale } from '@/i18n';
import { setupHttp } from '@/utils/http';
import AppLayout from '@/Layouts/AppLayout.vue';

setupHttp();

createInertiaApp({
    title: (title) => (title ? `${title} · Business Leads Intelligence` : 'Business Leads Intelligence'),
    resolve: async (name) => {
        // Code-split: each page is loaded on demand.
        const pages = import.meta.glob('./Pages/**/*.vue');
        const importer = pages[`./Pages/${name}.vue`];
        if (!importer) throw new Error(`Page not found: ${name}`);
        const page = await importer();
        // Every page uses the application layout unless it declares its own.
        page.default.layout = page.default.layout === undefined ? AppLayout : page.default.layout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        setLocale(props.initialPage.props.locale);
        // Keep the UI language in sync with the server after every visit (e.g. after switching language).
        router.on('navigate', (event) => setLocale(event.detail.page.props.locale));
        createApp({ render: () => h(App, props) }).use(plugin).use(i18nPlugin).mount(el);
    },
    progress: { color: '#2563EB' },
});
