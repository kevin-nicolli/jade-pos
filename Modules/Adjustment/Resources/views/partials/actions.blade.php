<div class="admin-row-actions">
@can('edit_adjustments')
<a href="{{ route('adjustments.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit" aria-label="Edit"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@can('show_adjustments')
<a href="{{ route('adjustments.show', $data->id) }}" class="btn btn-sm btn-secondary" title="View" aria-label="View"><i class="bi bi-eye"></i> <span class="action-label">View</span></a>
@endcan
@can('delete_adjustments')

<form action="{{ route('adjustments.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" data-confirm-reason="Explain why this adjustment is being deleted" class="inline">
    @csrf
    @method('delete')
    <input type="hidden" name="reason" value="">
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
