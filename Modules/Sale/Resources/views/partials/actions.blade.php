<div class="admin-row-actions">
<a target="_blank" rel="noopener" href="{{ route('sales.pos.pdf', $data->id) }}" class="btn btn-sm btn-secondary" title="POS Invoice"><i class="bi bi-file-earmark-pdf"></i> <span class="action-label">PDF</span></a>
@canany(['show_sales', 'access_sales'])
<a target="_blank" rel="noopener" href="{{ route('sales.receipt', $data->id) }}" class="btn btn-sm btn-secondary" title="Print receipt"><i class="bi bi-receipt"></i> <span class="action-label">Print Receipt</span></a>
@endcanany
@can('access_sale_payments')
<a href="{{ route('sale-payments.index', $data->id) }}" class="btn btn-sm btn-secondary" title="Show payments"><i class="bi bi-cash-coin"></i> <span class="action-label">Payments</span></a>
@endcan
@can('access_sale_payments')
@if($data->due_amount > 0)
<a href="{{ route('sale-payments.create', $data->id) }}" class="btn btn-sm btn-secondary" title="Add payment"><i class="bi bi-plus"></i> <span class="action-label">Add Payment</span></a>
@endif
@endcan
@can('edit_sales')
<a href="{{ route('sales.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit sale"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('show_sales')
<a href="{{ route('sales.show', $data->id) }}" class="btn btn-sm btn-secondary" title="View details"><i class="bi bi-eye"></i> <span class="action-label">View</span></a>
@endcan
@can('delete_sales')

<form action="{{ route('sales.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" data-confirm-reason="Explain why this sale is being deleted" class="inline">
    @csrf
    @method('delete')
    <input type="hidden" name="reason" value="">
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
