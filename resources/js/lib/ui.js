import { reactive, ref } from 'vue';
import { Notice } from './api';

/** What to tell the person about an error. The browser's own wording goes to the console, never on the screen. */
export function explain(error) {
    if (error instanceof Notice) return error.message;
    console.error(error);
    return 'Something went wrong on this device. Refresh the page and check if your last change was saved before you try again.';
}

/** Short messages at the bottom of the screen. */
export const toasts = reactive([]);
/** How many windows are open. Toasts.vue watches it to stay on top of them. */
export const openDialogs = ref(0);
let nextId = 0;
export function toast(message, kind = 'good') {
    const item = { id: ++nextId, message, kind };
    toasts.push(item);
    setTimeout(() => toasts.splice(toasts.indexOf(item), 1), kind === 'bad' ? 7000 : 3500);
}

/** Wrap an async action: blocks double taps and shows any error. Returns undefined when it fails. */
export function useAction() {
    const busy = ref(false);
    const run = async (work, done) => {
        if (busy.value) return;
        busy.value = true;
        try {
            const result = await work();
            if (done) toast(done);
            return result ?? true;
        } catch (error) {
            toast(explain(error), 'bad');
        } finally {
            busy.value = false;
        }
    };
    return { busy, run };
}

/** Where this device is now. Works only on https (or localhost) and only if the person allows it. */
export async function whereAmI() {
    if (!navigator.geolocation) throw new Notice('This device cannot share its location.');
    const { coords } = await new Promise((done, fail) => navigator.geolocation.getCurrentPosition(done, (e) => fail(new Notice(
        e.code === 1 ? 'Location is not allowed. Turn it on for this site in the browser settings, or continue without it.' : 'Your location could not be found. Turn on GPS and try again.',
    )), { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 }));
    // A computer guessing from its internet line can be kilometres out, which would charge the wrong amount.
    if (coords.accuracy > 300) throw new Notice('The location is not exact enough. Turn on GPS and try again outside or near a window.');
    return { lat: Number(coords.latitude.toFixed(6)), lng: Number(coords.longitude.toFixed(6)) };
}

/** Load data when the page opens, with loading and error states. */
export function useLoad(load) {
    const state = reactive({ data: null, loading: true, error: null });
    let latest = 0;
    state.reload = async () => {
        const mine = ++latest;
        state.loading = true;
        state.error = null;
        try {
            const data = await load();
            if (mine === latest) state.data = data;
        } catch (error) {
            if (mine === latest) state.error = explain(error);
        } finally {
            if (mine === latest) state.loading = false;
        }
    };
    state.reload();
    return state;
}
