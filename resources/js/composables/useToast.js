import { reactive } from 'vue';

export const toastState = reactive({ items: [] });
let seq = 0;

function push(type, title, message = '', timeout = 4500) {
    const id = ++seq;
    toastState.items.push({ id, type, title, message });
    if (timeout) setTimeout(() => dismiss(id), timeout);
    return id;
}

export function dismiss(id) {
    const i = toastState.items.findIndex((t) => t.id === id);
    if (i !== -1) toastState.items.splice(i, 1);
}

export const toast = {
    success: (title, message) => push('success', title, message),
    error: (title, message) => push('error', title, message, 7000),
    warning: (title, message) => push('warning', title, message, 6000),
    info: (title, message) => push('info', title, message),
};

export function useToast() {
    return toast;
}
