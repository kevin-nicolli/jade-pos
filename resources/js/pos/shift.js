export const SHIFT_DENOMINATIONS = [1000, 500, 200, 100, 50, 20, 10, 5, 1, 0.25];

export function parseCount(value) {
    const raw = String(value ?? '').trim();
    if (!/^\d+$/.test(raw)) return 0;
    const count = Number.parseInt(raw, 10);
    return Number.isFinite(count) && count > 0 ? count : 0;
}

export function cashCountCents(counts = {}) {
    return SHIFT_DENOMINATIONS.reduce((sum, denom) => {
        const cents = Math.round(denom * 100);
        const count = parseCount(counts[String(denom)] ?? counts[denom]);
        return sum + cents * count;
    }, 0);
}

export function parseAmountToCents(value) {
    const raw = String(value ?? '').replace(/,/g, '').trim();
    if (raw === '') return 0;
    const amount = Number(raw);
    if (!Number.isFinite(amount) || amount < 0) return Number.NaN;
    return Math.round(amount * 100);
}

export function varianceCents(actualCents, expectedAmount) {
    return Math.round(Number(actualCents) || 0) - Math.round((Number(expectedAmount) || 0) * 100);
}
