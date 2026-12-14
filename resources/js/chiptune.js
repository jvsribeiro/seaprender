// 8-bit sound effects for the whole platform. They are synthesized, so the app ships no audio files.
// A sound only answers something the person just did (a click, an answer, a spin), never a page load or a
// background check, and the switch in the top bar mutes all of them. The choice is kept in this browser.
const SOUND_KEY = 'senago:som';

// Each note: [frequency in Hz, start in seconds, duration in seconds, wave, volume].
const EFFECTS = {
    tick: [[880, 0, 0.03, 'square', 0.03]],
    blip: [[587, 0, 0.05, 'square', 0.04]],
    pop: [
        [523, 0, 0.04, 'square', 0.05],
        [784, 0.04, 0.07, 'square', 0.05],
    ],
    coin: [
        [988, 0, 0.08, 'square', 0.06],
        [1319, 0.08, 0.26, 'square', 0.06],
    ],
    ding: [
        [659, 0, 0.12, 'square', 0.06],
        [988, 0.12, 0.3, 'square', 0.06],
    ],
    success: [
        [523, 0, 0.08, 'square', 0.05],
        [659, 0.08, 0.08, 'square', 0.05],
        [784, 0.16, 0.08, 'square', 0.05],
        [1047, 0.24, 0.24, 'square', 0.05],
    ],
    win: [
        [523, 0, 0.1, 'square', 0.05],
        [659, 0.1, 0.1, 'square', 0.05],
        [784, 0.2, 0.1, 'square', 0.05],
        [1047, 0.3, 0.14, 'square', 0.05],
        [784, 0.44, 0.08, 'square', 0.05],
        [1047, 0.52, 0.36, 'square', 0.06],
    ],
    alarm: [
        [1047, 0, 0.25, 'square', 0.08],
        [1047, 0.35, 0.25, 'square', 0.08],
        [1047, 0.7, 0.25, 'square', 0.08],
    ],
    roll: [[196, 0, 0.04, 'triangle', 0.08]],
};

function storedChoice() {
    try {
        return window.localStorage.getItem(SOUND_KEY);
    } catch {
        return null;
    }
}

export const chiptune = {
    context: null,
    on: storedChoice() !== '0',

    /** Creates or wakes the synthesizer. Browsers only allow it once the person has interacted with the page. */
    unlock() {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) {
            return null;
        }

        try {
            this.context ??= new AudioContext();
            if (this.context.state === 'suspended') {
                this.context.resume().catch(() => {});
            }
        } catch {
            this.context = null;
        }

        return this.context;
    },

    play(name) {
        const notes = EFFECTS[name];
        if (!this.on || !notes || navigator.userActivation?.hasBeenActive === false) {
            return;
        }

        const context = this.unlock();
        if (!context) {
            return;
        }

        try {
            const begin = context.currentTime + 0.01;
            for (const [frequency, offset, duration, wave, volume] of notes) {
                const oscillator = context.createOscillator();
                const gain = context.createGain();
                const start = begin + offset;

                oscillator.type = wave;
                oscillator.frequency.setValueAtTime(frequency, start);
                gain.gain.setValueAtTime(volume, start);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
                oscillator.connect(gain).connect(context.destination);
                oscillator.start(start);
                oscillator.stop(start + duration + 0.02);
            }
        } catch {
            // Everything works the same without sound.
        }
    },

    setOn(on) {
        this.on = on;
        try {
            window.localStorage.setItem(SOUND_KEY, on ? '1' : '0');
        } catch {
            // Private browsing may refuse to keep the choice.
        }
    },
};

document.addEventListener('alpine:init', () => {
    window.Alpine.store('sfx', {
        on: chiptune.on,

        toggle() {
            this.on = !this.on;
            chiptune.setOn(this.on);
            chiptune.play('ding');
        },
    });
});

// Livewire answers to the person's own actions ask for a sound with $this->dispatch('sfx', sound: 'coin').
window.addEventListener('sfx', (event) => chiptune.play(event.detail?.sound));

// A button asks for a sound on click with data-sfx="pop".
document.addEventListener('click', (event) => {
    const trigger = event.target.closest?.('[data-sfx]');
    if (trigger && !trigger.disabled && trigger.getAttribute('aria-disabled') !== 'true') {
        chiptune.play(trigger.dataset.sfx);
    }
});

// Wakes the synthesizer on the first interaction, so the sounds that follow are not blocked by the browser.
['pointerdown', 'keydown'].forEach((type) => {
    document.addEventListener(type, () => chiptune.on && chiptune.unlock(), { once: true, capture: true });
});
