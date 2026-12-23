<div class="admin-row-actions">
@if(! $data->isConverted())
@can('create_quotation_sales')
<a href="{{ route('quotation-sales.create', $data) }}" class="btn btn-sm btn-secondary" title="Make sale"><i class="bi bi-check2-circle"></i> <span class="action-label">Make Sale</span></a>
@endcan
@endif
@can('send_quotation_mails')
<a href="{{ route('quotation.email', $data) }}" class="btn btn-sm btn-secondary" title="Send email"><i class="bi bi-envelope"></i> <span class="action-label">Email</span></a>
@endcan
@if(! $data->isConverted())
@can('edit_quotations')
<a href="{{ route('quotations.edit', $data->id) }}" class="btn btn-sm btn-secondary" title="Edit quotation"><i class="bi bi-pencil"></i> <span class="action-label">Edit</span></a>
@endcan
@endif
@can('show_quotations')
<a href="{{ route('quotations.show', $data->id) }}" class="btn btn-sm btn-secondary" title="View details"><i class="bi bi-eye"></i> <span class="action-label">View</span></a>
@endcan
@can('delete_quotations')

<form action="{{ route('quotations.destroy', $data->id) }}" method="POST" data-confirm="Delete this record? This action cannot be undone." data-confirm-label="Delete" data-confirm-reason="Explain why this quotation is being deleted" class="inline">
    @csrf
    @method('delete')
    <input type="hidden" name="reason" value="">
    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" aria-label="Delete"><i class="bi bi-trash"></i> <span class="action-label">Delete</span></button>
</form>
@endcan
</div>
