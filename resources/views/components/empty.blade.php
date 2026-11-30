@props(['title', 'text' => null])
<div class="card card-body text-center">
    <svg class="mx-auto size-10 text-navy-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M3 7.500 12 3l9 4.500v9L12 21l-9-4.500v-9Z"/><path d="m3 7.500 9 4.500 9-4.500M12 12v9"/></svg>
    <p class="mt-3 font-semibold text-navy-900">{{ $title }}</p>
    @if ($text)<p class="mt-1 text-sm text-slate-600">{{ $text }}</p>@endif
    @if (trim($slot))<div class="mt-4 flex flex-wrap justify-center gap-2">{{ $slot }}</div>@endif
</div>
