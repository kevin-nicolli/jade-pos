<div class="admin-row-actions">
@can('access_sale_payments')
<a href="{{ route('sale-payments.edit', [$data->sale->id, $data->id]) }}" class="btn btn-sm btn-secondary" title="Edit payment"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('access_sale_payments')

<form action="{{ route('sale-payments.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" data-confirm-reason="Explain why this payment is being deleted" class="inline">
    @csrf
    @method('delete')
    <input type="hidden" name="reason" value="">
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
