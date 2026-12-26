import test from 'node:test';
import assert from 'node:assert/strict';

import {
    buildOcrNote,
    normalizeOcrDate,
    paymentMethodForProvider,
    todayInManila,
} from '../../resources/js/inbox-handoff.js';

test('GCash and Maya providers map to existing payment method names', () => {
    assert.equal(paymentMethodForProvider('GCash'), 'GCash');
    assert.equal(paymentMethodForProvider('maya'), 'Maya');
    assert.equal(paymentMethodForProvider('Unknown'), null);
    assert.equal(paymentMethodForProvider(''), null);
});

test('OCR note combines provider and reference without duplicating', () => {
    assert.equal(
        buildOcrNote({ provider: 'GCash', reference_no: '0123456789012' }),
        'Inbox OCR: GCash · Ref 0123456789012'
    );
    assert.equal(buildOcrNote({ provider: 'Unknown', reference_no: '123456' }), 'Inbox OCR: Ref 123456');
    assert.equal(buildOcrNote({ provider: 'Maya', reference_no: null }), 'Inbox OCR: Maya');
    assert.equal(buildOcrNote({ provider: 'Unknown', reference_no: null }), '');
    assert.equal(buildOcrNote(null), '');
});

test('OCR date keeps valid YYYY-MM-DD and falls back to Asia/Manila today', () => {
    const now = new Date('2026-12-26T17:30:00Z'); // 2026-12-27 01:30 in Manila
    assert.equal(todayInManila(now), '2026-12-27');
    assert.equal(normalizeOcrDate('2026-12-26', now), '2026-12-26');
    assert.equal(normalizeOcrDate('not-a-date', now), '2026-12-27');
    assert.equal(normalizeOcrDate('2026-02-30', now), '2026-12-27');
    assert.equal(normalizeOcrDate(null, now), '2026-12-27');
});
