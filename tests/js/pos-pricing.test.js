import test from 'node:test';
import assert from 'node:assert/strict';

import {
    convertQuantity,
    calculateStatutoryDiscount,
    normalizeStatutoryDiscountType,
} from '../../resources/js/pos/pricing.js';

function line(overrides = {}) {
    return {
        unit: 'pc',
        unit_price: 112,
        quantity: 1,
        tax_class: 'vatable',
        is_basic_necessity: false,
        is_20pct_sc_pwd_eligible: true,
        promo_discount: 0,
        ...overrides,
    };
}

test('SC discount removes VAT and applies 20% off the VAT-exclusive price', () => {
    const summary = calculateStatutoryDiscount([line()], 'sc', 'vat');

    assert.equal(summary.discount_type, 'sc');
    assert.equal(summary.gross_total, 112);
    assert.equal(summary.vatable_sales, 0);
    assert.equal(summary.vat_exempt_sales, 100);
    assert.equal(summary.vat_amount, 0);
    assert.equal(summary.discount_amount, 20);
    assert.equal(summary.net_payable, 80);
});

test('PWD discount on a basic necessity uses the 5% discounted price with VAT kept', () => {
    const summary = calculateStatutoryDiscount([
        line({ is_basic_necessity: true, is_20pct_sc_pwd_eligible: false }),
    ], 'pwd', 'vat');

    assert.equal(summary.discount_type, 'pwd');
    assert.equal(summary.vatable_sales, 100);
    assert.equal(summary.vat_exempt_sales, 0);
    assert.equal(summary.vat_amount, 12);
    assert.equal(summary.discount_amount, 5.6);
    assert.equal(summary.net_payable, 106.4);
});

test('non-VAT store applies 20% off the full gross amount', () => {
    const summary = calculateStatutoryDiscount([line()], 'senior', 'non_vat');

    assert.equal(summary.discount_type, 'sc');
    assert.equal(summary.vat_exempt_sales, 112);
    assert.equal(summary.vat_amount, 0);
    assert.equal(summary.discount_amount, 22.4);
    assert.equal(summary.net_payable, 89.6);
});

test('statutory and promo discounts use the lower payable total', () => {
    const statutoryWins = calculateStatutoryDiscount([line({ unit_price: 100, promo_discount: 10 })], 'sc', 'vat');
    assert.equal(statutoryWins.discount_amount, 17.86);
    assert.equal(statutoryWins.net_payable, 71.43);

    const promoWins = calculateStatutoryDiscount([line({ unit_price: 100, promo_discount: 30 })], 'sc', 'vat');
    assert.equal(promoWins.discount_amount, 30);
    assert.equal(promoWins.net_payable, 70);
});

test('BNPC 5% discount is capped at 125.00 per week across lines', () => {
    const summary = calculateStatutoryDiscount([
        line({ unit_price: 2000, is_basic_necessity: true, is_20pct_sc_pwd_eligible: false }),
        line({ unit_price: 1000, is_basic_necessity: true, is_20pct_sc_pwd_eligible: false }),
    ], 'pwd', 'vat');

    assert.equal(summary.bnpc_discount_used, 125);
    assert.equal(summary.discount_amount, 125);
    assert.equal(summary.net_payable, 2875);
});

test('normalizeStatutoryDiscountType maps aliases and dual status', () => {
    assert.equal(normalizeStatutoryDiscountType('senior'), 'sc');
    assert.equal(normalizeStatutoryDiscountType('sc'), 'sc');
    assert.equal(normalizeStatutoryDiscountType('PWD'), 'pwd');
    assert.equal(normalizeStatutoryDiscountType('sc_pwd'), 'sc_pwd');
    assert.equal(normalizeStatutoryDiscountType('none'), 'none');
});

test('convertQuantity preserves base stock and rejects fractional discrete units', () => {
    const pc = { conversion_factor: 1, allow_decimal: false };
    const pack = { conversion_factor: 12, allow_decimal: false };
    const kg = { conversion_factor: 2, allow_decimal: true };

    assert.equal(convertQuantity(12, pc, pack), 1);
    assert.equal(convertQuantity(1, pack, pc), 12);
    assert.equal(convertQuantity(1, pc, kg), 0.5);
    assert.equal(convertQuantity(0.5, kg, pc), 1);
    assert.throws(() => convertQuantity(1, pc, pack), /Fractional quantities are not allowed/);
});
