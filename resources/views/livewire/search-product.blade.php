<div class="position-relative">
    <div class="card mb-0 border-0 shadow-sm">
        <div class="card-body">
            <div class="form-group mb-0">
                <div class="input-group">
                    <div class="input-group-prepend">
                        <div class="input-group-text">
                            <i class="bi bi-search text-primary"></i>
                        </div>
                    </div>
                    <input wire:keydown.escape="resetQuery" id="product-search" wire:model.live.debounce.500ms="query"
                           type="text" class="form-control" placeholder="Type product name or code...." autofocus
                           autocomplete="off">
                </div>
            </div>
        </div>
    </div>

    <div wire:loading class="card position-absolute mt-1 border-0" style="z-index: 1;left: 0;right: 0;">
        <div class="card-body shadow">
            <div class="d-flex justify-content-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="sr-only">Loading...</span>
                </div>
            </div>
        </div>
    </div>

    @if(!empty($query))
        <div wire:click="resetQuery" id="search-overlay" class="position-fixed w-100 h-100"
             style="left: 0; top: 0; right: 0; bottom: 0;z-index: 1;"></div>
        @if($search_results->isNotEmpty())
            <div id="search-results" class="card position-absolute mt-1" style="z-index: 2;left: 0;right: 0;border: 0;">
                <div class="card-body shadow">
                    <ul class="list-group list-group-flush">
                        @foreach($search_results as $result)
                            <a wire:click="resetQuery" wire:click.prevent="selectProduct({{ $result }})" href="#"
                               class="product-link text-decoration-none">
                                <li class="list-group-item list-group-item-action">

                                    {{ $result->product_name }} | {{ $result->product_code }}
                                </li>
                            </a>

                        @endforeach
                        @if($search_results->count() >= $how_many)
                            <li class="list-group-item list-group-item-action text-center">
                                <a wire:click.prevent="loadMore" class="btn btn-md btn-primary btn-sm" href="#">
                                    Load More <i class="bi bi-arrow-down-circle"></i>
                                </a>

                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        @else
            <div id="search-not-found" class="card position-absolute mt-1 border-0"
                 style="z-index: 1;left: 0;right: 0;">
                <div class="card-body shadow">
                    <div class="alert alert-warning mb-0">
                        No Product Found....
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>

@push('page_scripts')
    <script>
        {{--        document.addEventListener('DOMContentLoaded', function() {--}}
        {{--            $('#product-search').on('input', function() {--}}
        {{--                function waitForElement(selector, timeout = 10000) {--}}
        {{--                    return new Promise((resolve, reject) => {--}}
        {{--                        const startTime = Date.now();--}}

        {{--                        function checkElement() {--}}
        {{--                            const element = document.querySelector(selector);--}}
        {{--                            if (element) {--}}
        {{--                                resolve(element);--}}
        {{--                            } else if (Date.now() - startTime >= timeout) {--}}
        {{--                                reject(new Error(`Timeout: Element '${selector}' not found within ${timeout}ms`));--}}
        {{--                            } else {--}}
        {{--                                requestAnimationFrame(checkElement);--}}
        {{--                            }--}}
        {{--                        }--}}

        {{--                        checkElement();--}}
        {{--                    });--}}
        {{--                }--}}

        {{--                async function performActions() {--}}
        {{--                    try {--}}
        {{--                        const prodLink = await waitForElement('.product-link');--}}
        {{--                        if (!prodLink.classList.contains('clicked')) {--}}
        {{--                            prodLink.click();--}}
        {{--                            prodLink.classList.add('clicked'); // Mark as clicked--}}
        {{--                            $('#product-search').val('');--}}
        {{--                            $('#search-overlay').hide();--}}
        {{--                            $('#search-results').hide();--}}
        {{--                        } else {--}}
        {{--                            console.log('prodLink already clicked.'); // Optional: Log a message--}}
        {{--                        }--}}
        {{--                    } catch (error) {--}}
        {{--                        console.error(error.message);--}}
        {{--                    }--}}
        {{--                }--}}


        {{--                performActions();--}}
        {{--            });--}}
        {{--        });--}}

        $(document).on('click', function (e) {
            $('#search-overlay, #search-results').remove();
        });

    </script>

@endpush


