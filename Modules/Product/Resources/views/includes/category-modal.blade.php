@php
    use Modules\Product\Entities\Category;
    $category_max_id = (int) Category::max('id') + 1;
    $category_code = 'CA_'.str_pad($category_max_id, 2, '0', STR_PAD_LEFT);
@endphp
<div class="modal" id="categoryCreateModal" tabindex="-1" role="dialog" aria-labelledby="categoryCreateModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="categoryCreateModalLabel">Create Category</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <form action="{{ route('product-categories.store') }}" method="POST" data-admin-form>
                @csrf
                <div class="modal-body">
                    <x-ui.input label="Category Code" name="category_code" required :value="old('category_code', $category_code)" placeholder="e.g. CA_01" />
                    <x-ui.input label="Category Name" name="category_name" required :value="old('category_name')" placeholder="e.g. Beverages" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <x-ui.button type="submit" icon="check">Create Category</x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
