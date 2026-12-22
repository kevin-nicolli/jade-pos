@extends('layouts.app')

@section('title', 'Units')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Units</li>
    </ol>
@endsection

@section('content')
    <x-ui.static-table :columns="[['label' => 'No.'], ['label' => 'Name'], ['label' => 'Short Name'], ['label' => 'Operator'], ['label' => 'Operation Value', 'align' => 'right'], ['label' => 'Action']]" :add-route="route('units.create')" add-label="Add Unit">
        @foreach($units as $key => $unit)
            <tr>
                <td>{{ $key + 1 }}</td>
                <td class="font-semibold text-stone-900">{{ $unit->name }}</td>
                <td>{{ $unit->short_name }}</td>
                <td>{{ $unit->operator ?: '—' }}</td>
                <td class="text-right tabular-nums">{{ $unit->operation_value ?? '—' }}</td>
                <td>
                    <div class="admin-row-actions">
                        <a href="{{ route('units.edit', $unit) }}" class="btn btn-sm btn-secondary" title="Edit unit"><i class="bi bi-pencil"></i> Edit</a>
                        <form action="{{ route('units.destroy', $unit) }}" method="POST" data-confirm="Delete this unit? This action cannot be undone." data-confirm-label="Delete" class="inline">
                            @csrf
                            @method('delete')
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete unit"><i class="bi bi-trash"></i> Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-ui.static-table>
@endsection
