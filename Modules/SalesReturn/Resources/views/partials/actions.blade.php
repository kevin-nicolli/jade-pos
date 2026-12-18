<div class="admin-row-actions">
@can('access_sale_payments')
<a href="{{ route('sale-return-payments.index', $data->id) }}" class="btn btn-sm btn-secondary" title="Show payments"><i class="bi bi-cash-coin"></i> <span class="action-label">Payments</span></a>
@endcan
@can('access_sale_payments')
@if($data->due_amount > 0)
<a href="{{ route('sale-return-payments.create', $data->id) }}" class="btn btn-sm btn-secondary" title="Add payment"><i class="bi bi-plus"></i> <span class="action-label">Add Payment</span></a>
@endif
@endcan
@can('edit_sales')
<a href="{{ route('sale-returns.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit return"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('show_sales')
<a href="{{ route('sale-returns.show', $data->id) }}" class="btn btn-sm btn-secondary" title="View details"><i class="bi bi-eye"></i> <span class="action-label">View</span></a>
@endcan
@can('delete_sales')

<form action="{{ route('sale-returns.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" class="inline">
    @csrf
    @method('delete')
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
