@php
    $channel = $data->saleChannel();
@endphp
<x-ui.badge :variant="$channel->tone()">{{ $channel->label() }}</x-ui.badge>
