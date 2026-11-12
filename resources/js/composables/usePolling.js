import { onBeforeUnmount } from 'vue';

/** Poll `fn` every `interval` ms while `shouldContinue()` is true. */
export function usePolling(fn, { interval = 3000, shouldContinue = () => true } = {}) {
    let timer = null;
    let stopped = false;
    const tick = async () => {
        if (stopped) return;
        try { await fn(); } catch { /* handled by fn */ }
        if (!stopped && shouldContinue()) timer = setTimeout(tick, interval);
    };
    const start = () => { stopped = false; clearTimeout(timer); timer = setTimeout(tick, interval); };
    const stop = () => { stopped = true; clearTimeout(timer); };
    onBeforeUnmount(stop);
    return { start, stop };
}
