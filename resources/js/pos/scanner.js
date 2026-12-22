const DEFAULT_COOLDOWN_MS = 1500;

export function createScanner({ onDetect, onStatus, cooldownMs = DEFAULT_COOLDOWN_MS }) {
    let stream = null;
    let video = null;
    let detector = null;
    let rafId = null;
    let facing = 'environment';
    let active = false;
    let lastCode = '';
    let lastAt = 0;
    let lastDetected = '';
    let generation = 0;
    const cooldown = Math.max(0, Number(cooldownMs) || 0);

    function status(message) {
        if (typeof onStatus === 'function') onStatus(message);
    }

    function handleCode(code) {
        const value = String(code || '').trim();
        if (!value) return;
        const now = Date.now();
        if (value === lastCode && now - lastAt < cooldown) {
            return;
        }
        lastCode = value;
        lastAt = now;
        onDetect(value);
    }

    function stopTracks(target) {
        if (!target) return;
        target.getTracks().forEach((track) => {
            try {
                track.stop();
            } catch {
                // Track may already be stopped.
            }
        });
    }

    function releaseStream() {
        if (rafId) window.cancelAnimationFrame(rafId);
        rafId = null;
        if (stream) {
            stopTracks(stream);
            stream = null;
        }
        if (video) {
            video.srcObject = null;
        }
        detector = null;
        lastDetected = '';
        active = false;
    }

    async function loop() {
        if (!active) return;
        const loopGeneration = generation;
        if (detector && video && video.readyState >= 2) {
            try {
                const codes = await detector.detect(video);
                if (loopGeneration !== generation || !active) return;
                const current = codes && codes.length > 0 ? String(codes[0].rawValue || '').trim() : '';

                // A slow pass-over keeps the same barcode in frame for many frames.
                // Fire once per continuous presence, then wait for the code to leave frame.
                if (current) {
                    if (current !== lastDetected) {
                        lastDetected = current;
                        handleCode(current);
                    }
                } else {
                    lastDetected = '';
                }
            } catch {
                // Detection errors are non-fatal; keep the preview alive.
            }
        }
        if (active && loopGeneration === generation) {
            rafId = window.requestAnimationFrame(loop);
        }
    }

    async function start(videoEl) {
        const token = ++generation;
        releaseStream();
        video = videoEl || null;

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            status('Camera is not available on this device. Use manual entry.');
            return false;
        }

        try {
            const nextStream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: { facingMode: { ideal: facing } },
            });

            // stop() or a newer start() happened while permission was pending.
            if (token !== generation) {
                stopTracks(nextStream);
                return false;
            }

            stream = nextStream;
            if (video) {
                video.srcObject = stream;
                video.setAttribute('playsinline', 'true');
                await video.play().catch(() => {});
            }

            if (token !== generation) {
                releaseStream();
                return false;
            }

            active = true;
            if ('BarcodeDetector' in window) {
                try {
                    detector = new window.BarcodeDetector({
                        formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'upc_a', 'upc_e', 'qr_code'],
                    });
                } catch {
                    detector = null;
                }
            }

            status(detector ? 'Point the camera at a barcode.' : 'Camera preview on. Use manual entry for barcodes.');
            loop();
            return true;
        } catch {
            if (token !== generation) return false;
            status('Camera permission denied or unavailable. Use manual entry.');
            releaseStream();
            return false;
        }
    }

    function stop() {
        generation += 1;
        releaseStream();
    }

    async function toggleFacing(videoEl) {
        facing = facing === 'environment' ? 'user' : 'environment';
        stop();
        if (videoEl) await start(videoEl);
    }

    return {
        start,
        stop,
        toggleFacing,
        cooldownMs: cooldown,
    };
}
