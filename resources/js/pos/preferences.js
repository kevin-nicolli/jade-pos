export const POS_PREFERENCES_KEY = 'jade_pos_preferences';

export const DEFAULT_PREFERENCES = Object.freeze({
    soundEnabled: true,
    hapticsEnabled: true,
    volume: 'medium',
    theme: 'daylight',
    density: 'comfy',
    submitSafety: 'standard',
});

const ALLOWED = {
    volume: ['low', 'medium', 'high'],
    theme: ['daylight', 'midnight', 'contrast', 'dark', 'high-contrast'],
    density: ['compact', 'comfy', 'big', 'bigger'],
    submitSafety: ['standard', 'review', 'slide'],
};

function getStorage() {
    try {
        return typeof window !== 'undefined' ? window.localStorage : null;
    } catch {
        return null;
    }
}

export function normalizePreferences(raw = {}) {
    const input = raw && typeof raw === 'object' ? raw : {};
    const theme = input.theme === 'dark' ? 'midnight'
        : input.theme === 'high-contrast' ? 'contrast'
            : (ALLOWED.theme.includes(input.theme) ? input.theme : DEFAULT_PREFERENCES.theme);
    const density = input.density === 'bigger' ? 'big'
        : (ALLOWED.density.includes(input.density) ? input.density : DEFAULT_PREFERENCES.density);

    return {
        soundEnabled: typeof input.soundEnabled === 'boolean' ? input.soundEnabled : DEFAULT_PREFERENCES.soundEnabled,
        hapticsEnabled: typeof input.hapticsEnabled === 'boolean' ? input.hapticsEnabled : DEFAULT_PREFERENCES.hapticsEnabled,
        volume: ALLOWED.volume.includes(input.volume) ? input.volume : DEFAULT_PREFERENCES.volume,
        theme,
        density,
        submitSafety: ALLOWED.submitSafety.includes(input.submitSafety) ? input.submitSafety : DEFAULT_PREFERENCES.submitSafety,
    };
}

export function loadPreferences() {
    const storage = getStorage();
    if (!storage) return { ...DEFAULT_PREFERENCES };
    try {
        const raw = storage.getItem(POS_PREFERENCES_KEY);
        if (!raw) return { ...DEFAULT_PREFERENCES };
        return normalizePreferences(JSON.parse(raw));
    } catch {
        return { ...DEFAULT_PREFERENCES };
    }
}

export function savePreferences(preferences) {
    const storage = getStorage();
    if (!storage) return false;
    try {
        storage.setItem(POS_PREFERENCES_KEY, JSON.stringify(normalizePreferences(preferences)));
        return true;
    } catch {
        return false;
    }
}

const VOLUME_GAIN = {
    low: 0.06,
    medium: 0.15,
    high: 0.3,
};

/**
 * Local Web Audio chimes. No network or audio files are used, so this works offline.
 */
export function createAudioFeedback({ getPreferences }) {
    let context = null;

    function ensureContext() {
        if (context) return context;
        const AudioCtx = typeof window !== 'undefined' ? (window.AudioContext || window.webkitAudioContext) : null;
        if (!AudioCtx) return null;
        try {
            context = new AudioCtx();
            return context;
        } catch {
            context = null;
            return null;
        }
    }

    function tone(ctx, { frequency, start, duration, type = 'sine', gain }) {
        const oscillator = ctx.createOscillator();
        const amplifier = ctx.createGain();
        oscillator.type = type;
        oscillator.frequency.setValueAtTime(frequency, start);
        amplifier.gain.setValueAtTime(0.0001, start);
        amplifier.gain.exponentialRampToValueAtTime(Math.max(0.0002, gain), start + 0.012);
        amplifier.gain.exponentialRampToValueAtTime(0.0001, start + duration);
        oscillator.connect(amplifier);
        amplifier.connect(ctx.destination);
        oscillator.start(start);
        oscillator.stop(start + duration + 0.02);
    }

    function play(kind = 'item_added', { force = false } = {}) {
        const prefs = getPreferences();
        if (!force && !prefs.soundEnabled) return false;
        const ctx = ensureContext();
        if (!ctx) return false;
        try {
            if (ctx.state === 'suspended') ctx.resume().catch(() => {});
            const now = ctx.currentTime + 0.01;
            const volume = VOLUME_GAIN[prefs.volume] || VOLUME_GAIN.medium;

            if (kind === 'qty_incremented') {
                // Short, bright two-step pop: distinct from a newly added item.
                tone(ctx, { frequency: 1040, start: now, duration: 0.055, type: 'triangle', gain: volume * 0.9 });
                tone(ctx, { frequency: 1320, start: now + 0.05, duration: 0.055, type: 'triangle', gain: volume * 0.65 });
            } else if (kind === 'error' || kind === 'blocked') {
                // Low double buzz for unknown or blocked barcodes.
                tone(ctx, { frequency: 240, start: now, duration: 0.11, type: 'sawtooth', gain: volume * 0.7 });
                tone(ctx, { frequency: 170, start: now + 0.12, duration: 0.16, type: 'sawtooth', gain: volume * 0.7 });
            } else {
                // Friendly rising chime for an added item.
                tone(ctx, { frequency: 660, start: now, duration: 0.085, type: 'sine', gain: volume });
                tone(ctx, { frequency: 880, start: now + 0.08, duration: 0.13, type: 'sine', gain: volume * 0.85 });
            }
            return true;
        } catch {
            return false;
        }
    }

    function test() {
        return play('item_added', { force: true });
    }

    return { play, test };
}
