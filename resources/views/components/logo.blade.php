@props(['light' => false])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    <svg viewBox="0 0 40 40" class="size-9 shrink-0" aria-hidden="true">
        <rect width="40" height="40" rx="10" fill="{{ $light ? '#ffffff' : '#1b2a47' }}"/>
        <rect x="8" y="15" width="24" height="10" rx="5" fill="none" stroke="{{ $light ? '#1b2a47' : '#ffffff' }}" stroke-width="2.4" transform="rotate(-38 20 20)"/>
        <path d="M20 12.5 27.5 20" stroke="#10b981" stroke-width="2.6" stroke-linecap="round" transform="rotate(-38 20 20) translate(-3.2 3.8)"/>
        <circle cx="29.5" cy="10.5" r="3.5" fill="#10b981"/>
    </svg>
    <span class="leading-tight">
        <span class="block text-base font-bold {{ $light ? 'text-white' : 'text-navy-900' }}">{{ app()->getLocale() === 'ar' ? 'سنديان فارما' : 'Sendian pharma' }}</span>
        <span class="block text-[11px] font-medium tracking-wide {{ $light ? 'text-emerald-200' : 'text-emerald-700' }}">{{ __('Wholesale store') }}</span>
    </span>
</span>
