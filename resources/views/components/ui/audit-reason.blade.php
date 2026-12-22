@props([
    'label' => 'Reason for change',
    'name' => 'reason',
    'hint' => 'Stored in the audit history.',
    'required' => true,
    'rows' => 2,
    'placeholder' => 'Explain why this record is changing',
])

<x-ui.textarea
    :label="$label"
    :name="$name"
    :rows="$rows"
    :required="$required"
    :hint="$hint"
    :placeholder="$placeholder"
    maxlength="1000"
    data-audit-reason
    {{ $attributes }}
/>
