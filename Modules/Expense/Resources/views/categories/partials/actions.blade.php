<div class="admin-row-actions">
<a href="{{ route('expense-categories.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit" aria-label="Edit"
   data-inline-edit="#expenseCategoryEditDrawer"
   data-action="{{ route('expense-categories.update', $data->id) }}"
   data-title="Edit {{ $data->category_name }}"
   data-fill="{{ json_encode(['category_id' => $data->id, 'category_name' => $data->category_name, 'category_description' => $data->category_description ?? '']) }}"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>

<form action="{{ route('expense-categories.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" class="inline">
    @csrf
    @method('delete')
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
</div>
