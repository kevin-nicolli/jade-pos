@if ($data->payment_status == 'Partial')
    <x-ui.badge variant="amber">{{ $data->payment_status }}</x-ui.badge>
@elseif ($data->payment_status == 'Paid')
    <x-ui.badge variant="emerald">{{ $data->payment_status }}</x-ui.badge>
@else
    <x-ui.badge variant="red">{{ $data->payment_status }}</x-ui.badge>
@endif
