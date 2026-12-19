@extends('layouts.app')

@section('title', 'Create User')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('users.index') }}">Users</a></li>
        <li class="breadcrumb-item active">Create</li>
    </ol>
@endsection

@section('content')
<form action="{{ route('users.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5" data-guard-unsaved>
        @csrf
        
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                <x-ui.card title="Account Details" subtitle="Login details and role assignment.">
                    <div class="admin-form-grid">
                        <x-ui.input label="Name" name="name" required :value="null" placeholder="Full name" autocomplete="name" />
                        <x-ui.input label="Email" name="email" type="email" required :value="null" placeholder="user@example.com" autocomplete="email" inputmode="email" />
                    </div>
                    <div class="admin-form-grid">
                        <x-ui.input label="Password" name="password" type="password" required placeholder="Password" autocomplete="new-password" />
                        <x-ui.input label="Confirm Password" name="password_confirmation" type="password" required placeholder="Repeat password" autocomplete="new-password" />
                    </div>
                    <div class="admin-form-grid">
                        <x-ui.select label="Role" name="role" required placeholder="Select Role">
                            @foreach(\Spatie\Permission\Models\Role::where('name', '!=', 'Super Admin')->get() as $roleOption)
                                <option value="{{ $roleOption->name }}" @selected(old('role', null) == $roleOption->name)>{{ $roleOption->name }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.select label="Status" name="is_active" required placeholder="Select Status">
                            <option value="1" @selected(old('is_active', 1) == 1)>Active</option>
                            <option value="2" @selected(old('is_active', null) == 2)>Deactive</option>
                        </x-ui.select>
                    </div>
                </x-ui.card>
            </div>
            <div class="space-y-5">
                <x-ui.card title="Profile Image" subtitle="PNG or JPG up to 500KB.">
                    
                    <input id="image" type="file" name="image" accept="image/png,image/jpeg" data-max-file-size="500KB" class="block w-full text-sm text-stone-600">
                    @error('image')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                </x-ui.card>
            </div>
        </div>
        <div class="admin-sticky-actions">
            <a href="{{ route('users.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Create User</button>
        </div>
    </form>
@endsection

@section('third_party_stylesheets')
    <link href="https://unpkg.com/filepond/dist/filepond.css" rel="stylesheet"/>
    <link href="https://unpkg.com/filepond-plugin-image-preview/dist/filepond-plugin-image-preview.css" rel="stylesheet">
@endsection

@section('third_party_scripts')
    <script src="https://unpkg.com/filepond-plugin-image-preview/dist/filepond-plugin-image-preview.js"></script>
    <script src="https://unpkg.com/filepond-plugin-file-validate-size/dist/filepond-plugin-file-validate-size.js"></script>
    <script src="https://unpkg.com/filepond-plugin-file-validate-type/dist/filepond-plugin-file-validate-type.js"></script>
    <script src="https://unpkg.com/filepond/dist/filepond.js"></script>
@endsection

@push('page_scripts')
    <script>
        FilePond.registerPlugin(
            FilePondPluginImagePreview,
            FilePondPluginFileValidateSize,
            FilePondPluginFileValidateType
        );
        const fileElement = document.querySelector('input[id="image"]');
        const pond = FilePond.create(fileElement, {
            acceptedFileTypes: ['image/png', 'image/jpg', 'image/jpeg'],
        });
        FilePond.setOptions({
            server: {
                url: "{{ route('filepond.upload') }}",
                headers: {
                    "X-CSRF-TOKEN": "{{ csrf_token() }}"
                }
            }
        });
    </script>
@endpush
