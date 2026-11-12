import { reactive, watchEffect } from 'vue';

export const breadcrumbState = reactive({ items: [] });

/** Pages declare their breadcrumb trail: useBreadcrumbs([{ label, href? }, ...]) or a getter. */
export function useBreadcrumbs(items) {
    watchEffect(() => {
        breadcrumbState.items = typeof items === 'function' ? items() : items;
    });
}
