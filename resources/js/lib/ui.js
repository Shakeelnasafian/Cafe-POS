import { reactive, ref } from 'vue';

/** Short messages at the bottom of the screen. */
export const toasts = reactive([]);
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
            if (!(error.message && 'status' in error) && !error.offline) console.error(error);
            toast(error.message, 'bad');
        } finally {
            busy.value = false;
        }
    };
    return { busy, run };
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
            if (mine === latest) state.error = error.message;
        } finally {
            if (mine === latest) state.loading = false;
        }
    };
    state.reload();
    return state;
}
