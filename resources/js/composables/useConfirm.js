import { reactive } from 'vue';
import { t } from '@/i18n';

export const confirmState = reactive({ open: false, options: {}, resolve: null });

/**
 * Promise based confirmation dialog.
 * confirm({ title, text, confirmLabel, tone: 'danger'|'primary' }) → Promise<boolean>
 */
export function confirm(options) {
    return new Promise((resolve) => {
        if (confirmState.resolve) confirmState.resolve(false);
        Object.assign(confirmState, { open: true, options: { confirmLabel: t('Confirm'), tone: 'primary', ...options }, resolve });
    });
}

export function settleConfirm(value) {
    confirmState.resolve?.(value);
    Object.assign(confirmState, { open: false, resolve: null });
}

export function useConfirm() {
    return confirm;
}
