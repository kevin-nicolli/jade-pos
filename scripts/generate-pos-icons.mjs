import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

function crc32(buf) {
    let table = crc32.table;
    if (!table) {
        table = crc32.table = new Uint32Array(256);
        for (let n = 0; n < 256; n++) {
            let c = n;
            for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
            table[n] = c >>> 0;
        }
    }
    let crc = 0xffffffff;
    for (let i = 0; i < buf.length; i++) crc = table[(crc ^ buf[i]) & 0xff] ^ (crc >>> 8);
    return (crc ^ 0xffffffff) >>> 0;
}

function chunk(type, data) {
    const len = Buffer.alloc(4);
    len.writeUInt32BE(data.length, 0);
    const typeBuf = Buffer.from(type, 'ascii');
    const crc = Buffer.alloc(4);
    crc.writeUInt32BE(crc32(Buffer.concat([typeBuf, data])), 0);
    return Buffer.concat([len, typeBuf, data, crc]);
}

function png(width, height, pixels) {
    const raw = Buffer.alloc((width * 4 + 1) * height);
    for (let y = 0; y < height; y++) {
        raw[y * (width * 4 + 1)] = 0;
        pixels.copy(raw, y * (width * 4 + 1) + 1, y * width * 4, (y + 1) * width * 4);
    }
    const ihdr = Buffer.alloc(13);
    ihdr.writeUInt32BE(width, 0);
    ihdr.writeUInt32BE(height, 4);
    ihdr[8] = 8;
    ihdr[9] = 6;
    ihdr[10] = 0;
    ihdr[11] = 0;
    ihdr[12] = 0;
    return Buffer.concat([
        Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
        chunk('IHDR', ihdr),
        chunk('IDAT', zlib.deflateSync(raw)),
        chunk('IEND', Buffer.alloc(0)),
    ]);
}

function drawIcon(size, maskable = false) {
    const pixels = Buffer.alloc(size * size * 4);
    const set = (x, y, r, g, b, a = 255) => {
        if (x < 0 || y < 0 || x >= size || y >= size) return;
        const i = (y * size + x) * 4;
        pixels[i] = r;
        pixels[i + 1] = g;
        pixels[i + 2] = b;
        pixels[i + 3] = a;
    };

    const radius = maskable ? 0 : size * 0.22;
    const bg = [5, 150, 105];
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            if (maskable) {
                set(x, y, ...bg);
                continue;
            }
            let inside = true;
            const r = radius;
            const cx = x < r ? r : x >= size - r ? size - r - 1 : x;
            const cy = y < r ? r : y >= size - r ? size - r - 1 : y;
            const dx = x - cx;
            const dy = y - cy;
            if (dx * dx + dy * dy > r * r) inside = false;
            if (inside) set(x, y, ...bg);
        }
    }

    const scale = maskable ? 0.68 : 0.76;
    const w = size * scale * 0.62;
    const h = size * scale * 0.82;
    const left = (size - w) / 2;
    const top = (size - h) / 2;
    const white = [255, 255, 255];
    const ink = [5, 120, 87];
    const r = size * 0.045;

    for (let y = Math.floor(top); y < top + h; y++) {
        for (let x = Math.floor(left); x < left + w; x++) {
            let inside = true;
            const cx = x < left + r ? left + r : x > left + w - r ? left + w - r : x;
            const cy = y < top + r ? top + r : y > top + h - r ? top + h - r : y;
            const dx = x - cx;
            const dy = y - cy;
            if (dx * dx + dy * dy > r * r) inside = false;
            if (inside) set(x, y, ...white);
        }
    }

    const lineH = Math.max(2, Math.floor(size * 0.028));
    const lineGap = h * 0.17;
    for (let i = 0; i < 3; i++) {
        const ly = Math.floor(top + h * 0.2 + i * lineGap);
        const lx1 = Math.floor(left + w * 0.16);
        const lx2 = Math.floor(left + w * (i === 1 ? 0.68 : 0.84));
        for (let y = ly; y < ly + lineH; y++) {
            for (let x = lx1; x < lx2; x++) set(x, y, ...ink);
        }
    }

    // Total bar near the bottom of the receipt.
    const ly = Math.floor(top + h * 0.78);
    const lx1 = Math.floor(left + w * 0.16);
    const lx2 = Math.floor(left + w * 0.84);
    for (let y = ly; y < ly + lineH * 2; y++) {
        for (let x = lx1; x < lx2; x++) set(x, y, ...ink);
    }

    return png(size, size, pixels);
}

const outDir = path.resolve('public/icons');
fs.mkdirSync(outDir, { recursive: true });
fs.writeFileSync(path.join(outDir, 'icon-192.png'), drawIcon(192));
fs.writeFileSync(path.join(outDir, 'icon-512.png'), drawIcon(512));
fs.writeFileSync(path.join(outDir, 'maskable-512.png'), drawIcon(512, true));
console.log('Generated POS PWA icons in public/icons');
