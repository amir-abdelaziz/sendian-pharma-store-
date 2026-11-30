@props(['title', 'subtitle' => null, 'back' => null, 'backLabel' => null])
<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="no-print mb-1 inline-flex items-center gap-1 text-sm font-medium text-navy-600 hover:text-navy-900"><span aria-hidden="true" class="rtl:rotate-180">←</span> {{ $backLabel ?? __('Back') }}</a>
        @endif
        <h1 class="text-xl font-bold sm:text-2xl">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1 text-sm text-slate-600">{{ $subtitle }}</p>@endif
    </div>
    @if (trim($slot))<div class="no-print flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
