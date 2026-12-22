@if ($data->status == 'Pending')
    <x-ui.badge variant="sky">{{ $data->status }}</x-ui.badge>
@elseif ($data->status == 'Shipped')
    <x-ui.badge variant="stone">{{ $data->status }}</x-ui.badge>
@else
    <x-ui.badge variant="emerald">{{ $data->status }}</x-ui.badge>
@endif
