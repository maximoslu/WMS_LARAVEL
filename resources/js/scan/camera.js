const requestedFormats = ['code_39', 'code_128', 'data_matrix', 'qr_code', 'ean_8', 'ean_13', 'itf', 'upc_a', 'upc_e'];

export async function inspectCamera(platform = globalThis) {
    if (!platform.isSecureContext) {
        return { available: false, reason: 'insecure-context' };
    }
    const detector = platform.BarcodeDetector;
    if (!platform.navigator?.mediaDevices?.getUserMedia || typeof detector?.getSupportedFormats !== 'function') {
        return { available: false, reason: 'unsupported' };
    }

    try {
        const supported = await detector.getSupportedFormats();
        const formats = requestedFormats.filter(format => supported.includes(format));
        return formats.length ? { available: true, formats } : { available: false, reason: 'unsupported-format' };
    } catch {
        return { available: false, reason: 'unsupported' };
    }
}

function cameraError(error) {
    switch (error?.name) {
    case 'NotAllowedError':
    case 'SecurityError':
        return 'permission-denied';
    case 'NotFoundError':
    case 'OverconstrainedError':
        return 'no-camera';
    case 'NotReadableError':
    case 'AbortError':
        return 'camera-busy';
    default:
        return 'camera-error';
    }
}

function stopTracks(stream) {
    stream?.getTracks().forEach(track => track.stop());
}

export function createCameraScanner({
    video,
    onRead,
    onState = () => {},
    platform = globalThis,
    intervalMs = 125,
}) {
    let activeRun = null;

    function announce(run, state, details) {
        if (run.state !== state) {
            run.state = state;
            onState({ state, ...details });
        }
    }

    function close(run, state, details) {
        if (activeRun !== run) {
            return;
        }

        activeRun = null;
        platform.clearTimeout(run.timer);
        stopTracks(run.stream);
        if (run.stream && video.srcObject === run.stream) {
            video.pause();
            video.srcObject = null;
        }
        announce(run, state, details);
    }

    function processFrame(run, detected) {
        const byValue = new Map(
            detected.filter(code => code.rawValue).map(code => [code.rawValue, code]),
        );
        if (byValue.size > 1) {
            announce(run, 'multiple-codes');
            return;
        }

        announce(run, 'scanning', { formats: run.formats });
        if (byValue.size === 0) {
            run.emptyFrames++;
            if (run.emptyFrames >= 2) {
                run.lastValue = null;
            }
            return;
        }

        run.emptyFrames = 0;
        const { rawValue, format } = byValue.values().next().value;
        if (rawValue !== run.lastValue) {
            run.lastValue = rawValue;
            onRead(rawValue, { source: 'camera', format });
        }
    }

    async function scanFrame(run) {
        if (activeRun !== run) {
            return;
        }
        if (video.readyState >= 2) {
            let detected;
            try {
                detected = await run.detector.detect(video);
            } catch {
                close(run, 'error', { reason: 'detection-failed' });
                return;
            }
            if (activeRun !== run) {
                return;
            }
            processFrame(run, detected);
        }
        if (activeRun === run) {
            run.timer = platform.setTimeout(() => scanFrame(run), intervalMs);
        }
    }

    return {
        async start() {
            if (activeRun) {
                return;
            }
            const run = { stream: null, timer: null, lastValue: null, emptyFrames: 0 };
            activeRun = run;
            announce(run, 'checking');
            const capability = await inspectCamera(platform);
            if (activeRun !== run) {
                return;
            }
            if (!capability.available) {
                close(run, 'unavailable', { reason: capability.reason });
                return;
            }

            try {
                run.formats = capability.formats;
                run.detector = new platform.BarcodeDetector({ formats: run.formats });
                announce(run, 'requesting-permission');
                if (activeRun !== run) {
                    return;
                }
                const stream = await platform.navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false,
                });
                if (activeRun !== run) {
                    stopTracks(stream);
                    return;
                }

                run.stream = stream;
                for (const track of stream.getVideoTracks()) {
                    track.addEventListener('ended', () => close(run, 'error', { reason: 'camera-ended' }), { once: true });
                }

                video.srcObject = stream;
                await video.play();
            } catch (error) {
                close(run, 'error', { reason: cameraError(error) });
                return;
            }
            if (activeRun === run) {
                announce(run, 'scanning', { formats: run.formats });
                if (activeRun === run) {
                    run.timer = platform.setTimeout(() => scanFrame(run), 0);
                }
            }
        },
        stop() {
            if (activeRun) {
                close(activeRun, 'stopped');
            }
        },
    };
}
