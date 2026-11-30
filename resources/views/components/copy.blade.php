@props(['value', 'label'])
<button type="button" class="btn btn-sm btn-secondary no-print" data-copy="{{ $value }}" data-copied="{{ __('Copied') }}" aria-label="{{ __('Copy :thing', ['thing' => $label]) }}">
    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>
    <span data-copy-status>{{ __('Copy') }}</span>
</button>
