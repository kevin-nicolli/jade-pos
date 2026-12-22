@props(['name' => 'circle'])
<svg {{ $attributes->merge(['class' => 'h-5 w-5 shrink-0', 'fill' => 'none', 'viewBox' => '0 0 24 24', 'stroke-width' => '1.8', 'stroke' => 'currentColor', 'aria-hidden' => 'true']) }}>
    @switch($name)
        @case('menu')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
            @break
        @case('x')
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            @break
        @case('plus')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            @break
        @case('search')
            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z" />
            @break
        @case('filter')
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M7 12h10M10 18h4" />
            @break
        @case('sort')
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 4v16m0 0-3-3m3 3 3-3M16 20V4m0 0-3 3m3-3 3 3" />
            @break
        @case('chevron-left')
            <path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7" />
            @break
        @case('chevron-right')
            <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
            @break
        @case('chevron-down')
            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
            @break
        @case('dashboard')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75h6.5v6.5h-6.5zM13.75 3.75h6.5v6.5h-6.5zM3.75 13.75h6.5v6.5h-6.5zM13.75 13.75h6.5v6.5h-6.5z" />
            @break
        @case('home')
            <path stroke-linecap="round" stroke-linejoin="round" d="m3 10.5 9-7.5 9 7.5M5.25 9.75V20h13.5V9.75M9.75 20v-5.25h4.5V20" />
            @break
        @case('package')
            <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-8.25 4.5-8.25-4.5m16.5 0-8.25-4.5L3.75 7.5m16.5 0v9l-8.25 4.5m0-9v9m0-9L3.75 7.5v9l8.25 4.5" />
            @break
        @case('tags')
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3.75H4.5a.75.75 0 0 0-.75.75v5.068c0 .199.079.39.22.53l9.75 9.75a.75.75 0 0 0 1.06 0l5.068-5.068a.75.75 0 0 0 0-1.06l-9.75-9.75a.75.75 0 0 0-.53-.22ZM6.75 7.5h.008v.008H6.75V7.5Z" />
            @break
        @case('barcode')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 5.25v13.5M7.5 5.25v13.5M10.5 5.25v13.5M14.25 5.25v13.5M16.5 5.25v13.5M20.25 5.25v13.5" />
            @break
        @case('cart')
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.5l2.1 10.5a1.5 1.5 0 0 0 1.47 1.2h8.86a1.5 1.5 0 0 0 1.46-1.16L19.5 6.75H5.25M8.25 20.25h.008v.008H8.25v-.008ZM16.5 20.25h.008v.008H16.5v-.008Z" />
            @break
        @case('return')
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 4.5 10.5 9 6M4.5 10.5h9a6 6 0 0 1 6 6v1.5" />
            @break
        @case('document')
            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25V5.25a1.5 1.5 0 0 0-1.5-1.5H6a1.5 1.5 0 0 0-1.5 1.5v13.5A1.5 1.5 0 0 0 6 20.25h7.5m6-6-4.5 4.5m0 0v-3.75m0 3.75H18.75" />
            @break
        @case('truck')
            <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Zm9 0a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM3 6.75h10.5v9H3zM13.5 9h3.75l2.25 3v3.75h-6z" />
            @break
        @case('clipboard')
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 3.75h6a.75.75 0 0 1 .75.75v1.5H8.25V4.5A.75.75 0 0 1 9 3.75ZM7.5 6.75H5.25A1.5 1.5 0 0 0 3.75 8.25v10.5a1.5 1.5 0 0 0 1.5 1.5h13.5a1.5 1.5 0 0 0 1.5-1.5V8.25a1.5 1.5 0 0 0-1.5-1.5H16.5M7.5 12h9M7.5 15.75h5.25" />
            @break
        @case('users')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.5a6 6 0 0 0-12 0M9 11.25a3.75 3.75 0 1 0 0-7.5 3.75 3.75 0 0 0 0 7.5Zm7.5 8.25a6 6 0 0 0-1.5-3.96M15 3.75a3.75 3.75 0 0 1 0 7.5" />
            @break
        @case('wallet')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 7.5A2.25 2.25 0 0 1 6 5.25h12A2.25 2.25 0 0 1 20.25 7.5v9A2.25 2.25 0 0 1 18 18.75H6a2.25 2.25 0 0 1-2.25-2.25v-9Zm13.5 4.5h.008v.008h-.008V12Z" />
            @break
        @case('chart')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7.5 15.75l3.75-4.5 3 2.25 4.5-6" />
            @break
        @case('settings')
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h3l.45 2.1 1.8 1.05 2.1-.6 1.5 2.6-1.65 1.35v2.1l1.65 1.35-1.5 2.6-2.1-.6-1.8 1.05L13.5 21h-3l-.45-2.1-1.8-1.05-2.1.6-1.5-2.6 1.65-1.35v-2.1L4.65 11.15l1.5-2.6 2.1.6 1.8-1.05L10.5 6Zm1.5 5.25a2.25 2.25 0 1 0 0 4.5 2.25 2.25 0 0 0 0-4.5Z" />
            @break
        @case('coins')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.375c3.106 0 5.625-.923 5.625-2.062S15.106 2.25 12 2.25 6.375 3.173 6.375 4.312 8.894 6.375 12 6.375Zm-5.625 0v4.125c0 1.139 2.519 2.063 5.625 2.063s5.625-.924 5.625-2.063V6.375m-11.25 4.125v4.125c0 1.139 2.519 2.063 5.625 2.063s5.625-.924 5.625-2.063V10.5m-11.25 4.125v4.125c0 1.139 2.519 2.062 5.625 2.062s5.625-.923 5.625-2.062v-4.125" />
            @break
        @case('ruler')
            <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75 15.75 4.5l3.75 3.75L8.25 19.5 4.5 15.75Zm3-3 2.25 2.25m1.5-4.5 2.25 2.25m1.5-4.5 2.25 2.25" />
            @break
        @case('user')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 7.5a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0" />
            @break
        @case('shield')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.25c0 4.5 3.1 8.55 7.5 9.75 4.4-1.2 7.5-5.25 7.5-9.75V6L12 3Z" />
            @break
        @case('logout')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A1.5 1.5 0 0 0 14.25 3.75h-9A1.5 1.5 0 0 0 3.75 5.25v13.5a1.5 1.5 0 0 0 1.5 1.5h9a1.5 1.5 0 0 0 1.5-1.5V15M9.75 12h10.5m0 0-3-3m3 3-3 3" />
            @break
        @case('store')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9 5.25 4.5h13.5L20.25 9M3.75 9h16.5M3.75 9a2.25 2.25 0 0 0 4.5 0 2.25 2.25 0 0 0 4.5 0 2.25 2.25 0 0 0 4.5 0 2.25 2.25 0 0 0 4.5 0M5.25 11.25V20.25h13.5v-9M9.75 20.25v-5.25h4.5v5.25" />
            @break
        @case('alert')
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            @break
        @case('info')
            <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
            @break
        @case('check')
            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
            @break
        @case('eye')
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.964-7.178ZM15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
            @break
        @case('eye-off')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
            @break
        @case('edit')
            <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07l-4.5 1.125 1.125-4.5L16.862 4.487Zm0 0L19.5 7.125" />
            @break
        @case('trash')
            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.2v.917m7.5 0a48.667 48.667 0 0 0-7.5 0" />
            @break
        @case('printer')
            <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18h-.008A2.25 2.25 0 0 1 4.41 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V5.625c0-1.036-.84-1.875-1.875-1.875h-6.75c-1.035 0-1.875.839-1.875 1.875v6.829" />
            @break
        @case('download')
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
            @break
        @case('refresh')
            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992V4.356m0 4.992-3.181-3.183a8.25 8.25 0 0 0-13.803 3.9M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.9" />
            @break
        @case('sparkles')
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456ZM16.894 20.567 16.5 21.75l-.394-1.183a2.25 2.25 0 0 0-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 0 0 1.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 0 0 1.423 1.423l1.183.394-1.183.394a2.25 2.25 0 0 0-1.423 1.423Z" />
            @break
        @case('inbox')
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.339-.024-.677-.071-1.012l-.82-5.17A2.25 2.25 0 0 0 18.634 5.75H5.366a2.25 2.25 0 0 0-2.225 1.906l-.82 5.17c-.047.335-.071.673-.071 1.012Z" />
            @break
        @case('user-circle')
            <path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
            @break
        @default
            <circle cx="12" cy="12" r="8" />
    @endswitch
</svg>
