<div class="admin-row-actions">
@can('edit_products')
<button type="button" class="btn btn-sm btn-secondary" title="Quick edit price and stock alert" aria-label="Quick edit price and stock alert"
        data-inline-edit="#quickProductDrawer"
        data-action="{{ route('products.quick-update', $data->id) }}"
        data-title="Quick edit {{ $data->product_name }}"
        data-fill-label="{{ $data->product_name }}"
        data-fill="{{ json_encode(['quick_product_id' => $data->id, 'product_price' => $data->product_price, 'product_stock_alert' => $data->product_stock_alert]) }}"><i class="bi bi-lightning-charge"></i> <span class="action-label">Quick edit</span></button>
<a href="{{ route('products.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit" aria-label="Edit"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('show_products')
<a href="{{ route('products.show', $data->id) }}" class="btn btn-sm btn-secondary" title="View" aria-label="View"><i class="bi bi-eye"></i> <span class="action-label">View</span></a>
@endcan
@can('delete_products')

<form action="{{ route('products.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" data-confirm-reason="Explain why this product is being deleted" class="inline">
    @csrf
    @method('delete')
    <input type="hidden" name="reason" value="">
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
