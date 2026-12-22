@php
    use Modules\Product\Entities\Category;
    $category_max_id = (int) Category::max('id') + 1;
    $category_code = 'CA_'.str_pad($category_max_id, 2, '0', STR_PAD_LEFT);
    $includeEdit = $includeEdit ?? false;
    $createOpen = old('_category_form') === 'create';
    $editOpen = $includeEdit && old('_category_form') === 'edit';
    $editId = old('category_id');
@endphp

<x-ui.drawer id="categoryCreateDrawer" title="Create Category" subtitle="Add a category without leaving this page." :open="$createOpen" max-width="sm:max-w-md">
    <form action="{{ route('product-categories.store') }}" method="POST" class="space-y-4" data-admin-form>
        @csrf
        <input type="hidden" name="_category_form" value="create">
        <x-ui.input id="category-create-code" label="Category Code" name="category_code" required :value="$category_code" placeholder="e.g. CA_01" autocomplete="off" enterkeyhint="next" />
        <x-ui.input id="category-create-name" label="Category Name" name="category_name" required placeholder="e.g. Beverages" autocomplete="off" enterkeyhint="done" />
        <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
            <button type="button" class="btn btn-secondary" data-drawer-close>Cancel</button>
            <x-ui.button type="submit" icon="check">Create Category</x-ui.button>
        </div>
    </form>
</x-ui.drawer>

@if($includeEdit)
    <x-ui.drawer id="productCategoryEditDrawer" title="Edit Category" subtitle="Rename this category." :open="$editOpen" max-width="sm:max-w-md">
        <form action="{{ $editId ? route('product-categories.update', $editId) : '#' }}" method="POST" class="space-y-4" data-admin-form data-category-edit-form>
            @csrf
            @method('patch')
            <input type="hidden" name="_category_form" value="edit">
            <input type="hidden" name="category_id" value="{{ $editId }}">
            <x-ui.input id="category-edit-code" label="Category Code" name="category_code" required :value="old('category_code')" placeholder="e.g. CA_01" autocomplete="off" enterkeyhint="next" />
            <x-ui.input id="category-edit-name" label="Category Name" name="category_name" required :value="old('category_name')" placeholder="e.g. Beverages" autocomplete="off" enterkeyhint="done" />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <button type="button" class="btn btn-secondary" data-drawer-close>Cancel</button>
                <x-ui.button type="submit" icon="check">Update Category</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>
@endif
