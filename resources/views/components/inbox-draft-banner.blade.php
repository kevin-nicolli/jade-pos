@props([
    'inboxId' => null,
    'note' => null,
])
@if($inboxId)
    <div class="inbox-draft-banner" data-inbox-draft-banner data-inbox-id="{{ $inboxId }}" data-inbox-prefill="{{ $errors->any() ? '0' : '1' }}">
        <div class="inbox-draft-thumb">
            <img data-inbox-draft-thumb alt="" hidden>
            <span class="inbox-draft-thumb-fallback" data-inbox-draft-thumb-fallback>Receipt</span>
        </div>
        <div class="inbox-draft-copy">
            <p class="inbox-draft-title">Pre-filled from Inbox OCR draft — verify Amount, Reference No., and Date before saving.</p>
            @if($note)
                <p class="inbox-draft-note">{{ $note }}</p>
            @endif
            <p class="inbox-draft-status" data-inbox-draft-status role="status" aria-live="polite"></p>
        </div>
        <button type="button" class="inbox-draft-dismiss" data-inbox-draft-dismiss>Dismiss Draft</button>
    </div>
@endif
