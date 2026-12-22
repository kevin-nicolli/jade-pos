@props(['class' => 'h-9 w-9'])

<span {{ $attributes->merge(['class' => 'health-faces relative inline-flex h-9 w-9 items-center justify-center']) }} aria-hidden="true">
    <svg data-face="good" class="health-face h-full w-full" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="9" />
        <circle cx="9" cy="10" r="0.9" fill="currentColor" stroke="none" />
        <circle cx="15" cy="10" r="0.9" fill="currentColor" stroke="none" />
        <path d="M8.2 13.6c1 1.7 2.3 2.5 3.8 2.5s2.8-.8 3.8-2.5" />
    </svg>
    <svg data-face="ok" class="health-face h-full w-full" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="9" />
        <circle cx="9" cy="10" r="0.9" fill="currentColor" stroke="none" />
        <circle cx="15" cy="10" r="0.9" fill="currentColor" stroke="none" />
        <path d="M8.6 15h6.8" />
    </svg>
    <svg data-face="bad" class="health-face h-full w-full" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
        <circle cx="12" cy="12" r="9" />
        <circle cx="9" cy="10" r="0.9" fill="currentColor" stroke="none" />
        <circle cx="15" cy="10" r="0.9" fill="currentColor" stroke="none" />
        <path d="M8.4 16.4c.9-1.6 2.1-2.4 3.6-2.4s2.7.8 3.6 2.4" />
    </svg>
</span>
