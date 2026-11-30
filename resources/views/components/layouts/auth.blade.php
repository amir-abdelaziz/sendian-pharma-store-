@props(['title', 'wide' => false])
<x-layouts.public :title="$title">
    <div class="mx-auto {{ $wide ? 'max-w-3xl' : 'max-w-md' }} px-4 py-8 sm:py-12">
        <h1 class="mb-1 text-2xl font-bold">{{ $title }}</h1>
        @isset($intro)<p class="mb-5 text-sm text-slate-600">{{ $intro }}</p>@else<div class="mb-5"></div>@endisset
        <x-flash />
        {{ $slot }}
    </div>
</x-layouts.public>
