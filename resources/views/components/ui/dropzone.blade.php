@props([
    'variant' => 'gallery',
    'name' => null,
    'label' => null,
    'hint' => null,
    'required' => false,
    'maxFiles' => 3,
    'maxSize' => 1024,
    'accept' => 'image/jpeg,image/png,image/webp',
    'existing' => [],
    'existingUrl' => null,
    'existingFolder' => null,
])
@php
    $isAvatar = $variant === 'avatar';
    $fieldName = $name ?: ($isAvatar ? 'image' : 'document[]');
    $oldFolder = $isAvatar ? old('image', $existingFolder) : null;
    $hasError = $isAvatar ? $errors->has('image') : ($errors->has('document') || $errors->has('document.*'));
    $errorMessage = $isAvatar ? $errors->first('image') : ($errors->first('document') ?: $errors->first('document.*'));
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-2']) }}
     data-dropzone
     data-dropzone-variant="{{ $isAvatar ? 'avatar' : 'gallery' }}"
     data-upload-url="{{ $isAvatar ? route('filepond.upload') : route('dropzone.upload') }}"
     data-delete-url="{{ $isAvatar ? route('filepond.delete') : route('dropzone.delete') }}"
     data-field-name="{{ $fieldName }}"
     data-max-files="{{ $isAvatar ? 1 : $maxFiles }}"
     data-max-size="{{ $maxSize }}"
     data-accept="{{ $accept }}"
     data-existing-avatar="{{ $existingUrl }}">
    @if($label)
        <p class="block text-sm font-semibold text-stone-700">
            {{ $label }} @if($required)<span class="text-red-500" aria-hidden="true">*</span>@endif
        </p>
    @endif
    @if($isAvatar)
        <div class="flex flex-wrap items-center gap-4">
            <div class="relative h-24 w-24 shrink-0 overflow-hidden rounded-2xl border border-stone-200 bg-stone-50" data-dropzone-preview-wrap>
                <img data-dropzone-preview src="{{ $existingUrl ?: '' }}" alt="Profile image" class="{{ $existingUrl ? '' : 'hidden' }} h-full w-full object-cover">
                <span data-dropzone-placeholder class="{{ $existingUrl ? 'hidden' : '' }} grid h-full w-full place-items-center text-xs font-semibold text-stone-400">No image</span>
            </div>
            <div class="min-w-0 flex-1 space-y-2">
                <div data-dropzone-items>
                    @if($oldFolder)
                        <input type="hidden" name="image" value="{{ $oldFolder }}" data-dropzone-folder>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    <label class="btn btn-secondary cursor-pointer">
                        <x-ui.icon name="plus" class="h-4 w-4" /> Choose image
                        <input type="file" accept="{{ $accept }}" class="sr-only" data-dropzone-input>
                    </label>
                    <button type="button" data-dropzone-remove class="{{ $oldFolder ? '' : 'hidden' }} btn btn-secondary" aria-label="Remove uploaded image">Remove</button>
                </div>
                <p class="text-xs text-stone-500">{{ $hint ?: 'JPG, PNG or WebP. Max 1 MB.' }}</p>
            </div>
        </div>
    @else
        <div data-dropzone-area class="rounded-2xl border border-dashed border-stone-300 bg-stone-50/70 p-4 transition-colors hover:border-emerald-400 hover:bg-emerald-50/30">
            <div class="flex flex-col items-center gap-2 text-center">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-white text-stone-500 shadow-sm"><x-ui.icon name="document" class="h-5 w-5" /></span>
                <p class="text-sm font-semibold text-stone-700">Drop images here or choose files</p>
                <p class="text-xs text-stone-500">Up to {{ $maxFiles }} images, max {{ number_format($maxSize / 1024, 1) }} MB each.</p>
                <label class="btn btn-secondary cursor-pointer">
                    <x-ui.icon name="plus" class="h-4 w-4" /> Choose images
                    <input type="file" accept="{{ $accept }}" multiple class="sr-only" data-dropzone-input>
                </label>
            </div>
        </div>
        <div data-dropzone-items class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            @foreach($existing as $item)
                <div data-dropzone-item data-existing="1" class="relative overflow-hidden rounded-xl border border-stone-200 bg-stone-50">
                    <input type="hidden" name="{{ $fieldName }}" value="{{ $item['name'] ?? '' }}">
                    <img src="{{ $item['url'] ?? '' }}" alt="Product image" class="aspect-square w-full object-cover">
                    <button type="button" data-dropzone-remove class="absolute right-2 top-2 inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/95 text-stone-700 shadow hover:bg-white" aria-label="Remove image">
                        <x-ui.icon name="x" class="h-4 w-4" />
                    </button>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-stone-500" data-dropzone-count>{{ $hint ?: 'First image is used as the thumbnail.' }}</p>
    @endif
    @if($hasError)
        <p class="text-xs font-medium text-red-600">{{ $errorMessage }}</p>
    @endif
    <p data-dropzone-error class="hidden text-xs font-medium text-red-600" role="alert"></p>
</div>
