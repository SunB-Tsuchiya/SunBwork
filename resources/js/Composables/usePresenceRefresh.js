import { onMounted, onUnmounted } from 'vue';

/** Keep the header badge current without requiring a page reload. */
export function usePresenceRefresh(refresh) {
    let timer;
    let pending = false;
    let disposed = false;
    const update = async () => {
        if (disposed || pending || document.visibilityState === 'hidden') return;
        pending = true;
        try { await refresh(); } finally { pending = false; }
    };
    const visible = () => { if (document.visibilityState !== 'hidden') update(); };
    onMounted(() => {
        timer = window.setInterval(update, 30000);
        window.addEventListener('focus', update);
        document.addEventListener('visibilitychange', visible);
    });
    onUnmounted(() => {
        disposed = true;
        window.clearInterval(timer);
        window.removeEventListener('focus', update);
        document.removeEventListener('visibilitychange', visible);
    });
}
