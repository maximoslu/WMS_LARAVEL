// Feedback reports a label reading. Only the server can confirm warehouse work.
export function createScanFeedback(platform = globalThis) {
    const AudioContext = platform.AudioContext ?? platform.webkitAudioContext;
    let audio;

    async function prepare() {
        if (!AudioContext) return;
        try {
            audio ??= new AudioContext();
            if (audio.state === 'suspended') await audio.resume();
        } catch {
            // Sound can be blocked by browser permissions or device policy.
        }
    }

    async function signal(state) {
        const valid = state === 'accepted';
        try {
            platform.navigator?.vibrate?.(valid ? 35 : [40, 35, 40]);
        } catch {
            // Some terminals restrict vibration.
        }

        await prepare();
        if (audio?.state !== 'running') return;
        try {
            const start = audio.currentTime;
            const end = start + (valid ? 0.075 : 0.14);
            const tone = audio.createOscillator();
            const volume = audio.createGain();
            tone.frequency.value = valid ? 880 : 315;
            volume.gain.setValueAtTime(0.06, start);
            volume.gain.exponentialRampToValueAtTime(0.001, end);
            tone.connect(volume);
            volume.connect(audio.destination);
            tone.start(start);
            tone.stop(end);
        } catch {
            // Sound can be blocked by browser permissions or device policy.
        }
    }

    return { prepare, signal };
}
