import { round2, round3 } from './format.js';

/**
 * Mirrors App\Services\Pos\UnitConversionService::resolveProductUnit.
 */
export function resolveProductUnit(product, unitsById = {}, unitId = null, unitShortName = null) {
    const productUnits = product.units || [];
    let productUnit = null;
    let unit = null;

    const unitFromProductUnit = (pu) => ({
        id: pu.unit_id,
        short_name: pu.short_name,
        name: pu.name || pu.short_name,
        conversion_factor: Number(pu.conversion_factor ?? 1),
        allow_decimal: Boolean(pu.allow_decimal),
    });

    if (unitId !== null && unitId !== undefined && unitId !== '') {
        productUnit = productUnits.find((pu) => String(pu.unit_id) === String(unitId)) || null;
        unit = productUnit ? unitFromProductUnit(productUnit) : unitsById[String(unitId)] || null;
    } else if (unitShortName) {
        productUnit = productUnits.find((pu) => pu.short_name === unitShortName) || null;
        unit = productUnit
            ? unitFromProductUnit(productUnit)
            : Object.values(unitsById).find((u) => u.short_name === unitShortName) || null;
    } else {
        if (product.base_unit_id) {
            productUnit = productUnits.find((pu) => String(pu.unit_id) === String(product.base_unit_id)) || null;
            unit = productUnit ? unitFromProductUnit(productUnit) : unitsById[String(product.base_unit_id)] || null;
        }
        if (!unit && product.unit) {
            productUnit = productUnits.find((pu) => pu.short_name === product.unit) || null;
            unit = productUnit
                ? unitFromProductUnit(productUnit)
                : Object.values(unitsById).find((u) => u.short_name === product.unit) || null;
        }
    }

    if (!unit) {
        unit = Object.values(unitsById).find((u) => u.short_name === 'pc') || {
            id: null,
            short_name: product.unit || 'pc',
            name: product.unit || 'pc',
            conversion_factor: 1,
            allow_decimal: false,
        };
    }

    const isBaseUnit = Boolean(productUnit?.is_default)
        || (unit && product.base_unit_id && String(unit.id) === String(product.base_unit_id))
        || (unit && !product.base_unit_id && product.unit === unit.short_name);

    let conversionFactor = isBaseUnit
        ? 1
        : Number(productUnit?.conversion_factor ?? unit?.conversion_factor ?? 1);
    if (!(conversionFactor > 0)) conversionFactor = 1;

    return {
        unit_id: unit.id ?? null,
        unit_short_name: unit.short_name,
        unit_name: unit.name,
        conversion_factor: conversionFactor,
        allow_decimal: Boolean(unit.allow_decimal),
        is_base_unit: isBaseUnit,
        b2c_price: productUnit?.b2c_price ?? null,
        b2b_price: productUnit?.b2b_price ?? null,
        b2b_min_qty: productUnit?.b2b_min_qty ?? null,
    };
}

/**
 * Mirrors App\Services\Pos\UnitConversionService::normalizeQuantity.
 */
export function normalizeQuantity(quantity, unitInfo) {
    const qty = round3(quantity);
    if (qty <= 0) {
        throw new Error('Quantity must be greater than zero.');
    }
    if (!unitInfo.allow_decimal) {
        if (Math.abs(qty - Math.round(qty)) > 0.0001) {
            throw new Error('Fractional quantities are not allowed for this unit.');
        }
        return Math.round(qty);
    }
    return qty;
}

export function convertQuantity(quantity, fromUnitInfo = {}, toUnitInfo = {}) {
    const fromFactor = Number(fromUnitInfo?.conversion_factor ?? 1) > 0
        ? Number(fromUnitInfo.conversion_factor ?? 1)
        : 1;
    const toFactor = Number(toUnitInfo?.conversion_factor ?? 1) > 0
        ? Number(toUnitInfo.conversion_factor ?? 1)
        : 1;
    const baseQuantity = round3(Number(quantity) * fromFactor);
    return normalizeQuantity(baseQuantity / toFactor, toUnitInfo);
}

function shouldUseWholesale(qty, threshold, wholesalePrice) {
    if (threshold === null || threshold === undefined || threshold === '') return false;
    if (Number(threshold) <= 0) return false;
    if (wholesalePrice === null || wholesalePrice === undefined || wholesalePrice === '') return false;
    return qty >= Number(threshold);
}

/**
 * Mirrors App\Services\Pos\PosPricingCalculator::calculate for sale lines.
 * pricingMode 'b2b' forces the wholesale price when the product has one.
 */
export function calculate(product, quantity = 1, discount = 0, discountType = 'fixed', unitInfo = {}, priceOverride = null, pricingMode = 'b2c') {
    const qty = Math.max(0, Number(quantity) || 0);
    const conversionFactor = Math.max(0.000001, Number(unitInfo.conversion_factor ?? 1));
    const allowDecimal = Boolean(unitInfo.allow_decimal ?? false);
    const isBaseUnit = Boolean(unitInfo.is_base_unit ?? true);

    const productPrice = Number(product.price ?? 0);
    const productThreshold = product.min_wholesale ?? null;
    const legacyWholesalePrice = product.wholesale_price ?? null;
    const taxRate = Number(product.tax_rate ?? 0);
    const taxType = Number(product.tax_type ?? 0);

    const unitRegularPrice = unitInfo.b2c_price ?? null;
    const regularPrice = unitRegularPrice !== null
        ? Number(unitRegularPrice)
        : productPrice * conversionFactor;

    const unitB2bPrice = unitInfo.b2b_price ?? null;
    const wholesalePrice = unitB2bPrice !== null
        ? Number(unitB2bPrice)
        : (legacyWholesalePrice !== null && legacyWholesalePrice !== ''
            ? Number(legacyWholesalePrice) * conversionFactor
            : null);

    const unitThreshold = unitInfo.b2b_min_qty ?? null;
    let threshold;
    if (unitThreshold !== null && unitThreshold !== undefined) {
        threshold = unitThreshold;
    } else if (productThreshold !== null && productThreshold !== undefined && productThreshold !== '') {
        threshold = isBaseUnit ? productThreshold : Number(productThreshold) / conversionFactor;
    } else {
        threshold = null;
    }

    let baseUnitPrice = regularPrice;
    let isWholesale = false;
    const forceWholesale = String(pricingMode || 'b2c').toLowerCase() === 'b2b'
        && wholesalePrice !== null
        && wholesalePrice !== '';

    if (priceOverride !== null && priceOverride !== undefined && priceOverride !== '') {
        baseUnitPrice = Number(priceOverride);
    } else if (forceWholesale || shouldUseWholesale(qty, threshold, wholesalePrice)) {
        baseUnitPrice = Number(wholesalePrice);
        isWholesale = true;
    }

    const discountInput = Math.max(0, Number(discount) || 0);
    let unitDiscount = discountType === 'percentage'
        ? baseUnitPrice * (Math.min(discountInput, 100) / 100)
        : discountInput;
    unitDiscount = Math.min(unitDiscount, baseUnitPrice);

    const effectiveBase = Math.max(0, baseUnitPrice - unitDiscount);

    let unitTax = 0;
    let chargedUnitPrice = effectiveBase;
    let netUnitPrice = effectiveBase;
    let basePriceForReturn = regularPrice;

    if (taxType === 1) {
        unitTax = effectiveBase * (taxRate / 100);
        netUnitPrice = effectiveBase;
        chargedUnitPrice = effectiveBase + unitTax;
        basePriceForReturn = regularPrice + regularPrice * (taxRate / 100);
    } else if (taxType === 2) {
        unitTax = effectiveBase * (taxRate / 100);
        chargedUnitPrice = effectiveBase;
        netUnitPrice = effectiveBase - unitTax;
    }

    return {
        price: round2(chargedUnitPrice),
        unit_price: round2(netUnitPrice),
        product_tax: round2(unitTax * qty),
        sub_total: round2(chargedUnitPrice * qty),
        base_price: round2(basePriceForReturn),
        product_discount: round2(unitDiscount * qty),
        product_discount_per_unit: round2(unitDiscount),
        is_wholesale: isWholesale,
        wholesale_min_qty: threshold,
        wholesale_price: wholesalePrice,
        conversion_factor: conversionFactor,
        base_quantity: round3(qty * conversionFactor),
        allow_decimal: allowDecimal,
        unit_id: unitInfo.unit_id ?? null,
        unit_short_name: unitInfo.unit_short_name ?? null,
    };
}

const STATUTORY_VAT_RATE = 1.12;
const STATUTORY_SC_PWD_RATE = 0.2;
const STATUTORY_BNPC_RATE = 0.05;
const STATUTORY_BNPC_WEEKLY_CAP_CENTS = 12500;

export function normalizeStatutoryDiscountType(discountType) {
    if (discountType === null || discountType === undefined) return 'none';
    const tokens = Array.isArray(discountType)
        ? discountType
        : String(discountType).toLowerCase().split(/[^a-z]+/).filter(Boolean);
    let hasSc = false;
    let hasPwd = false;
    let hasBoth = false;
    for (const raw of tokens) {
        const token = String(raw).trim().toLowerCase();
        if (token === 'sc' || token === 'senior') hasSc = true;
        else if (token === 'pwd') hasPwd = true;
        else if (token === 'both') hasBoth = true;
    }
    if (hasBoth || (hasSc && hasPwd)) return 'sc_pwd';
    if (hasSc) return 'sc';
    if (hasPwd) return 'pwd';
    return 'none';
}

export function normalizeStoreTaxMode(storeTaxMode) {
    const normalized = String(storeTaxMode ?? '').trim().toLowerCase().replace(/[-\s]+/g, '_');
    if (['non_vat', 'nonvat', 'non_vat_store'].includes(normalized)) return 'non_vat';
    return 'vat';
}

function statutoryToCents(value) {
    return Math.floor(Number(value) * 100 + 0.5 + 1e-7);
}

function statutoryFromCents(cents) {
    return round2(cents / 100);
}

function statutoryVatExclusiveCents(grossCents) {
    return Math.floor((grossCents / STATUTORY_VAT_RATE) + 0.5);
}

function statutoryPercentageCents(baseCents, rate) {
    return Math.floor((baseCents * rate) + 0.5);
}

function statutoryRegularBuckets(grossCents, taxClass, storeTaxMode) {
    if (taxClass === 'vat_exempt') return { vatable: 0, vatExempt: grossCents, zeroRated: 0, vat: 0 };
    if (taxClass === 'zero_rated') return { vatable: 0, vatExempt: 0, zeroRated: grossCents, vat: 0 };
    if (storeTaxMode === 'vat') {
        const vatable = statutoryVatExclusiveCents(grossCents);
        return { vatable, vatExempt: 0, zeroRated: 0, vat: grossCents - vatable };
    }
    return { vatable: grossCents, vatExempt: 0, zeroRated: 0, vat: 0 };
}

function statutory20Option(grossCents, taxClass, storeTaxMode, remainingCapCents) {
    const baseCents = storeTaxMode === 'vat' && taxClass === 'vatable'
        ? statutoryVatExclusiveCents(grossCents)
        : grossCents;
    const discountCents = statutoryPercentageCents(baseCents, STATUTORY_SC_PWD_RATE);
    const isZeroRated = taxClass === 'zero_rated';
    return {
        vatable: 0,
        vatExempt: isZeroRated ? 0 : baseCents,
        zeroRated: isZeroRated ? baseCents : 0,
        vat: 0,
        discount: discountCents,
        net: baseCents - discountCents,
        bnpcUsed: 0,
        remainingCapCents,
    };
}

/**
 * Mirrors App\Services\BirTaxDiscountService::calculate for POS checkout previews.
 */
export function calculateStatutoryDiscount(
    linesInput,
    discountType = 'none',
    storeTaxMode = 'vat',
    remainingWeeklyBnpcCap = null,
) {
    const mode = normalizeStoreTaxMode(storeTaxMode);
    const normalizedType = normalizeStatutoryDiscountType(discountType);
    let remainingCapCents = STATUTORY_BNPC_WEEKLY_CAP_CENTS;
    if (remainingWeeklyBnpcCap !== null && remainingWeeklyBnpcCap !== undefined && remainingWeeklyBnpcCap !== '') {
        const cap = Number(remainingWeeklyBnpcCap);
        remainingCapCents = cap > 0 ? Math.min(STATUTORY_BNPC_WEEKLY_CAP_CENTS, statutoryToCents(cap)) : 0;
    }

    const totals = {
        gross: 0,
        vatable: 0,
        vatExempt: 0,
        zeroRated: 0,
        vat: 0,
        discount: 0,
        net: 0,
        bnpcUsed: 0,
    };

    for (const line of Array.isArray(linesInput) ? linesInput : []) {
        if (!line || typeof line !== 'object') continue;
        const rawUnit = String(line.unit ?? 'pc').toLowerCase().trim();
        const unit = ['pc', 'pack', 'case', 'kg'].includes(rawUnit) ? rawUnit : 'pc';
        const rawTaxClass = String(line.tax_class ?? 'vatable').toLowerCase().trim();
        const taxClass = ['vatable', 'vat_exempt', 'zero_rated'].includes(rawTaxClass) ? rawTaxClass : 'vatable';
        const quantity = Math.max(0, Number(line.quantity) || 0);
        if (quantity <= 0) continue;
        const effectiveUnit = unit !== 'kg' && Math.abs(quantity - Math.round(quantity)) > 0.0001 ? 'kg' : unit;
        const effectiveQuantity = Math.abs(quantity - Math.round(quantity)) > 0.0001 ? quantity : Math.round(quantity);

        const unitPrice = Math.max(0, Number(line.unit_price) || 0);
        const lineGrossCents = statutoryToCents(unitPrice * effectiveQuantity);
        const isBasicNecessity = Boolean(line.is_basic_necessity);
        const is20PctEligible = Boolean(line.is_20pct_sc_pwd_eligible);
        const promoCents = line.promo_discount === null || line.promo_discount === undefined || line.promo_discount === ''
            ? 0
            : Math.min(lineGrossCents, statutoryToCents(Math.max(0, Number(line.promo_discount) || 0)));

        const effectiveType = line.discount_type !== null && line.discount_type !== undefined && line.discount_type !== '' && !(Array.isArray(line.discount_type) && line.discount_type.length === 0)
            ? normalizeStatutoryDiscountType(line.discount_type)
            : normalizedType;
        const statutoryAllowed = effectiveType !== 'none';
        const regular = statutoryRegularBuckets(lineGrossCents, taxClass, mode);

        let best = null;
        if (promoCents > 0) {
            best = {
                ...regular,
                discount: promoCents,
                net: lineGrossCents - promoCents,
                bnpcUsed: 0,
                remainingCapCents,
            };
        }

        if (statutoryAllowed && is20PctEligible) {
            const option = statutory20Option(lineGrossCents, taxClass, mode, remainingCapCents);
            if (best === null || option.net <= best.net) best = option;
        } else if (statutoryAllowed && isBasicNecessity) {
            const bnpcRaw = statutoryPercentageCents(lineGrossCents, STATUTORY_BNPC_RATE);
            const bnpcApplied = Math.min(bnpcRaw, remainingCapCents);
            if (bnpcApplied > 0) {
                const option = {
                    ...regular,
                    discount: bnpcApplied,
                    net: lineGrossCents - bnpcApplied,
                    bnpcUsed: bnpcApplied,
                    remainingCapCents: remainingCapCents - bnpcApplied,
                };
                if (best === null || option.net <= best.net) best = option;
            }
        }

        if (best === null) {
            best = { ...regular, discount: 0, net: lineGrossCents, bnpcUsed: 0, remainingCapCents };
        }

        remainingCapCents = best.remainingCapCents;
        totals.gross += lineGrossCents;
        totals.vatable += best.vatable;
        totals.vatExempt += best.vatExempt;
        totals.zeroRated += best.zeroRated;
        totals.vat += best.vat;
        totals.discount += best.discount;
        totals.net += best.net;
        totals.bnpcUsed += best.bnpcUsed;
    }

    return {
        store_tax_mode: mode,
        discount_type: normalizedType,
        gross_total: statutoryFromCents(totals.gross),
        vatable_sales: statutoryFromCents(totals.vatable),
        vat_exempt_sales: statutoryFromCents(totals.vatExempt),
        zero_rated_sales: statutoryFromCents(totals.zeroRated),
        vat_amount: statutoryFromCents(totals.vat),
        discount_amount: statutoryFromCents(totals.discount),
        net_payable: statutoryFromCents(totals.net),
        bnpc_discount_used: statutoryFromCents(totals.bnpcUsed),
        remaining_bnpc_cap: statutoryFromCents(remainingCapCents),
    };
}

/**
 * Mirrors the order totals in App\Http\Controllers\Api\Sync\SyncSalesController.
 */
export function computeOrderTotals(subtotalInput, { taxPercentage = 0, discountPercentage = 0, shipping = 0, paid = null } = {}) {
    const subtotal = round2(subtotalInput);
    const taxPct = Math.round(Number(taxPercentage) || 0);
    const discountPct = Math.round(Number(discountPercentage) || 0);
    const shippingAmount = round2(shipping);

    const discountAmount = round2(subtotal * (discountPct / 100));
    const taxable = round2(subtotal - discountAmount);
    const taxAmount = round2(taxable * (taxPct / 100));
    const total = round2(taxable + taxAmount + shippingAmount);

    const paidAmount = paid === null || paid === undefined ? total : round2(paid);
    const due = Math.max(0, round2(total - paidAmount));
    const change = Math.max(0, round2(paidAmount - total));
    const applied = Math.min(paidAmount, total);

    let status = 'Paid';
    if (paidAmount <= 0) status = 'Unpaid';
    else if (paidAmount < total) status = 'Partial';

    return {
        subtotal,
        discountPercentage: discountPct,
        discountAmount,
        taxable,
        taxPercentage: taxPct,
        taxAmount,
        shipping: shippingAmount,
        total,
        paid: paidAmount,
        due,
        change,
        applied,
        status,
    };
}
