import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

/**
 * Pages visited in this tab, one entry per page (path): changing filters or pagination on
 * the same page only updates its entry, so «Regresar» goes to the previous page, not to the
 * previous filter. Kept in sessionStorage so it survives full reloads (e.g. the editors).
 */
type Entry = { path: string; url: string };

const KEY = 'campanas.back-stack';
const MAX = 50;
const stack = ref<Entry[]>(read());

function read(): Entry[] {
    try {
        const parsed = JSON.parse(sessionStorage.getItem(KEY) ?? '[]');

        return Array.isArray(parsed) ? parsed.slice(-MAX) : [];
    } catch {
        return [];
    }
}

function record(url: string): void {
    const path = new URL(url, window.location.origin).pathname;
    const entries = [...stack.value];
    const top = entries.at(-1);

    if (top?.path === path) {
        top.url = url;
    } else if (entries.at(-2)?.path === path) {
        // Went back (our button or the browser's).
        entries.pop();
        entries[entries.length - 1] = { path, url };
    } else {
        entries.push({ path, url });
    }

    stack.value = entries.slice(-MAX);

    try {
        sessionStorage.setItem(KEY, JSON.stringify(stack.value));
    } catch {
        // Private mode or full storage: the button falls back to the breadcrumbs.
    }
}

/** Used by the app header (always mounted): records every page shown. */
export function useBackNavigation() {
    const page = usePage();

    watch(
        () => page.url,
        (url) => record(url),
        { immediate: true },
    );

    /** URL of the previous page in this tab, if any. */
    const previousUrl = computed(() => stack.value.at(-2)?.url ?? null);

    return { previousUrl };
}
