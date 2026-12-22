import { downloadBlob, todayLocal } from './format.js';

const SCHEMA_VERSION = 1;
const BACKUP_TABLES = ['products', 'units', 'settings', 'sales', 'sync_queue'];

const K = new Uint32Array([
    0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5,
    0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
    0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da,
    0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
    0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85,
    0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
    0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3,
    0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
]);

function rotr(x, n) {
    return (x >>> n) | (x << (32 - n));
}

function sha256Hex(input) {
    const bytes = new TextEncoder().encode(String(input));
    const bitLen = bytes.length * 8;
    const padded = new Uint8Array((((bytes.length + 9) + 63) >> 6) << 6);
    padded.set(bytes);
    padded[bytes.length] = 0x80;
    const view = new DataView(padded.buffer);
    view.setUint32(padded.length - 8, Math.floor(bitLen / 0x100000000));
    view.setUint32(padded.length - 4, bitLen >>> 0);

    const H = new Uint32Array([
        0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a,
        0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19,
    ]);
    const w = new Uint32Array(64);

    for (let offset = 0; offset < padded.length; offset += 64) {
        for (let i = 0; i < 16; i++) {
            w[i] = view.getUint32(offset + i * 4);
        }
        for (let i = 16; i < 64; i++) {
            const s0 = rotr(w[i - 15], 7) ^ rotr(w[i - 15], 18) ^ (w[i - 15] >>> 3);
            const s1 = rotr(w[i - 2], 17) ^ rotr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
            w[i] = (w[i - 16] + s0 + w[i - 7] + s1) >>> 0;
        }

        let a = H[0];
        let b = H[1];
        let c = H[2];
        let d = H[3];
        let e = H[4];
        let f = H[5];
        let g = H[6];
        let h = H[7];

        for (let i = 0; i < 64; i++) {
            const S1 = rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25);
            const ch = (e & f) ^ (~e & g);
            const t1 = (h + S1 + ch + K[i] + w[i]) >>> 0;
            const S0 = rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22);
            const maj = (a & b) ^ (a & c) ^ (b & c);
            const t2 = (S0 + maj) >>> 0;

            h = g;
            g = f;
            f = e;
            e = (d + t1) >>> 0;
            d = c;
            c = b;
            b = a;
            a = (t1 + t2) >>> 0;
        }

        H[0] = (H[0] + a) >>> 0;
        H[1] = (H[1] + b) >>> 0;
        H[2] = (H[2] + c) >>> 0;
        H[3] = (H[3] + d) >>> 0;
        H[4] = (H[4] + e) >>> 0;
        H[5] = (H[5] + f) >>> 0;
        H[6] = (H[6] + g) >>> 0;
        H[7] = (H[7] + h) >>> 0;
    }

    return Array.from(H, (x) => x.toString(16).padStart(8, '0')).join('');
}

function checksum(schemaVersion, exportedAt, tables) {
    return sha256Hex(JSON.stringify({ schema_version: schemaVersion, exported_at: exportedAt, tables }));
}

export async function buildBackup(db) {
    const tables = {
        products: await db.products.toArray(),
        units: await db.units.toArray(),
        settings: await db.settings.toArray(),
        sales: await db.sales.toArray(),
        sync_queue: await db.sync_queue.toArray(),
    };
    const exportedAt = new Date().toISOString();

    return {
        app: 'jade-pos',
        schema_version: SCHEMA_VERSION,
        exported_at: exportedAt,
        checksum: checksum(SCHEMA_VERSION, exportedAt, tables),
        tables,
    };
}

export function validateBackup(data) {
    if (!data || typeof data !== 'object') {
        return { ok: false, error: 'Backup file is not valid JSON.' };
    }
    if (data.schema_version !== SCHEMA_VERSION) {
        return { ok: false, error: `Unsupported schema_version: ${data.schema_version ?? 'missing'}.` };
    }
    if (typeof data.exported_at !== 'string' || !data.exported_at) {
        return { ok: false, error: 'Backup is missing exported_at.' };
    }
    if (!data.tables || typeof data.tables !== 'object') {
        return { ok: false, error: 'Backup is missing tables.' };
    }
    for (const table of BACKUP_TABLES) {
        if (!Array.isArray(data.tables[table])) {
            return { ok: false, error: `Backup table "${table}" is missing or not an array.` };
        }
    }
    if (typeof data.checksum !== 'string' || !data.checksum) {
        return { ok: false, error: 'Backup is missing checksum.' };
    }
    if (checksum(data.schema_version, data.exported_at, data.tables) !== data.checksum) {
        return { ok: false, error: 'Checksum mismatch. The backup file is corrupted or was edited.' };
    }

    const counts = {};
    for (const table of BACKUP_TABLES) counts[table] = data.tables[table].length;
    return { ok: true, counts };
}

function tableKey(table) {
    return table === 'sales' || table === 'sync_queue' ? 'client_uuid' : 'id';
}

export async function importBackup(db, data, mode) {
    const validation = validateBackup(data);
    if (!validation.ok) {
        throw new Error(validation.error);
    }

    if (mode === 'replace') {
        const safety = await buildBackup(db);
        downloadBlob(
            `jade-pos-safety-${new Date().toISOString().replace(/[:.]/g, '-')}.json`,
            JSON.stringify(safety, null, 2),
        );
    }

    const imported = {};

    await db.transaction('rw', db.products, db.units, db.settings, db.sales, db.sync_queue, async () => {
        if (mode === 'replace') {
            for (const table of BACKUP_TABLES) {
                await db.table(table).clear();
            }
        }

        for (const table of BACKUP_TABLES) {
            const key = tableKey(table);
            let count = 0;
            for (const row of data.tables[table]) {
                if (!row || row[key] === undefined || row[key] === null) continue;
                if (mode === 'merge' && await db.table(table).get(row[key])) continue;

                const record = { ...row };
                if (table === 'sync_queue' && record.status !== 'needs_review') {
                    record.next_attempt_at = 0;
                }
                await db.table(table).put(record);
                count += 1;
            }
            imported[table] = count;
        }
    });

    return imported;
}

function csvCell(value) {
    const s = value === null || value === undefined ? '' : String(value);
    return /[",\r\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
}

function toCsv(columns, rows) {
    const header = columns.map((c) => csvCell(c.label)).join(',');
    const body = rows.map((row) => columns.map((c) => csvCell(c.value(row))).join(',')).join('\r\n');
    return `${header}\r\n${body}\r\n`;
}

export function salesCsv(sales, date = todayLocal()) {
    const todays = sales.filter((s) => (s.date || todayLocal(new Date(s.created_at))) === date);
    return toCsv([
        { label: 'receipt_number', value: (s) => s.receipt_number },
        { label: 'client_uuid', value: (s) => s.client_uuid },
        { label: 'date', value: (s) => s.date },
        { label: 'created_at', value: (s) => s.created_at },
        { label: 'payment_method', value: (s) => s.payment_method },
        { label: 'subtotal', value: (s) => s.subtotal },
        { label: 'discount_amount', value: (s) => s.discount_amount },
        { label: 'tax_amount', value: (s) => s.tax_amount },
        { label: 'total', value: (s) => s.total },
        { label: 'paid', value: (s) => s.paid },
        { label: 'change', value: (s) => s.change },
        { label: 'sync_status', value: (s) => s.sync_status },
        {
            label: 'items',
            value: (s) => (s.items || [])
                .map((i) => `${i.name} ${i.quantity}${i.unit_short_name || ''} @ ${i.price}`)
                .join(' | '),
        },
    ], todays);
}

export function queueCsv(entries, salesByUuid = {}) {
    return toCsv([
        { label: 'client_uuid', value: (e) => e.client_uuid },
        { label: 'receipt_number', value: (e) => salesByUuid[e.client_uuid]?.receipt_number || '' },
        { label: 'status', value: (e) => e.status },
        { label: 'attempts', value: (e) => e.attempts ?? 0 },
        { label: 'last_error', value: (e) => e.last_error || '' },
        { label: 'created_at', value: (e) => e.created_at },
        { label: 'total', value: (e) => salesByUuid[e.client_uuid]?.total ?? '' },
        { label: 'payload', value: (e) => JSON.stringify(e.payload) },
    ], entries);
}

export function backupFilename(prefix = 'jade-pos-backup') {
    const stamp = new Date().toISOString().replace(/[:.]/g, '-');
    return `${prefix}-${stamp}.json`;
}
