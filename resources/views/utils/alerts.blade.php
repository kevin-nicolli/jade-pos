@if ($errors->any())
    @foreach($errors->all() as $error)
        <x-ui.alert tone="danger" dismissible class="mb-3">{{ $error }}</x-ui.alert>
    @endforeach
@endif
