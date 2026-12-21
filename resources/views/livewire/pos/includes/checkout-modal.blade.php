<div class="modal fade" id="checkoutModal" tabindex="-1" role="dialog" aria-labelledby="checkoutModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="checkoutModalLabel">
                    <i class="bi bi-cart-check text-primary"></i> Confirm Sale
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="checkout-form" action="{{ route('app.pos.store') }}" method="POST">
                @csrf
                <div class="modal-body">
                    @if (session()->has('checkout_message'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <div class="alert-body">
                                <span>{{ session('checkout_message') }}</span>
                                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                    <span aria-hidden="true">×</span>
                                </button>
                            </div>
                        </div>
                    @endif
                    <div class="row">
                        <div class="col-lg-6">
                            <input type="hidden" value="{{ $customer_id }}" name="customer_id">
                            <input type="hidden" value="{{ $global_tax }}" name="tax_percentage">
                            <input type="hidden" value="{{ $global_discount }}" name="discount_percentage">
                            <input type="hidden" value="{{ $shipping }}" name="shipping_amount">
                            <div class="form-row">
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="paid_amount">Total Amount <span
                                                class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    {{ settings()->currency->symbol }}
                                              </span>
                                            </div>
                                            <input id="total_amount" type="text" class="form-control"
                                                   name="total_amount"

                                                   value="{{ number_format($total_amount, 2) }}" readonly required>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="form-group">
                                        <label for="paid_amount">Received Amount <span
                                                class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    {{ settings()->currency->symbol }}
                                              </span>
                                            </div>
                                            <input id="paid_amount" type="text" class="form-control" name="paid_amount"
                                                   onchange="validatePaidAmount();"
                                                   value="0.00" required>
                                        </div>
                                        <small id="paidAmountError" class="text-danger"></small>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-lg-12">
                                    <div class="form-group">
                                        <label id="due" for="change_amount">Change:</label><br>
                                        <strong>{{ settings()->currency->symbol }}<span
                                                id="change_amount">0.00</span></strong>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="payment_method">Payment Method <span class="text-danger">*</span></label>
                                <select class="form-control" name="payment_method" id="payment_method" required>
                                    <option value="Cash">Cash</option>
                                    <option value="GCash">GCash</option>
                                    <option value="Store Credit">Store Credit</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="note">Note (If Needed)</label>
                                <textarea name="note" id="note" rows="5" class="form-control"></textarea>
                            </div>
                        </div>
                        <div class="col-lg-6">
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <tr>
                                        <th>Total Products</th>
                                        <td>
                                                <span class="badge badge-success">
                                                    {{ Cart::instance($cart_instance)->count() }}
                                                </span>
                                        </td>
                                    </tr>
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
                                            <td>
                                                (-) {{ format_currency(Cart::instance($cart_instance)->discount()) }}</td>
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
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-md btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" formaction="{{ route('app.pos.hold') }}" formnovalidate class="btn btn-md btn-warning">Hold Sale</button>
                    <button type="button" id="confirm-sale" class="btn btn-md btn-primary"><i class="bi bi-check"></i>
                        Confirm Sale
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('page_scripts')
    <script src="{{ asset('js/jquery-mask-money.js') }}"></script>

    <script>
        $(document).ready(function () {
            $('#paid_amount').maskMoney({
                prefix: '{{ settings()->currency->symbol }}',
                thousands: '{{ settings()->currency->thousand_separator }}',
                decimal: '{{ settings()->currency->decimal_separator }}',
            });

            $('#payment_method').on('change', function() {
                if($(this).val() == 'Store Credit') {
                    const errorMessage = document.getElementById('paidAmountError');
                    errorMessage.textContent = ''
                    $('#paid_amount').val(0).attr('readonly', true).addClass('disabled');
                    $('#due').text('Due Amount:');
                } else {
                    $('#paid_amount').removeAttr('readonly').removeClass('disabled').trigger('change');
                    $('#due').text('Change:');
                }
                calculateChange();
            });

            $('#checkout-form').on('keydown', function (event) {
                if (event.key === 'Enter' && event.target.tagName !== 'TEXTAREA') {
                    event.preventDefault();
                    calculateChange()
                }
            });
            $('#confirm-sale').on('click', function () {
                if(!validatePaidAmount()) return;

                var paid_amount = $('#paid_amount').maskMoney('unmasked')[0];
                $('#paid_amount').val(paid_amount);

                $('#checkout-form').submit();

                @if(settings()->pos_redirect_route == 'sale_invoice' || settings()->pos_redirect_route == 'sale_invoice_full')
                setTimeout(function () {
                    window.location.reload();
                }, 3000);
                @endif
            });
        });
    </script>
    <script>
        function validatePaidAmount() {
            const totalAmount = parseFloat(document.getElementById('total_amount').value.replace(/,/g, ''));
            const paidAmount = parseFloat($('#paid_amount').maskMoney('unmasked')[0]);
            const errorMessage = document.getElementById('paidAmountError');

            if ($('#payment_method').val() == 'Store Credit') {
                errorMessage.textContent = '';
                calculateChange();
                return true;
            }

            if (paidAmount < totalAmount) {
                errorMessage.textContent = 'The received amount must be greater than or equal to the total amount.';
                document.getElementById('paid_amount').value = '';
                document.getElementById('change_amount').textContent = '0.00';
                return false;
            } else {
                errorMessage.textContent = '';
                calculateChange();
                return true;
            }
        }

        function calculateChange() {
            const paidAmount = parseFloat($('#paid_amount').maskMoney('unmasked')[0]);
            document.getElementById('change_amount').textContent =
                (paidAmount - parseFloat(document.getElementById('total_amount').value)).toFixed(2);
        }

    </script>

@endpush

