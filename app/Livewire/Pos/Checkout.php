<?php

namespace App\Livewire\Pos;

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

    public function calculateTotal(): float
    {
        return (float)Cart::instance($this->cart_instance)->total() + (float)$this->shipping;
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
//        if ($this->customer_id != null) {
        $this->dispatch('showCheckoutModal');
//        } else {
//            session()->flash('message', 'Please Select Customer!');
//        }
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

        $exists = $cart->search(function ($cartItem, $rowId) use ($product) {
            return $cartItem->id == $product['id'];
        });

        if ($product['product_quantity'] === 0) {
            session()->flash('message', 'The requested quantity is not available in stock.');
            return;
        }

        $product_tax = $this->calculate($product)['product_tax'];
        $unit_price = $this->calculate($product)['unit_price'];
        $price = $this->calculate($product)['price'];

        if ($exists->isNotEmpty()) {
//            $cart_item = $cart->get($exists->first()->rowId);
            $this->updateQuantity($exists->first()->rowId, $product['id'], 1);
//
//            $cart->update($exists->first()->rowId, [
//                'qty' => $this->quantity[$product['id']],
//                'price' => $this->calculate($product)['price'],
//                'weight' => 1,
//                'options' => [
//                    'product_discount' => $cart_item->options->product_discount,
//                    'product_discount_type' => $cart_item->options->product_discount_type,
//                    'sub_total' => $this->calculate($product)['sub_total'],
//                    'code' => $product['product_code'],
//                    'stock' => $product['product_quantity'],
//                    'unit' => $product['product_unit'],
//                    'product_tax' => $product_tax,
//                    'unit_price' => $unit_price,
//                    'wholesale_min_qty' => $product['product_minimum_purchase_as_wholesale'],
//                    'wholesale_price' => $product['product_wholesale_price']
//                ]
//            ]);
        } else {
            $cart->add([
                'id' => $product['id'],
                'name' => $product['product_name'],
                'qty' => 1,
                'price' => $price,
                'weight' => 1,
                'options' => [
                    'product_discount' => 0.00,
                    'product_discount_type' => 'fixed',
                    'sub_total' => $this->calculate($product)['sub_total'],
                    'code' => $product['product_code'],
                    'stock' => $product['product_quantity'],
                    'unit' => $product['product_unit'],
                    'product_tax' => $product_tax,
                    'unit_price' => $unit_price,
                    'base_price' => $this->calculate($product)['base_price'],
                    'wholesale_min_qty' => $product['product_minimum_purchase_as_wholesale'],
                    'wholesale_price' => $product['product_wholesale_price']
                ]
            ]);

            $this->quantity[$product['id']] = 1;
            $this->discount_type[$product['id']] = 'fixed';
            $this->setItemDiscount($product['id'], 0);
        }


        $this->setItemVat($product['id'], $product_tax);
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();

        $this->check_quantity[$product['id']] = $product['product_quantity'];
        $this->total_amount = $this->calculateTotal();
    }

    public function updateQuantity($row_id, $product_id, $increment = 0)
    {
        $cart_item = Cart::instance($this->cart_instance)->get($row_id);
        $product = Product::findOrFail($product_id);

        if ($this->check_quantity[$product_id] <= $this->quantity[$product_id]) {
            session()->flash('message', 'The quantity of product "' . $cart_item->name . '" has reached its stock limit of ' . $this->check_quantity[$product_id]);

            return;
        }

        if ($increment) {
            $this->setQuantity($product_id, $this->quantity[$product_id] + $increment);
        }

        Cart::instance($this->cart_instance)->update($row_id, $this->quantity[$product_id]);

        $product_tax = $this->calculate($product)['product_tax'];

        Cart::instance($this->cart_instance)->update($row_id, [
            'price' => $this->calculate($product)['price'] - $cart_item->options->product_discount,
            'options' => [
                'sub_total' => $this->calculate($product)['price'],
                'code' => $cart_item->options->code,
                'stock' => $cart_item->options->stock,
                'unit' => $cart_item->options->unit,
                'product_tax' => $product_tax,
                'unit_price' => $this->calculate($product)['unit_price'],
                'base_price' => $this->calculate($product)['base_price'],
                'product_discount' => $cart_item->options->product_discount,
                'product_discount_type' => $cart_item->options->product_discount_type,
                'wholesale_min_qty' => $product['product_minimum_purchase_as_wholesale'],
                'wholesale_price' => $product['product_wholesale_price']
            ]
        ]);
        $this->setItemVat($product['id'], $product_tax);
        $this->setTotalItemVat();
        $this->setTotalItemDiscount();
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
        $qty = $this->quantity[$product['id']] ?? 1;
        $item_discount = $this->item_discount[$product['id']] ?? 0;
        $price = $product['product_price'] - $item_discount;
        $base_price = $product['product_price'];

        if ($qty >= $product['product_minimum_purchase_as_wholesale']) {
            $price = $product['product_wholesale_price'] - $item_discount;
        }

        $product_tax = $price * ($product['product_order_tax'] / 100);
        if ($product['product_tax_type'] == 1) { // exlusive tax
            $unit_price = $price; // unit price without exclusive tax
            $price = $price + $product_tax;
            $base_price = $base_price + ($base_price * ($product['product_order_tax'] / 100));
        } elseif ($product['product_tax_type'] == 2) { // inclusive tax
            $unit_price = $price - $product_tax; // unit price without inclusive tax
        } else {
            $unit_price = $product['product_price'];
            $product_tax = 0.00;
        }

        return [
            'price' => $price,
            'unit_price' => $unit_price,
            'product_tax' => $product_tax * $qty,
            'sub_total' => $price * $qty,
            'base_price' => $base_price
        ];
    }

    public function removeItem($row_id): void
    {
        $cart = Cart::instance($this->cart_instance);
        $cart_item = $cart->get($row_id);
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
        Cart::instance($this->cart_instance)->setGlobalTax((integer)$this->global_tax);
    }

    public function updatedGlobalDiscount(): void
    {
        Cart::instance($this->cart_instance)->setGlobalDiscount((integer)$this->global_discount);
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
        if ($this->item_discount[$product_id] < 0) {
            session()->flash('discount_error_message' . $product_id, 'Discount value should not be negative!');
            return;
        }

        $cart_item = Cart::instance($this->cart_instance)->get($row_id);

        if ($this->discount_type[$product_id] == 'fixed') {
            Cart::instance($this->cart_instance)
                ->update($row_id, [
                    'price' => ($cart_item->price + $cart_item->options->product_discount) - $this->item_discount[$product_id]
                ]);

            $discount_amount = $this->item_discount[$product_id];

            $this->updateCartOptions($row_id, $product_id, $cart_item, $discount_amount);
        } elseif ($this->discount_type[$product_id] == 'percentage') {
            $discount_amount = ($cart_item->price + $cart_item->options->product_discount) * ($this->item_discount[$product_id] / 100);

            Cart::instance($this->cart_instance)
                ->update($row_id, [
                    'price' => ($cart_item->price + $cart_item->options->product_discount) - $discount_amount
                ]);

            $this->updateCartOptions($row_id, $product_id, $cart_item, $discount_amount);
        }

        session()->flash('discount_message' . $product_id, 'Discount added to the product!');
    }

    public function updateCartOptions($row_id, $product_id, $cart_item, $discount_amount): void
    {
        $product = Product::findOrFail($product_id);

        Cart::instance($this->cart_instance)->update($row_id,
            [
                'options' => [
                    'sub_total' => $cart_item->price * $cart_item->qty,
                    'code' => $cart_item->options->code,
                    'stock' => $cart_item->options->stock,
                    'unit' => $cart_item->options->unit,
                    'product_tax' => $cart_item->options->product_tax,
                    'unit_price' => $cart_item->options->unit_price,
                    'base_price' => $cart_item->options->base_price,
                    'product_discount' => $discount_amount,
                    'product_discount_type' => $this->discount_type[$product_id],
                    'wholesale_min_qty' => $product['product_minimum_purchase_as_wholesale'],
                ]
            ]
        );
    }
}
