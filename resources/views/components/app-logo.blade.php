@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand name=" " {{ $attributes }}>
        <x-slot name="logo">
            <img src="{{ asset('assets/img/umepata-logo.png') }}" alt="Umepata" class="h-8 w-auto max-w-40 object-contain">
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand name=" " {{ $attributes }}>
        <x-slot name="logo">
            <img src="{{ asset('assets/img/umepata-logo.png') }}" alt="Umepata" class="h-8 w-auto max-w-40 object-contain">
        </x-slot>
    </flux:brand>
@endif
