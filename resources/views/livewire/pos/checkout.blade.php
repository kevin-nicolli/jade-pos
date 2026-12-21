<div>
    <div class="card border-0 shadow-sm">
        <div class="card-body">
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

                <div class="form-group">
                    <label for="customer_id">Customer</label>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <a href="{{ route('customers.create') }}" class="btn btn-md btn-primary">
                                <i class="bi bi-person-plus"></i>
                            </a>
                        </div>
                        <select wire:model.live="customer_id" id="customer_id" class="form-control">
                            <option value="0" selected>Select Customer</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}">{{ $customer->customer_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                        <tr class="text-center">
                            <th class="align-middle">Product</th>
                            <th class="align-middle">Price</th>
                            <th class="align-middle">Quantity</th>
                            <th class="align-middle">Unit</th>
                            <th class="align-middle">Action</th>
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
                                        <span class="badge badge-primary">
                                        {{ $cart_item->options->code }}
                                    </span>
                                        @include('livewire.includes.product-cart-modal')
                                    </td>

                                    <td class="align-middle">
                                        @if(($cart_item->options->wholesale_min_qty && $cart_item->qty >= $cart_item->options->wholesale_min_qty) || $cart_item->options->product_discount)
                                            <span style="text-decoration: line-through;">
                                                {{ format_currency($cart_item->options->base_price) }}
                                            </span>
                                        @endif
                                        @if($cart_item->options->wholesale_min_qty && $cart_item->qty >= $cart_item->options->wholesale_min_qty)
                                            <span>{{ format_currency($cart_item->price) }}</span>
                                            <span class="badge badge-pill badge-success">Wholesale Price</span>
                                        @else
                                            {{ format_currency($cart_item->price) }}
                                        @endif
                                        @if($cart_item->options->product_discount)
                                            <span class="badge badge-pill badge-info">Discounted Price</span>
                                        @endif
                                    </td>

                                    <td class="align-middle" style="width: 130px;">
                                        @include('livewire.includes.product-cart-quantity')
                                    </td>

                                    <td class="align-middle">
                                        {{ ucfirst($cart_item->options->unit) }}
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

            <div class="row">
                <div class="col-md-12">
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
                                <td>{{ format_currency(Cart::instance($cart_instance)->subtotal())}}</td>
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
                            <tr class="text-primary">
                                <th>GRAND TOTAL</th>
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

            <div class="form-row">
                @if(settings()->enable_order_tax)
                    <div class="col-lg-4">
                        <div class="form-group">
                            <label for="tax_percentage">Checkout VAT (%)</label>
                            <input wire:model.blur="global_tax" type="number" class="form-control" min="0" max="100"
                                   value="{{ $global_tax }}" required>
                        </div>
                    </div>
                @endif
                @if(settings()->enable_order_discount)
                    <div class="col-lg-4">
                        <div class="form-group">
                            <label for="discount_percentage">Checkout Discount (%)</label>
                            <input wire:model.blur="global_percentage" type="number" class="form-control" min="0"
                                   max="100"
                                   value="{{ $global_discount }}" required>
                        </div>
                    </div>
                @endif
                @if(settings()->enable_shipping)
                    <div class="col-lg-4">
                        <div class="form-group">
                            <label for="shipping_amount">Shipping</label>
                            <input wire:model.blur="shipping" type="number" class="form-control" min="0" value="0"
                                   required
                                   step="0.01">
                        </div>
                    </div>
                @endif
            </div>

            <div class="form-group d-flex justify-content-center flex-wrap mb-0">
                <button wire:click="resetCart" type="button" class="btn btn-md btn-pill btn-danger mr-3"><i
                        class="bi bi-x"></i> Reset
                </button>
                <button wire:loading.attr="disabled" wire:click="proceed" type="button"
                        class="btn btn-md btn-pill btn-primary" {{  $total_amount == 0 ? 'disabled' : '' }}><i
                        class="bi bi-check"></i> Proceed
                </button>
            </div>
        </div>
    </div>

    {{--Checkout Modal--}}
    @include('livewire.pos.includes.checkout-modal')

</div>

