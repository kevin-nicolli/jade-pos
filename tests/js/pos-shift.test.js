import test from 'node:test';
import assert from 'node:assert/strict';

import {
    SHIFT_DENOMINATIONS,
    cashCountCents,
    parseAmountToCents,
    parseCount,
    varianceCents,
} from '../../resources/js/pos/shift.js';

test('cash count totals bills and coins in centavos', () => {
    assert.deepEqual(SHIFT_DENOMINATIONS, [1000, 500, 200, 100, 50, 20, 10, 5, 1, 0.25]);

    const total = cashCountCents({
        '1000': '1',
        '500': '2',
        '0.25': '3',
        '100': '',
    });
    assert.equal(total, 200075);
    assert.equal(cashCountCents({}), 0);
    assert.equal(parseCount('4'), 4);
    assert.equal(parseCount('0'), 0);
    assert.equal(parseCount('-2'), 0);
    assert.equal(parseCount('2.5'), 0);
});

test('money strings parse to centavos and reject negative values', () => {
    assert.equal(parseAmountToCents('1,234.50'), 123450);
    assert.equal(parseAmountToCents(''), 0);
    assert.equal(parseAmountToCents('0'), 0);
    assert.equal(Number.isNaN(parseAmountToCents('-1')), true);
    assert.equal(Number.isNaN(parseAmountToCents('abc')), true);
});

test('variance compares counted centavos to expected pesos', () => {
    assert.equal(varianceCents(200075, 2000), 75);
    assert.equal(varianceCents(0, 100), -10000);
    assert.equal(varianceCents(15050, 150.5), 0);
});
