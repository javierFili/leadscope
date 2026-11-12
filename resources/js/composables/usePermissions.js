import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** UI-only permission checks; the backend always re-validates. */
export function usePermissions() {
    const page = usePage();
    const permissions = computed(() => page.props.auth?.user?.permissions ?? []);
    const can = (permission) => permissions.value.includes(permission);
    return { can, permissions, user: computed(() => page.props.auth?.user) };
}
