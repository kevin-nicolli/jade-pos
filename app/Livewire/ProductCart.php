<?php

namespace App\Livewire;

use App\Services\Pos\PosPricingCalculator;
use Gloudemans\Shoppingcart\Facades\Cart;
use Livewire\Component;
use Modules\Product\Entities\Product;

class ProductCart extends Component
{
    public $listeners = ['productSelected', 'discountModalRefresh'];

    public $cart_instance;
    public $global_discount;
    public $global_tax;
    public $shipping;
    public $quantity;
    public $check_quantity;
    public $discount_type;
    public $item_discount;
    public $total_item_discount;
    public $unit_price;
    public $data;

    private $product;
    public $item_vat;
    public $total_item_vat;

    public function mount($cartInstance, $data = null): void
    {
        $this->cart_instance = $cartInstance;

        if ($data) {
            $this->data = $data;

            $this->global_discount = $data->discount_percentage;
            $this->global_tax = $data->tax_percentage;
            $this->shipping = $data->shipping_amount;

            $this->updatedGlobalTax();
            $this->updatedGlobalDiscount();

            $cart_items = Cart::instance($this->cart_instance)->content();

            foreach ($cart_items as $cart_item) {
                $id = $cart_item->id;
                $this->check_quantity[$id] = $cart_item->options->stock ?? 0;
                $this->quantity[$id] = $cart_item->qty;
                $this->unit_price[$id] = $cart_item->price;
                $this->discount_type[$id] = $cart_item->options->product_discount_type ?? 'fixed';

                $lineDiscount = (float) ($cart_item->options->product_discount ?? 0);
                $perUnitDiscount = $cart_item->qty > 0 ? $lineDiscount / $cart_item->qty : 0;
                if ($this->discount_type[$id] === 'percentage') {
                    $product = Product::find($id);
                    $basePrice = $product
                        ? (in_array($this->cart_instance, ['purchase', 'purchase_return'], true) ? (float) $product->product_cost : (float) $product->product_price)
                        : (float) $cart_item->price;
                    $this->item_discount[$id] = $basePrice > 0 ? round(($perUnitDiscount / $basePrice) * 100, 2) : 0;
                } else {
                    $this->item_discount[$id] = $perUnitDiscount;
                }

                $this->updateCartOptions($cart_item->rowId, $id, $cart_item, $lineDiscount);
            }

            $this->setTotalItemVat();
            $this->setTotalItemDiscount();
        } else {
            $this->global_discount = 0;
            $this->global_tax = 0;
            $this->shipping = 0.00;
            $this->check_quantity = [];
            $this->quantity = [];
            $this->unit_price = [];
            $this->discount_type = [];
            $this->item_discount = [];
            $this->total_item_discount = 0;
            $this->total_item_vat = 0;
            $this->item_vat = [];
        }
    }

    private function pricing(): PosPricingCalculator
    {
        return app(PosPricingCalculator::class);
    }

    public function render()
    {
        $cart_items = Cart::instance($this->cart_instance)->content();

        return view('livewire.product-cart', [
            'cart_items' => $cart_items
        ]);
    }

    public function productSelected($product): void
    {
        $cart = Cart::instance($this->cart_instance);
        $productId = $product['id'];

        $exists = $cart->search(function ($cartItem, $rowId) use ($productId) {
            return $cartItem->id == $productId;
        });

        if ($exists->isNotEmpty()) {
            session()->flash('message', 'Product exists in the cart!');
            return;
        }

        $this->product = $product;

        $this->check_quantity[$productId] = $product['product_quantity'] ?? 0;
        $this->quantity[$productId] = 1;
        $this->discount_type[$productId] = 'fixed';
        $this->item_discount[$productId] = 0;
        $this->unit_price[$productId] = in_array($this->cart_instance, ['purchase', 'purchase_return'], true)
            ? ($product['product_cost'] ?? 0)
            : ($product['product_price'] ?? 0);

        $calc = $this->calculate($product);

        $cart->add([
            'id' => $productId,
            'name' => $product['product_name'],
            'qty' => 1,
            'price' => $calc['price'],
            'weight' => 1,
            'options' => $this->optionsFromProduct($product, $calc, 'fixed'),
        ]);

        $this->setItemVat($productId, $calc['product_tax']);
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
        $this->total_amount = $this->calculateTotal();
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

    public function calculateTotal(): float
    {
        return (float) Cart::instance($this->cart_instance)->total() + (float) $this->shipping;
    }

    public function updatedGlobalTax(): void
    {
        Cart::instance($this->cart_instance)->setGlobalTax((integer) $this->global_tax);
    }

    public function updatedGlobalDiscount(): void
    {
        Cart::instance($this->cart_instance)->setGlobalDiscount((integer) $this->global_discount);
    }

    public function updateQuantity($row_id, $product_id): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $product = Product::findOrFail($product_id);
        $stockLimit = $this->check_quantity[$product_id] ?? $product->product_quantity;
        $quantity = $this->quantity[$product_id] ?? $cart_item->qty;

        if ($this->cart_instance == 'sale' || $this->cart_instance == 'purchase_return') {
            if ($stockLimit < $quantity) {
                session()->flash('message', 'The requested quantity is not available in stock.');
                return;
            }
        }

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

    public function updatePrice($row_id, $product_id): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
        if (!$cart_item) {
            return;
        }

        $product = Product::findOrFail($product_id);
        $discountType = $this->discount_type[$product_id] ?? 'fixed';
        $discount = $this->item_discount[$product_id] ?? 0;
        $newPrice = $this->unit_price[$product_id] ?? $product->product_price;
        $calc = $this->pricing()->calculate($product, $this->cart_instance, $cart_item->qty, $discount, $discountType, $newPrice);

        $cart->update($row_id, [
            'price' => $calc['price'],
            'options' => $this->optionsFromCartItem($cart_item, $product, $calc, $discountType),
        ]);

        $this->setItemVat($product_id, $calc['product_tax']);
        $this->setTotalItemVat();
        $this->total_amount = $this->calculateTotal();
    }

    public function calculate($product, $new_price = null): array
    {
        $productId = $product['id'] ?? ($product->id ?? null);
        $qty = $this->quantity[$productId] ?? 1;
        $discount = $this->item_discount[$productId] ?? 0;
        $discountType = $this->discount_type[$productId] ?? 'fixed';

        if ($new_price === null || $new_price === '') {
            $basePrice = in_array($this->cart_instance, ['purchase', 'purchase_return'], true)
                ? ($product['product_cost'] ?? 0)
                : ($product['product_price'] ?? 0);
            $this->unit_price[$productId] = $basePrice;
        }

        return $this->pricing()->calculate($product, $this->cart_instance, $qty, $discount, $discountType, $new_price);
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
