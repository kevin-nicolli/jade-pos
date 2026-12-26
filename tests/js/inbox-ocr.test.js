import test from 'node:test';
import assert from 'node:assert/strict';

import { parseEwalletText, OCR_OFFLINE_MESSAGE } from '../../resources/js/inbox-ocr.js';

test('GCash receipt parses amount, reference and date', () => {
    const raw = [
        'GCash',
        'Express Send',
        'Amount Sent',
        '₱1,250.00',
        'Ref No. 0123 4567 89012',
        'Dec 26, 2026 08:15 AM',
        'Total Amount Sent PHP 1,250.00',
    ].join('\n');

    const result = parseEwalletText(raw);

    assert.equal(result.provider, 'GCash');
    assert.equal(result.amount, '1250.00');
    assert.equal(result.reference_no, '0123456789012');
    assert.equal(result.date, '2026-12-26');
    assert.equal(result.confidence, 'high');
    assert.equal(result.raw_text, raw);
});

test('Maya receipt parses PHP amount and numeric date', () => {
    const raw = [
        'Maya',
        'Payment Received',
        'PHP 89.50',
        'Reference Number: 1234567890123',
        'Date 12/26/2026 14:05',
    ].join('\n');

    const result = parseEwalletText(raw);

    assert.equal(result.provider, 'Maya');
    assert.equal(result.amount, '89.50');
    assert.equal(result.reference_no, '1234567890123');
    assert.equal(result.date, '2026-12-26');
    assert.equal(result.confidence, 'high');
});

test('amount keeps exactly two decimals and strips currency symbols and commas', () => {
    assert.equal(parseEwalletText('GCash\nTotal ₱2,500').amount, '2500.00');
    assert.equal(parseEwalletText('Maya\nAmount: PHP 45.5').amount, '45.50');
    assert.equal(parseEwalletText('GCash\n₱0.00').amount, null);
});

test('reference falls back to a standalone 13-digit number', () => {
    const result = parseEwalletText('Maya payment\n0045678901234\nP 120.00');
    assert.equal(result.reference_no, '0045678901234');
    assert.equal(result.amount, '120.00');
});

test('unknown provider and empty text produce low confidence', () => {
    const empty = parseEwalletText('');
    assert.deepEqual(
        {
            provider: empty.provider,
            amount: empty.amount,
            reference_no: empty.reference_no,
            date: empty.date,
            confidence: empty.confidence,
            raw_text: empty.raw_text,
        },
        {
            provider: 'Unknown',
            amount: null,
            reference_no: null,
            date: null,
            confidence: 'low',
            raw_text: '',
        }
    );

    const receipt = parseEwalletText('Official Receipt\nAmount: 100.00');
    assert.equal(receipt.provider, 'Unknown');
    assert.equal(receipt.amount, '100.00');
    assert.equal(receipt.confidence, 'low');
});

test('provider chooses the one with more mentions', () => {
    const result = parseEwalletText('Maya Maya Maya\nGCash\nAmount: 10.00');
    assert.equal(result.provider, 'Maya');
});

test('date supports ISO, day-month-name and rejects invalid dates', () => {
    assert.equal(parseEwalletText('GCash\n2026-01-05\nAmount 10.00').date, '2026-01-05');
    assert.equal(parseEwalletText('GCash\n26 December 2026\nAmount 10.00').date, '2026-12-26');
    assert.equal(parseEwalletText('GCash\n02/30/2026\nAmount 10.00').date, null);
});

test('offline message is clear and short', () => {
    assert.equal(OCR_OFFLINE_MESSAGE, 'Connect once to download the offline text reader, then it works offline.');
});
