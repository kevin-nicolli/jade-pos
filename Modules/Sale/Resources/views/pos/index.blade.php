@extends('layouts.app')

@section('title', 'POS')

@push('page_css')
    {{--    <link rel="stylesheet" href="{{ mix('css/sale.css') }}" crossorigin="anonymous">--}}

@endpush

@section('third_party_stylesheets')

@endsection

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">POS</li>
    </ol>
    <a href="{{ route('app.pos.held') }}" class="btn btn-sm btn-secondary">Held Sales</a>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                @include('utils.alerts')
            </div>
            <div class="col-lg-7">
                <livewire:search-product/>
                <livewire:pos.product-list :categories="$product_categories"/>
            </div>
            <div class="col-lg-5">
                <livewire:pos.checkout :cart-instance="'sale'" :customers="$customers"/>
            </div>
        </div>
    </div>
@endsection

@push('page_scripts')
    {{--    <script src="{{ asset('js/jquery-mask-money.js') }}"></script>--}}
    <script src="{{ asset('js/onscan.js') }}"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/3.3.4/jquery.inputmask.bundle.min.js"></script>



    <script>
        $('body').on('click', function (e) {
            $('#search-overlay, #search-results').remove();
        });


        // Enable scan events for the entire document
        // onScan.attachTo(document);
        // Register event listener
        // Initialize with options
        onScan.attachTo(document, {
            suffixKeyCodes: [13], // enter-key expected at the end of a scan
            reactToPaste: true, // Compatibility to built-in scanners in paste-mode (as opposed to keyboard-mode)
            reactToKeyDown : false,
            ignoreIfFocusOn: ['input'],
            captureEvents: false,
            onScan: function (sCode, iQty) { // Alternative to document.addEventListener('scan')
                scanning(sCode)
            },
            onKeyDetect: function (iKeyCode, oEvent) { // output all potentially relevant key events - great for debugging!
                if(oEvent.target.nodeName !== 'INPUT') {
                    $('#product-search').focus().trigger('keydown');
                }
            },
        });


        let lastEventTime = 0;
        function scanning(sCode) {

            let currentTime = Date.now();
            if (!(currentTime - lastEventTime > 50)) {
                return true;
            }

            $('#product-search').val(sCode);

            // $('#product-search').trigger('keydown').trigger('input')
            // $('#product-search').focus();

            // // clear search if there is no result
            // let noResults = $('#search-not-found > div > div').text();
            // if (noResults.includes('No Product')) {
            //     $('#product-search').val('');
            //     // $('#search-overlay, #search-not-found').remove();
            // }
            //
            //
            // // clear search if product is different
            // $('#barcode-scanned').val($('#product-search').val());
            // if ($('#barcode-scanned').val() != '' &&
            //     $('#product-search').val() != $('#barcode-scanned').val()) {
            //     $('#product-search').val('');
            //     // $('#search-overlay, #search-results').remove();
            // }

            function waitForElement(selector, timeout = 10000) {
                return new Promise((resolve, reject) => {
                    const startTime = Date.now();

                    function checkElement() {
                        const element = document.querySelector(selector);
                        if (element) {
                            resolve(element);
                        } else if (Date.now() - startTime >= timeout) {
                            reject(new Error(`Timeout: Element '${selector}' not found within ${timeout}ms`));
                        } else {
                            requestAnimationFrame(checkElement);
                        }
                    }

                    checkElement();
                });
            }

            async function performActions() {
                try {
                    let prodLink = await waitForElement('.product-link');

                    prodLink.click();

                } catch (error) {
                    console.error(error.message);
                }

                // isAlreadyClicked = false;
                // $('#search-overlay, #search-results').remove();
            }

            performActions();

        }

        {{--Inputmask.extendAliases({--}}
        {{--    pesos: {--}}
        {{--        prefix: "{{ settings()->currency->symbol }} ",--}}
        {{--        groupSeparator: ".",--}}
        {{--        alias: "numeric",--}}
        {{--        placeholder: "0",--}}
        {{--        autoGroup: true,--}}
        {{--        digits: 2,--}}
        {{--        digitsOptional: false,--}}
        {{--        clearMaskOnLostFocus: false--}}
        {{--    }--}}
        {{--});--}}

        $(document).ready(function () {
            window.addEventListener('showCheckoutModal', event => {
                $('#checkoutModal').modal('show');

                {{--$('#paid_amount').maskMoney({--}}
                {{--    prefix: '{{ settings()->currency->symbol }}',--}}
                {{--    thousands: '{{ settings()->currency->thousand_separator }}',--}}
                {{--    decimal: '{{ settings()->currency->decimal_separator }}',--}}
                {{--    allowZero: true,--}}
                {{--});--}}

                // $('#total_amount').on('keydown', function(e) {
                //     e.preventDefault();
                // });


                                {{--$('#total_amount').maskMoney({--}}
                                {{--    prefix: '{{ settings()->currency->symbol }}',--}}
                                {{--    thousands: '{{ settings()->currency->thousand_separator }}',--}}
                                {{--    decimal: '{{ settings()->currency->decimal_separator }}',--}}
                                {{--    allowZero: true,--}}
                                {{--});--}}

                // $('#paid_amount').maskMoney('mask');
                // $('#total_amount').maskMoney('mask');
                //
                // $('#checkout-form').submit(function () {
                //     var paid_amount = $('#paid_amount').maskMoney('unmasked')[0];
                //     $('#paid_amount').val(paid_amount);
                //     var total_amount = $('#total_amount').maskMoney('unmasked')[0];
                //     $('#total_amount').val(total_amount);
                // });
            });
        });
    </script>

@endpush
