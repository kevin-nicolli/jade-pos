@props(['value' => 'b2c', 'customerChannels' => []])
@php
    $current = \App\Enums\SaleChannel::normalize(old('sale_channel', $value))->value;
@endphp
<div class="space-y-1.5"
     data-sale-channel-switch
     data-value="{{ $current }}"
     data-customer-channels='@json($customerChannels)'>
    <span class="block text-sm font-semibold text-stone-700">Sale Channel</span>
    <input type="hidden" name="sale_channel" value="{{ $current }}">
    <div class="inline-flex w-full rounded-xl border border-stone-200 bg-stone-50 p-1 sm:w-auto" role="group" aria-label="Sale channel">
        <button type="button" data-channel-option="b2c"
                class="min-h-[40px] flex-1 rounded-lg px-4 text-sm font-semibold transition {{ $current === 'b2c' ? 'bg-emerald-600 text-white shadow-sm' : 'text-stone-600 hover:bg-white' }}"
                aria-pressed="{{ $current === 'b2c' ? 'true' : 'false' }}">B2C Retail</button>
        <button type="button" data-channel-option="b2b"
                class="min-h-[40px] flex-1 rounded-lg px-4 text-sm font-semibold transition {{ $current === 'b2b' ? 'bg-violet-600 text-white shadow-sm' : 'text-stone-600 hover:bg-white' }}"
                aria-pressed="{{ $current === 'b2b' ? 'true' : 'false' }}">B2B Wholesale</button>
    </div>
    <p class="text-xs text-stone-500">B2C is the default. B2B applies wholesale unit prices.</p>
</div>

@push('page_scripts')
    <script>
        document.addEventListener('change', function (event) {
            var target = event.target;
            if (!target || target.name !== 'customer_id') return;
            var form = target.closest('form');
            var switcher = form ? form.querySelector('[data-sale-channel-switch]') : null;
            if (!switcher) return;
            var map = {};
            try { map = JSON.parse(switcher.dataset.customerChannels || '{}'); } catch (e) { map = {}; }
            var channel = map[String(target.value || '')] || null;
            if (!channel || channel === switcher.dataset.value) return;
            window.jadeSetSaleChannel(switcher, channel);
        });

        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-sale-channel-switch] [data-channel-option]');
            if (!button) return;
            var switcher = button.closest('[data-sale-channel-switch]');
            window.jadeSetSaleChannel(switcher, button.dataset.channelOption);
        });

        window.jadeSetSaleChannel = window.jadeSetSaleChannel || function (switcher, channel) {
            if (!switcher || !channel) return;
            var normalized = channel === 'b2b' ? 'b2b' : 'b2c';
            switcher.dataset.value = normalized;
            var input = switcher.querySelector('input[name="sale_channel"]');
            if (input) input.value = normalized;
            switcher.querySelectorAll('[data-channel-option]').forEach(function (btn) {
                var active = btn.dataset.channelOption === normalized;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.classList.remove('bg-emerald-600', 'bg-violet-600', 'text-white', 'shadow-sm', 'text-stone-600', 'hover:bg-white');
                if (active) {
                    btn.classList.add(normalized === 'b2b' ? 'bg-violet-600' : 'bg-emerald-600', 'text-white', 'shadow-sm');
                } else {
                    btn.classList.add('text-stone-600', 'hover:bg-white');
                }
            });
            if (window.Livewire && typeof window.Livewire.dispatch === 'function') {
                window.Livewire.dispatch('saleChannelChanged', { channel: normalized });
            }
        };
    </script>
@endpush
