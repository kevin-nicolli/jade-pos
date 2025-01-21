<div>
    <div>
        @if (session()->has('message'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <div class="alert-body">
                    <span>{{ session('message') }}</span>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
            </div>
        @endif
        <div class="table-responsive position-relative">
            <div wire:loading.flex class="col-12 position-absolute justify-content-center align-items-center"
                 style="top:0;right:0;left:0;bottom:0;background-color: rgba(255,255,255,0.5);z-index: 99;">
                <div class="spinner-border text-primary" role="status">
                    <span class="sr-only">Loading...</span>
                </div>
            </div>
            <table class="table table-bordered">
                <thead class="thead-dark">
                <tr>
                    <th class="align-middle">Product</th>
                    <th class="align-middle text-center">Net Unit Price</th>
                    <th class="align-middle text-center">Stock</th>
                    <th class="align-middle text-center">Quantity</th>
                    <th class="align-middle text-center">Discount</th>
                    <th class="align-middle text-center">Tax</th>
                    <th class="align-middle text-center">Sub Total</th>
                    <th class="align-middle text-center">Action</th>
                </tr>
                </thead>
                <tbody>
                <?php
                $total_item_tax = 0;
                $total_item_discount = 0;
                $gross_sub_total = 0;
                ?>
                @if($cart_items->isNotEmpty())
                    @foreach($cart_items as $cart_item)
                            <?php
                            $total_item_tax += $cart_item->options->product_tax;
                            $total_item_discount += $cart_item->options->product_discount;
                            $gross_sub_total += $cart_item->options->unit_price * $cart_item->qty;
                            ?>
                        <tr>
                            <td class="align-middle">
                                {{ $cart_item->name }} <br>
                                <span class="badge badge-success">
                                        {{ $cart_item->options->code }}
                                    </span>
                                @include('livewire.includes.product-cart-modal')
                            </td>

                            <td x-data="{ open{{ $cart_item->id }}: false }" class="align-middle text-center">
                                    <span x-show="!open{{ $cart_item->id }}"
                                          @click="open{{ $cart_item->id }} = !open{{ $cart_item->id }}">
                                        @if(($cart_instance == 'sale' || $cart_instance == 'sale_return') &&
                                        $cart_item->qty >= $cart_item->options->wholesale_min_qty || $cart_item->options->product_discount)
                                            <span style="text-decoration: line-through;">
                                                {{ format_currency($cart_item->options->base_price) }}
                                            </span>
                                        @endif
                                        @if(($cart_instance == 'sale' || $cart_instance == 'sale_return') && $cart_item->qty >= $cart_item->options->wholesale_min_qty)
                                            <span>{{ format_currency($cart_item->price) }}</span>
                                            <span class="badge badge-pill badge-success">Wholesale Price</span>
                                        @else
                                            {{ format_currency($cart_item->price) }}
                                        @endif
                                        @if($cart_item->options->product_discount)
                                            <span class="badge badge-pill badge-info">Discounted Price</span>
                                        @endif
                                    </span>

                                <div x-show="open{{ $cart_item->id }}">
                                    @include('livewire.includes.product-cart-price')
                                </div>
                            </td>

                            <td class="align-middle text-center text-center">
                                <span
                                    class="badge badge-info">{{ $cart_item->options->stock . ' ' . $cart_item->options->unit }}</span>
                            </td>

                            <td class="align-middle text-center">
                                @include('livewire.includes.product-cart-quantity')
                            </td>

                            <td class="align-middle text-center">
                                {{ format_currency($cart_item->options->product_discount) }}
                            </td>

                            <td class="align-middle text-center">
                                {{ format_currency($cart_item->options->product_tax) }}
                                {{--                                    <span class="badge badge-info badge-pill">{{$cart_item->product_tax_type}}</span>--}}
                            </td>

                            <td class="align-middle text-center">
                                {{ format_currency($cart_item->options->sub_total) }}
                            </td>

                            <td class="align-middle text-center">
                                <a href="#" wire:click.prevent="removeItem('{{ $cart_item->rowId }}')">
                                    <i class="bi bi-x-circle font-2xl text-danger"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                @else
                    <tr>
                        <td colspan="8" class="text-center">
                        <span class="text-danger">
                            Please search & select products!
                        </span>
                        </td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
    </div>

    <div class="row justify-content-md-end">
        <div class="col-md-4">
            <div class="table-responsive">
                <table class="table table-striped">
                    <tr>
                        <th>Gross Amount</th>
                        <td>{{format_currency($gross_sub_total)}}</td>
                    </tr>

                    @if($total_item_tax)
                        <tr>
                            <th>VAT ({{ config('cart.product_tax') }}%)</th>
                            <td>(+) {{ format_currency($total_item_tax) }}</td>
                        </tr>
                    @endif

                    @if($total_item_discount)
                        <tr>
                            <th>Discount</th>
                            <td>(-) {{ format_currency($total_item_discount) }}</td>
                        </tr>
                    @endif
                    <tr>
                        <th>Net Amount</th>
                        <td>{{ format_currency(Cart::instance($cart_instance)->subtotal()) }}</td>
                    </tr>
                    @if(settings()->enable_order_tax)
                        <tr>
                            <th>Checkout VAT ({{ $global_tax }}%)</th>
                            <td>(+) {{ format_currency(Cart::instance($cart_instance)->tax()) }}</td>
                        </tr>
                    @endif
                    @if(settings()->enable_order_discount)
                        <tr>
                            <th>Checkout Discount ({{ $global_discount }}%)</th>
                            <td>(-) {{ format_currency(Cart::instance($cart_instance)->discount()) }}</td>
                        </tr>
                    @endif
                    @if(settings()->enable_shipping)
                        <tr>
                            <th>Shipping</th>
                            <input type="hidden" value="{{ $shipping }}" name="shipping_amount">
                            <td>(+) {{ format_currency($shipping) }}</td>
                        </tr>
                    @endif

                    <tr>
                        <th>Grand Total</th>
                        @php
                            $total_with_shipping = Cart::instance($cart_instance)->total() + (float) $shipping
                        @endphp
                        <th>
                            (=) {{ format_currency($total_with_shipping) }}
                        </th>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <input type="hidden" name="total_amount" value="{{ $total_with_shipping }}">

    <div class="form-row">
        @if(settings()->enable_order_tax)
            <div class="col-lg-4">
                <div class="form-group">
                    <label for="tax_percentage">Checkout VAT (%)</label>
                    <input wire:model.blur="global_tax" type="number" class="form-control" min="0" max="100"
                           value="{{ $global_tax }}" name="tax_percentage" required>
                </div>
            </div>
        @endif
        @if(settings()->enable_order_discount)
            <div class="col-lg-4">
                <div class="form-group">
                    <label for="discount_percentage">Checkout Discount (%)</label>
                    <input wire:model.blur="global_discount" type="number" class="form-control" min="0"
                           max="100"
                           value="{{ $global_discount }}" name="discount_percentage" required>
                </div>
            </div>
        @endif
        @if(settings()->enable_shipping)
            <div class="col-lg-4">
                <div class="form-group">
                    <label for="shipping_amount">Shipping</label>
                    <input wire:model.blur="shipping" type="number" name="shipping_amount" class="form-control" min="0"
                           value="0"
                           required
                           step="0.01">
                </div>
            </div>
        @endif
    </div>
</div>
