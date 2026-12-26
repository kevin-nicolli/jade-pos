/*
 * Web Share Target handler for Jade POS.
 * Appended to the generated Workbox service worker by vite.config.js.
 * It stores shared files in the same IndexedDB database/Dexie store as the app.
 */
(function () {
    'use strict';

    const DB_NAME = 'jade_pos_db';
    // Dexie stores version N as IndexedDB version N * 10. Dexie v4 = IndexedDB v40.
    const DB_VERSION = 40;
    const INBOX_STORE = 'shared_inbox';
    const INBOX_SHELL_CACHE = 'inbox-shell-v1';
    const INBOX_SHELL_URL = '/inbox?shell=1';

    function addIndex(store, name) {
        if (!store.indexNames.contains(name)) {
            store.createIndex(name, name, { unique: false });
        }
    }

    function ensureSchema(db) {
        const stores = [
            ['products', { keyPath: 'id' }, ['product_code', 'updated_at']],
            ['units', { keyPath: 'id' }, ['short_name']],
            ['settings', { keyPath: 'id' }, []],
            ['customers', { keyPath: 'id' }, ['customer_name', 'customer_type', 'updated_at']],
            ['carts', { keyPath: 'id' }, ['created_at', 'updated_at']],
            ['sales', { keyPath: 'client_uuid' }, ['created_at', 'sync_status', 'client_temp_ref']],
            ['sync_queue', { keyPath: 'client_uuid' }, ['status', 'next_attempt_at', 'created_at', 'client_temp_ref']],
            ['meta', { keyPath: 'key' }, []],
            ['shared_inbox', { keyPath: 'id', autoIncrement: true }, ['client_uuid', 'status', 'created_at']],
        ];

        stores.forEach(([name, options, indexes]) => {
            if (db.objectStoreNames.contains(name)) return;
            const store = db.createObjectStore(name, options);
            indexes.forEach((index) => addIndex(store, index));
        });
    }

    function openDb() {
        return new Promise((resolve, reject) => {
            let settled = false;
            const request = indexedDB.open(DB_NAME, DB_VERSION);

            request.onupgradeneeded = () => ensureSchema(request.result);
            request.onerror = () => {
                if (settled) return;
                settled = true;
                reject(request.error || new Error('Storage unavailable.'));
            };
            request.onblocked = () => {
                if (settled) return;
                settled = true;
                reject(new Error('Storage is busy.'));
            };
            request.onsuccess = () => {
                const db = request.result;
                if (settled) {
                    db.close();
                    return;
                }
                settled = true;
                resolve(db);
            };
        });
    }

    function makeUuid() {
        if (self.crypto && typeof self.crypto.randomUUID === 'function') {
            return self.crypto.randomUUID();
        }
        const bytes = new Uint8Array(16);
        self.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
        return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
    }

    function inferMime(fileName) {
        const lower = String(fileName || '').toLowerCase();
        if (/\.pdf$/.test(lower)) return 'application/pdf';
        if (/\.jpe?g$/.test(lower)) return 'image/jpeg';
        if (/\.png$/.test(lower)) return 'image/png';
        if (/\.webp$/.test(lower)) return 'image/webp';
        return 'application/octet-stream';
    }

    function fallbackFileName(mime, index) {
        if (mime === 'application/pdf') return `shared-document-${index + 1}.pdf`;
        if (mime === 'image/jpeg') return `shared-image-${index + 1}.jpg`;
        if (mime === 'image/png') return `shared-image-${index + 1}.png`;
        if (mime === 'image/webp') return `shared-image-${index + 1}.webp`;
        return `shared-file-${index + 1}`;
    }

    function cleanField(value) {
        return typeof value === 'string' ? value.trim() : '';
    }

    function buildRecords(formData) {
        const title = cleanField(formData.get('title'));
        const text = cleanField(formData.get('text'));
        const url = cleanField(formData.get('url'));
        const files = [];

        ['files', 'files[]'].forEach((fieldName) => {
            formData.getAll(fieldName).forEach((value) => {
                if (value && typeof value === 'object' && typeof value.size === 'number' && typeof value.type === 'string') {
                    files.push(value);
                }
            });
        });

        const createdAt = new Date().toISOString();
        const records = files.map((file, index) => {
            const fileName = (typeof file.name === 'string' && file.name.trim())
                ? file.name.trim()
                : fallbackFileName(file.type, index);
            const mimeType = file.type || inferMime(fileName);
            const blob = file instanceof Blob ? file : new Blob([file], { type: mimeType });

            return {
                client_uuid: makeUuid(),
                file_name: fileName,
                mime_type: mimeType,
                size: blob.size,
                source: 'share_target',
                title,
                text,
                url,
                status: 'pending',
                created_at: createdAt,
                blob,
            };
        });

        if (records.length === 0 && (title || text || url)) {
            const note = [title, text, url].filter(Boolean).join('\n');
            const blob = new Blob([note], { type: 'text/plain' });
            records.push({
                client_uuid: makeUuid(),
                file_name: title || 'Shared text',
                mime_type: 'text/plain',
                size: blob.size,
                source: 'share_target',
                title,
                text,
                url,
                status: 'pending',
                created_at: createdAt,
                blob,
            });
        }

        return records;
    }

    async function handleShareTarget(request) {
        try {
            const formData = await request.formData();
            const records = buildRecords(formData);
            if (records.length === 0) {
                throw new Error('No shared file or text was received.');
            }

            const db = await openDb();
            try {
                await new Promise((resolve, reject) => {
                    const transaction = db.transaction(INBOX_STORE, 'readwrite');
                    const store = transaction.objectStore(INBOX_STORE);
                    records.forEach((record) => store.add(record));
                    transaction.oncomplete = () => resolve();
                    transaction.onerror = () => reject(transaction.error || new Error('Could not save shared file.'));
                    transaction.onabort = () => reject(transaction.error || new Error('Could not save shared file.'));
                });
            } finally {
                db.close();
            }

            return Response.redirect(new URL('/inbox?shared=1', self.location.origin).href, 303);
        } catch (error) {
            console.warn('[share-target] Could not store shared item:', error);
            return Response.redirect(new URL('/inbox?error=share_failed', self.location.origin).href, 303);
        }
    }

    async function handleInboxNavigation(request) {
        try {
            const response = await fetch(request);
            if (response) return response;
        } catch (error) {
            // Offline: use the cached inbox shell below.
        }

        try {
            const cache = await caches.open(INBOX_SHELL_CACHE);
            const cached = await cache.match(new URL(INBOX_SHELL_URL, self.location.origin).href);
            if (cached) return cached;
        } catch (error) {
            // Cache storage can be unavailable.
        }

        return new Response(
            '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>Shared Inbox</title></head><body style="font-family:system-ui,sans-serif;padding:24px;color:#1c1917"><h1 style="color:#1E5E3A">Shared Inbox</h1><p>Inbox is offline and its page shell is not cached yet. Reconnect and open /inbox once.</p></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=UTF-8' } }
        );
    }

    self.addEventListener('install', (event) => {
        event.waitUntil((async () => {
            try {
                const shellUrl = new URL(INBOX_SHELL_URL, self.location.origin).href;
                const response = await fetch(shellUrl, { credentials: 'same-origin', cache: 'no-store' });
                if (response && response.ok) {
                    const cache = await caches.open(INBOX_SHELL_CACHE);
                    await cache.put(shellUrl, response.clone());
                }
            } catch (error) {
                // The inbox still works online if the shell could not be cached at install time.
            }
        })());
    });

    self.addEventListener('fetch', (event) => {
        const request = event.request;
        if (!request || !request.url) return;

        let url;
        try {
            url = new URL(request.url);
        } catch (error) {
            return;
        }
        if (url.origin !== self.location.origin) return;

        if (request.method === 'POST' && url.pathname === '/share-target') {
            try {
                event.respondWith(handleShareTarget(request));
            } catch (error) {
                // Another fetch listener already handled this event.
            }
            return;
        }

        if (request.method === 'GET' && request.mode === 'navigate' && url.pathname === '/inbox') {
            try {
                event.respondWith(handleInboxNavigation(request));
            } catch (error) {
                // Another fetch listener already handled this event.
            }
        }
    });
})();
