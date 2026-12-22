@forelse($roles as $role)
    <x-ui.badge variant="stone">{{ $role }}</x-ui.badge>
@empty
    <span class="text-stone-400">—</span>
@endforelse
