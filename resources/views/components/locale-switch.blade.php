@props(['light' => false])
@php($other = app()->getLocale() === 'ar' ? 'en' : 'ar')
<form method="POST" action="{{ route('locale', $other) }}" class="no-print">
    @csrf
    <button class="btn btn-sm {{ $light ? 'text-white hover:bg-white/10' : 'btn-ghost' }}" lang="{{ $other }}" aria-label="{{ $other === 'ar' ? 'التبديل إلى العربية' : 'Switch to English' }}">
        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.500 5.700 12 3Z"/></svg>
        {{ $other === 'ar' ? 'العربية' : 'English' }}
    </button>
</form>
