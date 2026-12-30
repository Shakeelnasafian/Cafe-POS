import { defineStore } from 'pinia';
import { api } from '../lib/api';
import { useAuth } from './auth';

let sound;
/** Two short notes. Browsers stay silent until the page has been tapped once. */
function ring() {
    sound ??= new AudioContext();
    sound.resume();
    [880, 1175, 880, 1175].forEach((pitch, i) => {
        const start = sound.currentTime + i * 0.22;
        const note = sound.createOscillator();
        const volume = sound.createGain();
        note.frequency.value = pitch;
        volume.gain.setValueAtTime(0.3, start);
        volume.gain.exponentialRampToValueAtTime(0.001, start + 0.2);
        note.connect(volume).connect(sound.destination);
        note.start(start);
        note.stop(start + 0.2);
    });
}

/** Online orders nobody has answered yet. Rings on every check until someone does. */
export const useOrders = defineStore('orders', {
    state: () => ({ waiting: 0, enabled: null }),
    actions: {
        async check() {
            const auth = useAuth();
            if (!auth.can('orders.view')) return (this.waiting = 0);
            try {
                Object.assign(this, await api.get('/orders/waiting'));
                if (this.waiting && auth.can('orders.manage')) ring();
            } catch {
                // The next check tries again.
            }
        },
    },
});
