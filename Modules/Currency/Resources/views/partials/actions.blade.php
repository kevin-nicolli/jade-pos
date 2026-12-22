<div class="admin-row-actions">
@can('edit_currencies')
<a href="{{ route('currencies.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit" aria-label="Edit"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('delete_currencies')

<form action="{{ route('currencies.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" class="inline">
    @csrf
    @method('delete')
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
