<?php

namespace App\Livewire\Pos;

use App\Services\Pos\PosPricingCalculator;
use App\Services\Pos\UnitConversionService;
use Gloudemans\Shoppingcart\Facades\Cart;
use InvalidArgumentException;
use Livewire\Component;
use Modules\Product\Entities\Product;

class Checkout extends Component
{
    public $listeners = ['productSelected', 'discountModalRefresh'];

    public $cart_instance;
    public $customers;
    public $global_discount;
    public $global_tax;
    public $shipping;
    public $quantity;
    public $check_quantity;
    public $discount_type;
    public $item_discount;
    public $total_item_discount;
    public $data;
    public $customer_id;
    public $total_amount;
    public $item_vat;
    public $total_item_vat;
    public $unitSwitchVersion = 0;

    public function mount($cartInstance, $customers): void
    {
        $this->cart_instance = $cartInstance;
        $this->customers = $customers;
        $this->global_discount = 0;
        $this->global_tax = 0;
        $this->shipping = 0.00;
        $this->check_quantity = [];
        $this->quantity = [];
        $this->discount_type = [];
        $this->item_discount = [];
        $this->total_item_discount = 0;
        $this->total_amount = 0;
        $this->total_item_vat = 0;
        $this->item_vat = [];
    }

    public function hydrate(): void
    {
        $this->total_amount = $this->calculateTotal();
    }

    private function pricing(): PosPricingCalculator
    {
        return app(PosPricingCalculator::class);
    }

    private function units(): UnitConversionService
    {
        return app(UnitConversionService::class);
    }

    private function lineKey($productId, array $unitInfo): string
    {
        if ($unitInfo['is_base_unit'] ?? true) {
            return (string) $productId;
        }

        $unitKey = $unitInfo['unit_id'] ?? ($unitInfo['unit_short_name'] ?? 'unit');

        return $productId . ':' . $unitKey;
    }

    private function stockLimitFor(Product|array $product, array $unitInfo): float
    {
        $baseStock = is_array($product)
            ? ($product['product_quantity'] ?? 0)
            : $product->product_quantity;

        return $this->units()->stockLimit(
            $baseStock,
            (float) ($unitInfo['conversion_factor'] ?? 1),
            (bool) ($unitInfo['allow_decimal'] ?? false)
        );
    }

    private function unitInfoForCartItem(object $cartItem, Product|array $product): array
    {
        $options = $cartItem->options;
        $unitInfo = $this->units()->resolveProductUnit(
            $product,
            $options->unit_id ?? null,
            $options->unit_short_name ?? ($options->unit ?? null)
        );

        if (isset($options->conversion_factor) && $options->conversion_factor !== null) {
            $unitInfo['conversion_factor'] = (float) $options->conversion_factor;
        }
        if (isset($options->is_base_unit)) {
            $unitInfo['is_base_unit'] = (bool) $options->is_base_unit;
        }

        return $unitInfo;
    }

    public function calculateTotal(): float
    {
        return (float) Cart::instance($this->cart_instance)->total() + (float) $this->shipping;
    }

    public function render(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        $cart_items = Cart::instance($this->cart_instance)->content();

        return view('livewire.pos.checkout', [
            'cart_items' => $cart_items,
            'unitOptions' => $this->units()->unitOptionsForCartItems($cart_items),
        ]);
    }

    public function proceed(): void
    {
        $this->dispatch('showCheckoutModal');
    }

    public function resetCart(): void
    {
        $this->global_discount = 0;
        $this->global_tax = 0;
        $this->shipping = 0.00;
        $this->check_quantity = [];
        $this->quantity = [];
        $this->discount_type = [];
        $this->item_discount = [];
        $this->total_item_discount = 0;
        $this->total_amount = 0;
        $this->total_item_vat = 0;
        $this->item_vat = [];
        Cart::instance($this->cart_instance)->destroy();
    }

    public function productSelected($product, $unitId = null): void
    {
        $cart = Cart::instance($this->cart_instance);
        $productId = $product['id'];
        $unitInfo = $this->units()->resolveProductUnit($product, $unitId);
        $lineKey = $this->lineKey($productId, $unitInfo);

        $exists = $cart->search(function ($cartItem) use ($productId, $unitInfo) {
            if ($cartItem->id != $productId) {
                return false;
            }
            $itemUnitId = $cartItem->options->unit_id ?? null;
            $itemUnitShort = $cartItem->options->unit_short_name ?? ($cartItem->options->unit ?? null);
            if ($itemUnitId !== null && $unitInfo['unit_id'] !== null) {
                return (int) $itemUnitId === (int) $unitInfo['unit_id'];
            }
            return $itemUnitShort === ($unitInfo['unit_short_name'] ?? null);
        });

        if ((float) ($product['product_quantity'] ?? 0) === 0.0) {
            session()->flash('message', 'The requested quantity is not available in stock.');
            return;
        }

        if ($exists->isNotEmpty()) {
            $this->updateQuantity($exists->first()->rowId, $productId, 1);
        } else {
            $this->quantity[$lineKey] = 1;
            $this->discount_type[$lineKey] = 'fixed';
            $this->item_discount[$lineKey] = 0;
            $this->check_quantity[$lineKey] = $this->stockLimitFor($product, $unitInfo);

            $calc = $this->pricing()->calculate(
                $product,
                $this->cart_instance,
                1,
                0,
                'fixed',
                null,
                $unitInfo
            );

            $cart->add([
                'id' => $productId,
                'name' => $product['product_name'],
                'qty' => 1,
                'price' => $calc['price'],
                'weight' => 1,
                'options' => $this->optionsFromProduct($product, $calc, 'fixed', $unitInfo),
            ]);

            $this->setItemDiscount($lineKey, 0);
            $this->setItemVat($lineKey, $calc['product_tax']);
        }

        $current = $cart->search(fn ($cartItem) => $cartItem->id == $productId
            && (($cartItem->options->unit_id ?? null) == ($unitInfo['unit_id'] ?? null)));
        if ($current->isNotEmpty()) {
            $item = $current->first();
            $calc = $this->pricing()->calculate(
                $product,
                $this->cart_instance,
                $this->quantity[$lineKey] ?? $item->qty,
                $this->item_discount[$lineKey] ?? 0,
                $this->discount_type[$lineKey] ?? 'fixed',
                null,
                $unitInfo
            );
            $this->setItemVat($lineKey, $calc['product_tax']);
        }

        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
        $this->check_quantity[$lineKey] = $this->stockLimitFor($product, $unitInfo);
        $this->total_amount = $this->calculateTotal();
    }

    public function updateQuantity($row_id, $product_id, $increment = 0): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $product = Product::findOrFail($product_id);
        $unitInfo = $this->unitInfoForCartItem($cart_item, $product);
        $lineKey = $this->lineKey($product_id, $unitInfo);

        $currentQuantity = $this->quantity[$lineKey] ?? $cart_item->qty;
        $stockLimit = $this->check_quantity[$lineKey] ?? $this->stockLimitFor($product, $unitInfo);

        if ($stockLimit <= $currentQuantity) {
            $this->quantity[$lineKey] = $cart_item->qty;
            session()->flash('message', 'The quantity of product "' . $cart_item->name . '" has reached its stock limit of ' . $stockLimit);

            return;
        }

        if ($increment) {
            $currentQuantity += $increment;
        }

        try {
            $quantity = $this->units()->normalizeQuantity($currentQuantity, $unitInfo);
        } catch (InvalidArgumentException $e) {
            $this->quantity[$lineKey] = $cart_item->qty;
            session()->flash('message', $e->getMessage());
            return;
        }

        $this->setQuantity($lineKey, $quantity);
        $discountType = $this->discount_type[$lineKey] ?? 'fixed';
        $discount = $this->item_discount[$lineKey] ?? 0;
        $calc = $this->pricing()->calculate(
            $product,
            $this->cart_instance,
            $quantity,
            $discount,
            $discountType,
            null,
            $unitInfo
        );

        $cart->update($row_id, $quantity);
        $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType, $unitInfo),
        ]);

        $this->setItemVat($lineKey, $calc['product_tax']);
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
        $this->total_amount = $this->calculateTotal();
    }

    public function changeUnit($row_id, $product_id, $unitId): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $this->unitSwitchVersion = (int) $this->unitSwitchVersion + 1;
        $product = Product::findOrFail($product_id);
        $unitId = (int) $unitId;
        $availableUnits = collect($this->units()->availableUnits($product));
        if (!$availableUnits->contains(fn ($unit) => (int) $unit['unit_id'] === $unitId)) {
            session()->flash('message', 'Selected unit is not available for this product.');
            return;
        }

        $oldUnitInfo = $this->unitInfoForCartItem($cart_item, $product);
        if ((int) ($oldUnitInfo['unit_id'] ?? 0) === $unitId) {
            return;
        }

        $newUnitInfo = $this->units()->resolveProductUnit($product, $unitId);
        $oldKey = $this->lineKey($product_id, $oldUnitInfo);
        $newKey = $this->lineKey($product_id, $newUnitInfo);

        $oldQuantity = (float) ($this->quantity[$oldKey] ?? $cart_item->qty);

        try {
            $quantity = $this->units()->convertQuantity($oldQuantity, $oldUnitInfo, $newUnitInfo);
        } catch (InvalidArgumentException $e) {
            session()->flash('message', 'Cannot switch to ' . ($newUnitInfo['unit_short_name'] ?? 'that unit') . ': ' . $e->getMessage());
            return;
        }

        $stockLimit = $this->stockLimitFor($product, $newUnitInfo);
        if (in_array($this->cart_instance, ['sale', 'purchase_return'], true) && $quantity > $stockLimit) {
            session()->flash('message', 'The requested quantity is not available in stock.');
            return;
        }

        $other = $cart->search(function ($item, $rowId) use ($row_id, $product_id, $newUnitInfo) {
            if ($rowId === $row_id || $item->id != $product_id) {
                return false;
            }
            $itemUnitId = $item->options->unit_id ?? null;
            $itemUnitShort = $item->options->unit_short_name ?? ($item->options->unit ?? null);
            if ($itemUnitId !== null && ($newUnitInfo['unit_id'] ?? null) !== null) {
                return (int) $itemUnitId === (int) $newUnitInfo['unit_id'];
            }

            return $itemUnitShort === ($newUnitInfo['unit_short_name'] ?? null);
        });

        if ($other->isNotEmpty()) {
            session()->flash('message', 'Product exists in the cart!');
            return;
        }

        $discountType = $this->discount_type[$oldKey] ?? 'fixed';
        $discount = (float) ($this->item_discount[$oldKey] ?? 0);
        if ($discountType !== 'percentage' && $oldQuantity > 0 && $quantity > 0) {
            $discount = round(($discount * $oldQuantity) / $quantity, 4);
        }

        $calc = $this->pricing()->calculate(
            $product,
            $this->cart_instance,
            $quantity,
            $discount,
            $discountType,
            null,
            $newUnitInfo
        );

        $cart->update($row_id, [
            'qty' => $quantity,
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType, $newUnitInfo),
        ]);

        if ($oldKey !== $newKey) {
            $this->quantity[$newKey] = $quantity;
            $this->discount_type[$newKey] = $discountType;
            $this->item_discount[$newKey] = $discount;
            $this->item_vat[$newKey] = $calc['product_tax'];
            unset($this->quantity[$oldKey], $this->discount_type[$oldKey], $this->item_discount[$oldKey], $this->item_vat[$oldKey], $this->check_quantity[$oldKey]);
        } else {
            $this->quantity[$newKey] = $quantity;
            $this->item_discount[$newKey] = $discount;
            $this->item_vat[$newKey] = $calc['product_tax'];
        }

        $this->check_quantity[$newKey] = $stockLimit;
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
        $this->total_amount = $this->calculateTotal();
    }

    private function setTotalItemDiscount(): void
    {
        $this->total_item_discount = array_sum($this->item_discount);
    }

    private function setTotalItemVat(): void
    {
        $this->total_item_vat = array_sum($this->item_vat);
    }

    private function setItemVat($lineKey, $productTax): void
    {
        $this->item_vat[$lineKey] = $productTax;
    }

    private function setItemDiscount($lineKey, $productDiscount): void
    {
        $this->item_discount[$lineKey] = $productDiscount;
    }

    private function setQuantity($lineKey, $quantity): void
    {
        $this->quantity[$lineKey] = $quantity;
    }

    public function calculate($product): array
    {
        $productId = $product['id'] ?? ($product->id ?? null);
        $unitInfo = $this->units()->resolveProductUnit($product);
        $lineKey = $this->lineKey($productId, $unitInfo);
        $qty = $this->quantity[$lineKey] ?? 1;
        $discount = $this->item_discount[$lineKey] ?? 0;
        $discountType = $this->discount_type[$lineKey] ?? 'fixed';

        return $this->pricing()->calculate($product, $this->cart_instance, $qty, $discount, $discountType, null, $unitInfo);
    }

    private function optionsFromProduct(array $product, array $calc, string $discountType, array $unitInfo): array
    {
        return [
            'product_discount' => $calc['product_discount'],
            'product_discount_type' => $discountType,
            'sub_total' => $calc['sub_total'],
            'code' => $product['product_code'] ?? '',
            'stock' => $product['product_quantity'] ?? 0,
            'unit' => $unitInfo['unit_short_name'] ?? ($product['product_unit'] ?? null),
            'unit_id' => $unitInfo['unit_id'] ?? null,
            'unit_short_name' => $unitInfo['unit_short_name'] ?? ($product['product_unit'] ?? null),
            'conversion_factor' => $unitInfo['conversion_factor'] ?? 1,
            'is_base_unit' => (bool) ($unitInfo['is_base_unit'] ?? false),
            'base_quantity' => $calc['base_quantity'] ?? 1,
            'allow_decimal' => $unitInfo['allow_decimal'] ?? false,
            'product_tax' => $calc['product_tax'],
            'unit_price' => $calc['unit_price'],
            'base_price' => $calc['base_price'],
            'wholesale_min_qty' => $calc['wholesale_min_qty'] ?? null,
            'wholesale_price' => $calc['wholesale_price'] ?? null,
            'is_wholesale' => $calc['is_wholesale'],
        ];
    }

    private function optionsFromCartItem(object $cartItem, Product|array $product, array $calc, string $discountType, array $unitInfo): array
    {
        $existing = $cartItem->options;
        $productArray = is_array($product) ? $product : $product->toArray();

        return [
            'product_discount' => $calc['product_discount'],
            'product_discount_type' => $discountType,
            'sub_total' => $calc['sub_total'],
            'code' => $existing->code ?? ($productArray['product_code'] ?? ''),
            'stock' => $existing->stock ?? ($productArray['product_quantity'] ?? 0),
            'unit' => $unitInfo['unit_short_name'] ?? ($existing->unit ?? null),
            'unit_id' => $unitInfo['unit_id'] ?? ($existing->unit_id ?? null),
            'unit_short_name' => $unitInfo['unit_short_name'] ?? ($existing->unit_short_name ?? null),
            'conversion_factor' => $unitInfo['conversion_factor'] ?? 1,
            'is_base_unit' => (bool) ($unitInfo['is_base_unit'] ?? ($existing->is_base_unit ?? false)),
            'base_quantity' => $calc['base_quantity'] ?? ($existing->base_quantity ?? 0),
            'allow_decimal' => $unitInfo['allow_decimal'] ?? ($existing->allow_decimal ?? false),
            'product_tax' => $calc['product_tax'],
            'unit_price' => $calc['unit_price'],
            'base_price' => $calc['base_price'],
            'wholesale_min_qty' => $calc['wholesale_min_qty'] ?? ($existing->wholesale_min_qty ?? null),
            'wholesale_price' => $calc['wholesale_price'] ?? ($existing->wholesale_price ?? null),
            'is_wholesale' => $calc['is_wholesale'],
        ];
    }

    public function removeItem($row_id): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $product = Product::find($cart_item->id);
        $unitInfo = $product
            ? $this->unitInfoForCartItem($cart_item, $product)
            : [
                'is_base_unit' => (float) ($cart_item->options->conversion_factor ?? 1) === 1.0,
                'unit_id' => $cart_item->options->unit_id ?? null,
                'unit_short_name' => $cart_item->options->unit_short_name ?? ($cart_item->options->unit ?? null),
            ];
        $lineKey = $this->lineKey($cart_item->id, $unitInfo);

        if (isset($this->item_discount[$lineKey])) {
            $this->total_item_discount = $this->total_item_discount - $this->item_discount[$lineKey];
        }
        if (isset($this->item_vat[$lineKey])) {
            $this->total_item_vat = $this->total_item_vat - $this->item_vat[$lineKey];
        }
        $this->total_amount = $this->calculateTotal();

        unset($this->check_quantity[$lineKey]);
        unset($this->quantity[$lineKey]);
        unset($this->discount_type[$lineKey]);
        unset($this->item_discount[$lineKey]);
        unset($this->item_vat[$lineKey]);

        $cart->remove($row_id);
    }

    public function updatedGlobalTax(): void
    {
        Cart::instance($this->cart_instance)->setGlobalTax((integer) $this->global_tax);
    }

    public function updatedGlobalDiscount(): void
    {
        Cart::instance($this->cart_instance)->setGlobalDiscount((integer) $this->global_discount);
    }

    public function updatedDiscountType($value, $name): void
    {
        $this->item_discount[$name] = 0;
    }

    public function discountModalRefresh($product_id, $row_id): void
    {
        $this->updateQuantity($row_id, $product_id);
    }

    public function setProductDiscount($row_id, $product_id): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $product = Product::findOrFail($product_id);
        $unitInfo = $this->unitInfoForCartItem($cart_item, $product);
        $lineKey = $this->lineKey($product_id, $unitInfo);

        if (($this->item_discount[$lineKey] ?? 0) < 0) {
            session()->flash('discount_error_message' . $product_id, 'Discount value should not be negative!');
            return;
        }

        $discountType = $this->discount_type[$lineKey] ?? 'fixed';
        $discount = $this->item_discount[$lineKey] ?? 0;
        $calc = $this->pricing()->calculate(
            $product,
            $this->cart_instance,
            $cart_item->qty,
            $discount,
            $discountType,
            null,
            $unitInfo
        );

        $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType, $unitInfo),
        ]);

        $this->setItemVat($lineKey, $calc['product_tax']);
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
        $this->total_amount = $this->calculateTotal();

        session()->flash('discount_message' . $product_id, 'Discount added to the product!');
    }

    public function updateCartOptions($row_id, $product_id, $cart_item, $discount_amount): void
    {
        $product = Product::findOrFail($product_id);
        $unitInfo = $this->unitInfoForCartItem($cart_item, $product);
        $lineKey = $this->lineKey($product_id, $unitInfo);
        $discountType = $this->discount_type[$lineKey] ?? 'fixed';
        $discount = $this->item_discount[$lineKey] ?? 0;
        $calc = $this->pricing()->calculate($product, $this->cart_instance, $cart_item->qty, $discount, $discountType, null, $unitInfo);

        Cart::instance($this->cart_instance)->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType, $unitInfo),
        ]);
    }
}
