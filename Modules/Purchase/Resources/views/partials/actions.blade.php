<div class="admin-row-actions">
@can('access_purchase_payments')
<a href="{{ route('purchase-payments.index', $data->id) }}" class="btn btn-sm btn-secondary" title="Show payments"><i class="bi bi-cash-coin"></i> <span class="action-label">Payments</span></a>
@endcan
@can('access_purchase_payments')
@if($data->due_amount > 0)
<a href="{{ route('purchase-payments.create', $data->id) }}" class="btn btn-sm btn-secondary" title="Add payment"><i class="bi bi-plus"></i> <span class="action-label">Add Payment</span></a>
@endif
@endcan
@can('edit_purchases')
<a href="{{ route('purchases.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit purchase"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('show_purchases')
<a href="{{ route('purchases.show', $data->id) }}" class="btn btn-sm btn-secondary" title="View details"><i class="bi bi-eye"></i> <span class="action-label">View</span></a>
@endcan
@can('delete_purchases')

<form action="{{ route('purchases.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" data-confirm-reason="Explain why this purchase is being deleted" class="inline">
    @csrf
    @method('delete')
    <input type="hidden" name="reason" value="">
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
