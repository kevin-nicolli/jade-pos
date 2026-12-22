export function roundHalfUp(value, decimals = 0) {
    const factor = 10 ** decimals;
    const n = Number(value) || 0;
    const sign = n < 0 ? -1 : 1;
    return (sign * Math.round(Math.abs(n) * factor + 1e-9)) / factor;
}

export const round2 = (value) => roundHalfUp(value, 2);
export const round3 = (value) => roundHalfUp(value, 3);

export function formatMoney(value, currency = {}) {
    const symbol = currency.symbol ?? '₱';
    const thousand = currency.thousand_separator ?? ',';
    const decimal = currency.decimal_separator ?? '.';
    const n = Number(value) || 0;
    const fixed = Math.abs(n).toFixed(2);
    const [intPart, decPart] = fixed.split('.');
    const grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, thousand);
    return `${n < 0 ? '-' : ''}${symbol}${grouped}${decimal}${decPart}`;
}

export function formatQty(value) {
    const n = Number(value) || 0;
    const fixed = round3(n).toFixed(3).replace(/\.?0+$/, '');
    return fixed === '' || fixed === '-0' ? '0' : fixed;
}

export function uuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const bytes = new Uint8Array(16);
    if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
        crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function pad2(n) {
    return String(n).padStart(2, '0');
}

export function todayLocal(date = new Date()) {
    return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

export function offlineReceiptNumber(date = new Date()) {
    const ymd = `${date.getFullYear()}${pad2(date.getMonth() + 1)}${pad2(date.getDate())}`;
    const suffix = Math.floor(1000 + Math.random() * 9000);
    return `OFFLINE-${ymd}-${suffix}`;
}

export function formatDateTime(value) {
    if (!value) return '';
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return String(value);
    return `${todayLocal(d)} ${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
}

export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

export function downloadBlob(filename, content, type = 'application/json') {
    const blob = content instanceof Blob ? content : new Blob([content], { type });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.rel = 'noopener';
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 4000);
}
