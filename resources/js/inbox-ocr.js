/*
 * On-demand OCR helper for the Shared Inbox.
 * tesseract.js is imported lazily ONLY when recognizeReceipt() is called from
 * the "Read Text" button. Never import tesseract.js statically in this file.
 */

export const OCR_OFFLINE_MESSAGE = 'Connect once to download the offline text reader, then it works offline.';
export const OCR_MAX_WIDTH = 1400;
const OCR_IDLE_TERMINATE_MS = 60000;
const OCR_LANG = 'eng';

let workerPromise = null;
let idleTimer = null;
let jobQueue = Promise.resolve();
let progressHandler = null;

function assetUrl(path) {
    return new URL(path, window.location.origin).href;
}

function isAssetLoadFailure(error) {
    const message = String(error?.message || error || '').toLowerCase();
    if (/failed to fetch|networkerror|network error|importscripts|load failed|fetch|traineddata|loading tesseract core|failed to load tesseractcore|error loading|worker/.test(message)) {
        return true;
    }
    return typeof navigator !== 'undefined' && navigator.onLine === false;
}

function mapOcrError(error) {
    if (error && error.code === 'OCR_OFFLINE_ASSET') return error;
    if (isAssetLoadFailure(error)) {
        const friendly = new Error(OCR_OFFLINE_MESSAGE);
        friendly.code = 'OCR_OFFLINE_ASSET';
        return friendly;
    }
    return error;
}

function mapProgress(message) {
    const status = String(message?.status || '');
    const progress = Number(message?.progress);
    const percent = Number.isFinite(progress) ? Math.round(Math.max(0, Math.min(1, progress)) * 100) : 0;

    if (status === 'recognizing text') return `Reading image ${percent}%…`;
    if (status === 'loading tesseract core' || status === 'initializing tesseract' || status === 'loading language traineddata' || status === 'initializing api') {
        return 'Loading OCR engine…';
    }
    return '';
}

function reportProgress(text) {
    if (text && typeof progressHandler === 'function') progressHandler(text);
}

function clearIdleTimer() {
    if (idleTimer !== null) {
        clearTimeout(idleTimer);
        idleTimer = null;
    }
}

function scheduleIdleTerminate() {
    clearIdleTimer();
    idleTimer = setTimeout(() => {
        terminateOcrWorker();
    }, OCR_IDLE_TERMINATE_MS);
}

export async function terminateOcrWorker() {
    clearIdleTimer();
    const pending = workerPromise;
    workerPromise = null;
    if (!pending) return;
    try {
        const worker = await pending;
        if (worker && typeof worker.terminate === 'function') await worker.terminate();
    } catch {
        // Worker may already be gone.
    }
}

async function getWorker() {
    if (!workerPromise) {
        workerPromise = (async () => {
            let Tesseract;
            try {
                Tesseract = await import('tesseract.js');
            } catch (error) {
                throw mapOcrError(error);
            }

            try {
                return await Tesseract.createWorker(OCR_LANG, 1, {
                    workerPath: assetUrl('/ocr/worker.min.js'),
                    corePath: assetUrl('/ocr/'),
                    langPath: assetUrl('/ocr'),
                    cacheMethod: 'write',
                    logger: (message) => reportProgress(mapProgress(message)),
                });
            } catch (error) {
                throw mapOcrError(error);
            }
        })().catch((error) => {
            workerPromise = null;
            throw error;
        });
    }

    try {
        const worker = await workerPromise;
        scheduleIdleTerminate();
        return worker;
    } catch (error) {
        workerPromise = null;
        throw mapOcrError(error);
    }
}

function enqueueJob(task) {
    const run = jobQueue.then(task, task);
    jobQueue = run.catch(() => {});
    return run;
}

async function loadImageElement(url) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error('Could not open this image.'));
        img.src = url;
    });
}

/**
 * Scale down huge screenshots, convert to grayscale and gently boost contrast.
 * Returns a PNG Blob ready for Tesseract. Temporary object URLs are revoked.
 */
export async function preprocessImageForOcr(blob, maxWidth = OCR_MAX_WIDTH) {
    if (!(blob instanceof Blob)) {
        throw new Error('No image to read.');
    }

    let source = null;
    let bitmap = null;
    let objectUrl = null;

    try {
        if (typeof createImageBitmap === 'function') {
            try {
                bitmap = await createImageBitmap(blob);
                source = bitmap;
            } catch {
                bitmap = null;
            }
        }

        if (!source) {
            if (typeof Image === 'undefined') {
                throw new Error('This device cannot prepare the image.');
            }
            objectUrl = URL.createObjectURL(blob);
            try {
                source = await loadImageElement(objectUrl);
            } finally {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }
        }

        const sourceWidth = source.width || source.naturalWidth || 0;
        const sourceHeight = source.height || source.naturalHeight || 0;
        if (!sourceWidth || !sourceHeight) {
            throw new Error('Could not read the image size.');
        }

        const scale = Math.min(1, maxWidth / sourceWidth);
        const width = Math.max(1, Math.round(sourceWidth * scale));
        const height = Math.max(1, Math.round(sourceHeight * scale));

        let canvas;
        let ctx;
        if (typeof OffscreenCanvas !== 'undefined') {
            canvas = new OffscreenCanvas(width, height);
            ctx = canvas.getContext('2d', { willReadFrequently: true });
        } else {
            canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            ctx = canvas.getContext('2d', { willReadFrequently: true });
        }
        if (!ctx) {
            throw new Error('Could not prepare the image.');
        }

        ctx.drawImage(source, 0, 0, width, height);
        const imageData = ctx.getImageData(0, 0, width, height);
        const pixels = imageData.data;
        const blackPoint = 12;
        const whitePoint = 244;
        const range = whitePoint - blackPoint;
        const gamma = 1.18;

        for (let i = 0; i < pixels.length; i += 4) {
            const gray = pixels[i] * 0.299 + pixels[i + 1] * 0.587 + pixels[i + 2] * 0.114;
            let level = ((gray - blackPoint) / range) * 255;
            if (level < 0) level = 0;
            else if (level > 255) level = 255;
            const boosted = Math.pow(level / 255, gamma) * 255;
            const value = Math.max(0, Math.min(255, Math.round(boosted)));
            pixels[i] = value;
            pixels[i + 1] = value;
            pixels[i + 2] = value;
            pixels[i + 3] = 255;
        }
        ctx.putImageData(imageData, 0, 0);

        let output = null;
        if (typeof canvas.convertToBlob === 'function') {
            output = await canvas.convertToBlob({ type: 'image/png' });
        } else if (typeof canvas.toBlob === 'function') {
            output = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
        }
        if (!output) {
            throw new Error('Could not prepare the image.');
        }
        return output;
    } finally {
        if (objectUrl) {
            try {
                URL.revokeObjectURL(objectUrl);
            } catch {
                // Ignore already-revoked URLs.
            }
        }
        if (bitmap && typeof bitmap.close === 'function') bitmap.close();
    }
}

/**
 * Read text from an image Blob. Returns raw OCR text.
 * onProgress receives short UI strings such as "Loading OCR engine…" and
 * "Reading image 45%…".
 */
export async function recognizeReceipt(blob, { onProgress = null } = {}) {
    const previousHandler = progressHandler;
    progressHandler = (text) => {
        if (typeof onProgress === 'function') onProgress(text);
    };

    try {
        reportProgress('Preparing image…');
        const prepared = await preprocessImageForOcr(blob);

        return await enqueueJob(async () => {
            try {
                reportProgress('Loading OCR engine…');
                const worker = await getWorker();
                reportProgress('Reading image 0%…');
                const result = await worker.recognize(prepared, {}, { text: true });
                scheduleIdleTerminate();
                return String(result?.data?.text || '');
            } catch (error) {
                throw mapOcrError(error);
            }
        });
    } finally {
        progressHandler = previousHandler;
    }
}

function normalizeAmount(raw) {
    if (!raw) return null;
    const cleaned = String(raw).replace(/,/g, '').trim();
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(cleaned);
    if (!match) return null;
    const whole = match[1].replace(/^0+(?=\d)/, '');
    const decimals = (match[2] || '').padEnd(2, '0');
    const value = Number(`${whole}.${decimals}`);
    if (!Number.isFinite(value) || value <= 0) return null;
    return `${whole}.${decimals}`;
}

function findAmount(text) {
    const labelPattern = /(?:amount(?:\s+(?:sent|received|paid|due|total))?|total(?:\s+amount)?|sent|received|paid)\s*[:\-]?\s*(?:₱|PHP|P)?\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/i;
    const currencyPatterns = [
        /₱\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/i,
        /\bPHP\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/i,
        /(?:^|[^A-Za-z])P\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/i,
    ];

    const labeled = labelPattern.exec(text);
    if (labeled) {
        const value = normalizeAmount(labeled[1]);
        if (value) return value;
    }

    for (const pattern of currencyPatterns) {
        const match = pattern.exec(text);
        if (match) {
            const value = normalizeAmount(match[1]);
            if (value) return value;
        }
    }

    const bare = /\b([0-9]{1,3}(?:,[0-9]{3})*\.[0-9]{2})\b/.exec(text);
    if (bare) {
        const value = normalizeAmount(bare[1]);
        if (value) return value;
    }

    return null;
}

function normalizeReference(raw) {
    if (!raw) return null;
    const firstLine = String(raw).trim().split(/\r?\n/)[0].trim();
    if (!firstLine) return null;
    const tokens = firstLine.split(/\s+/);
    let cleaned = '';
    for (const token of tokens) {
        if (!/^[A-Za-z0-9][A-Za-z0-9.-]*$/.test(token)) break;
        const piece = token.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        if (!piece) break;
        cleaned += piece;
        if (cleaned.length > 32) return null;
    }
    if (cleaned.length < 6) return null;
    return cleaned;
}

function findReference(text) {
    const lines = String(text || '').split(/\r?\n/);
    for (const line of lines) {
        const match = /(?:reference|ref)\s*(?:no\.?|number|num|#)?\s*[:\-]?\s*(.+)$/i.exec(line);
        if (!match) continue;
        const value = normalizeReference(match[1]);
        if (value) return value;
    }

    const labelled = /(?:reference|ref)\s*(?:no\.?|number|num|#)?\s*[:\-]?\s*([A-Za-z0-9][A-Za-z0-9 -]{4,})/i.exec(text);
    if (labelled) {
        const value = normalizeReference(labelled[1]);
        if (value) return value;
    }

    const standalone = /\b(\d{13})\b/.exec(text);
    if (standalone) return standalone[1];

    return null;
}

const MONTHS = {
    jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6,
    jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12,
};

function monthNumber(name) {
    return MONTHS[String(name || '').slice(0, 3).toLowerCase()] || null;
}

function toIsoDate(year, month, day) {
    const y = Number(year);
    const m = Number(month);
    const d = Number(day);
    if (!Number.isInteger(y) || !Number.isInteger(m) || !Number.isInteger(d)) return null;
    if (y < 1990 || y > 2100 || m < 1 || m > 12 || d < 1 || d > 31) return null;
    const check = new Date(Date.UTC(y, m - 1, d));
    if (check.getUTCFullYear() !== y || check.getUTCMonth() !== m - 1 || check.getUTCDate() !== d) return null;
    return `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

function findDate(text) {
    const monthName = '(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)';
    const monthFirst = new RegExp(`\\b${monthName}\\s+(\\d{1,2})(?:st|nd|rd|th)?,?\\s+(\\d{4})(?:[,\\s]+\\d{1,2}:\\d{2}(?::\\d{2})?\\s*(?:[AP]\\.?M\\.?)?)?`, 'i');
    const dayFirst = new RegExp(`\\b(\\d{1,2})\\s+${monthName},?\\s+(\\d{4})(?:[,\\s]+\\d{1,2}:\\d{2}(?::\\d{2})?\\s*(?:[AP]\\.?M\\.?)?)?`, 'i');

    const monthFirstMatch = monthFirst.exec(text);
    if (monthFirstMatch) {
        const iso = toIsoDate(monthFirstMatch[3], monthNumber(monthFirstMatch[1]), monthFirstMatch[2]);
        return iso || monthFirstMatch[0].trim();
    }

    const dayFirstMatch = dayFirst.exec(text);
    if (dayFirstMatch) {
        const iso = toIsoDate(dayFirstMatch[3], monthNumber(dayFirstMatch[2]), dayFirstMatch[1]);
        return iso || dayFirstMatch[0].trim();
    }

    const isoMatch = /\b(\d{4})-(\d{2})-(\d{2})\b/.exec(text);
    if (isoMatch) {
        const iso = toIsoDate(isoMatch[1], isoMatch[2], isoMatch[3]);
        if (iso) return iso;
    }

    const numeric = /\b(\d{1,2})[\/\-](\d{1,2})[\/\-]((?:19|20)\d{2})\b/.exec(text);
    if (numeric) {
        let month = Number(numeric[1]);
        let day = Number(numeric[2]);
        const year = numeric[3];
        if (month > 12 && day <= 12) {
            const swap = month;
            month = day;
            day = swap;
        }
        const iso = toIsoDate(year, month, day);
        if (iso) return iso;
    }

    return null;
}

function detectProvider(text) {
    const gcashMatches = text.match(/\bGCASH\b|G-XCHANGE|EXPRESS\s+SEND/gi) || [];
    const mayaMatches = text.match(/\bMAYA\b|PAYMAYA|MAYA\s+WALLET/gi) || [];
    if (gcashMatches.length === 0 && mayaMatches.length === 0) return 'Unknown';
    if (gcashMatches.length === 0) return 'Maya';
    if (mayaMatches.length === 0) return 'GCash';
    if (gcashMatches.length > mayaMatches.length) return 'GCash';
    if (mayaMatches.length > gcashMatches.length) return 'Maya';
    const gcashIndex = text.search(/\bGCASH\b|G-XCHANGE|EXPRESS\s+SEND/i);
    const mayaIndex = text.search(/\bMAYA\b|PAYMAYA|MAYA\s+WALLET/i);
    return gcashIndex >= 0 && (mayaIndex < 0 || gcashIndex <= mayaIndex) ? 'GCash' : 'Maya';
}

/**
 * Pure parser for GCash/Maya OCR text.
 * Returns unverified draft suggestions only.
 */
export function parseEwalletText(rawText) {
    const raw = typeof rawText === 'string' ? rawText : String(rawText ?? '');
    const text = raw.normalize ? raw.normalize('NFKC') : raw;

    const provider = detectProvider(text);
    const amount = findAmount(text);
    const reference_no = findReference(text);
    const date = findDate(text);

    const foundCount = [amount, reference_no, date].filter(Boolean).length;
    let confidence = 'low';
    if (provider !== 'Unknown' && amount && reference_no && date) {
        confidence = 'high';
    } else if (amount && (reference_no || date) && provider !== 'Unknown') {
        confidence = 'medium';
    } else if (foundCount >= 2) {
        confidence = 'medium';
    }

    return {
        provider,
        amount,
        reference_no,
        date,
        confidence,
        raw_text: raw,
    };
}

if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
    window.addEventListener('pagehide', () => {
        terminateOcrWorker();
    });
}
