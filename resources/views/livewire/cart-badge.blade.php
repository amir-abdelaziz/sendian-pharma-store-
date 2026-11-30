<a href="{{ route('pharmacy.cart') }}" class="btn btn-sm text-white hover:bg-white/10" @if (request()->routeIs('pharmacy.cart')) aria-current="page" @endif>
    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 4h2l2.400 11h10.200L20 7H6.200"/><circle cx="9" cy="19" r="1.500"/><circle cx="17" cy="19" r="1.500"/></svg>
    <span>{{ __('Cart') }}</span>
    <span class="grid min-w-6 place-items-center rounded-full bg-emerald-500 px-1.5 text-xs font-bold text-navy-950 tnum" data-testid="cart-count">{{ $count }}</span>
    <span class="sr-only">{{ trans_choice('{0} no items|{1} one item|[2,*] :count items', $count, ['count' => $count]) }}</span>
</a>
