<?php

namespace App\Livewire\Pos;

use App\Services\Pos\PosPricingCalculator;
use Gloudemans\Shoppingcart\Facades\Cart;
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

    public function calculateTotal(): float
    {
        return (float) Cart::instance($this->cart_instance)->total() + (float) $this->shipping;
    }

    public function render(): \Illuminate\Contracts\View\View|\Illuminate\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\Foundation\Application
    {
        $cart_items = Cart::instance($this->cart_instance)->content();
        return view('livewire.pos.checkout', [
            'cart_items' => $cart_items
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

    public function productSelected($product): void
    {
        $cart = Cart::instance($this->cart_instance);
        $productId = $product['id'];

        $exists = $cart->search(function ($cartItem, $rowId) use ($productId) {
            return $cartItem->id == $productId;
        });

        if ((float) ($product['product_quantity'] ?? 0) === 0.0) {
            session()->flash('message', 'The requested quantity is not available in stock.');
            return;
        }

        if ($exists->isNotEmpty()) {
            $this->updateQuantity($exists->first()->rowId, $productId, 1);
        } else {
            $this->quantity[$productId] = 1;
            $this->discount_type[$productId] = 'fixed';
            $this->item_discount[$productId] = 0;

            $calc = $this->calculate($product);

            $cart->add([
                'id' => $productId,
                'name' => $product['product_name'],
                'qty' => 1,
                'price' => $calc['price'],
                'weight' => 1,
                'options' => $this->optionsFromProduct($product, $calc, 'fixed'),
            ]);

            $this->setItemDiscount($productId, 0);
            $this->setItemVat($productId, $calc['product_tax']);
        }

        $current = $cart->search(fn ($cartItem) => $cartItem->id == $productId)->first();
        if ($current) {
            $calc = $this->calculate($product);
            $this->setItemVat($productId, $calc['product_tax']);
        }

        $this->setTotalItemVat();
        $this->setTotalItemDiscount();

        $this->check_quantity[$productId] = $product['product_quantity'] ?? 0;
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
        $currentQuantity = $this->quantity[$product_id] ?? $cart_item->qty;
        $stockLimit = $this->check_quantity[$product_id] ?? $product->product_quantity;

        if ($stockLimit <= $currentQuantity) {
            session()->flash('message', 'The quantity of product "' . $cart_item->name . '" has reached its stock limit of ' . $stockLimit);

            return;
        }

        if ($increment) {
            $currentQuantity += $increment;
            $this->setQuantity($product_id, $currentQuantity);
        }

        $quantity = $this->quantity[$product_id] ?? $currentQuantity;
        $discountType = $this->discount_type[$product_id] ?? 'fixed';
        $discount = $this->item_discount[$product_id] ?? 0;
        $calc = $this->pricing()->calculate($product, $this->cart_instance, $quantity, $discount, $discountType);

        $cart->update($row_id, $quantity);
        $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType),
        ]);

        $this->setItemVat($product_id, $calc['product_tax']);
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

    private function setItemVat($productId, $productTax): void
    {
        $this->item_vat[$productId] = $productTax;
    }

    private function setItemDiscount($productId, $productDiscount): void
    {
        $this->item_discount[$productId] = $productDiscount;
    }

    private function setQuantity($productId, $quantity): void
    {
        $this->quantity[$productId] = $quantity;
    }

    public function calculate($product): array
    {
        $productId = $product['id'] ?? ($product->id ?? null);
        $qty = $this->quantity[$productId] ?? 1;
        $discount = $this->item_discount[$productId] ?? 0;
        $discountType = $this->discount_type[$productId] ?? 'fixed';

        return $this->pricing()->calculate($product, $this->cart_instance, $qty, $discount, $discountType);
    }

    private function optionsFromProduct(array $product, array $calc, string $discountType): array
    {
        return [
            'product_discount' => $calc['product_discount'],
            'product_discount_type' => $discountType,
            'sub_total' => $calc['sub_total'],
            'code' => $product['product_code'] ?? '',
            'stock' => $product['product_quantity'] ?? 0,
            'unit' => $product['product_unit'] ?? null,
            'product_tax' => $calc['product_tax'],
            'unit_price' => $calc['unit_price'],
            'base_price' => $calc['base_price'],
            'wholesale_min_qty' => $product['product_minimum_purchase_as_wholesale'] ?? null,
            'wholesale_price' => $product['product_wholesale_price'] ?? null,
            'is_wholesale' => $calc['is_wholesale'],
        ];
    }

    private function optionsFromCartItem(object $cartItem, Product|array $product, array $calc, string $discountType): array
    {
        $existing = $cartItem->options;
        $productArray = is_array($product) ? $product : $product->toArray();

        return [
            'product_discount' => $calc['product_discount'],
            'product_discount_type' => $discountType,
            'sub_total' => $calc['sub_total'],
            'code' => $existing->code ?? ($productArray['product_code'] ?? ''),
            'stock' => $existing->stock ?? ($productArray['product_quantity'] ?? 0),
            'unit' => $existing->unit ?? ($productArray['product_unit'] ?? null),
            'product_tax' => $calc['product_tax'],
            'unit_price' => $calc['unit_price'],
            'base_price' => $calc['base_price'],
            'wholesale_min_qty' => $productArray['product_minimum_purchase_as_wholesale'] ?? ($existing->wholesale_min_qty ?? null),
            'wholesale_price' => $productArray['product_wholesale_price'] ?? ($existing->wholesale_price ?? null),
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

        if (isset($this->item_discount[$cart_item->id])) {
            $this->total_item_discount = $this->total_item_discount - $this->item_discount[$cart_item->id];
        }
        if (isset($this->item_vat[$cart_item->id])) {
            $this->total_item_vat = $this->total_item_vat - $this->item_vat[$cart_item->id];
        }
        $this->total_amount = $this->calculateTotal();

        unset($this->check_quantity[$cart_item->id]);
        unset($this->quantity[$cart_item->id]);
        unset($this->discount_type[$cart_item->id]);
        unset($this->item_discount[$cart_item->id]);
        unset($this->item_vat[$cart_item->id]);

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
        if (($this->item_discount[$product_id] ?? 0) < 0) {
            session()->flash('discount_error_message' . $product_id, 'Discount value should not be negative!');
            return;
        }

        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $product = Product::findOrFail($product_id);
        $discountType = $this->discount_type[$product_id] ?? 'fixed';
        $discount = $this->item_discount[$product_id] ?? 0;
        $calc = $this->pricing()->calculate($product, $this->cart_instance, $cart_item->qty, $discount, $discountType);

        $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType),
        ]);

        $this->setItemVat($product_id, $calc['product_tax']);
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
        $this->total_amount = $this->calculateTotal();

        session()->flash('discount_message' . $product_id, 'Discount added to the product!');
    }

    public function updateCartOptions($row_id, $product_id, $cart_item, $discount_amount): void
    {
        $product = Product::findOrFail($product_id);
        $discountType = $this->discount_type[$product_id] ?? 'fixed';
        $calc = $this->calculate($product);

        Cart::instance($this->cart_instance)->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType),
        ]);
    }
}
