<x-layouts.public>
    <section class="bg-navy-800 text-white">
        <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-12 sm:py-16 lg:grid-cols-2">
            <div>
                <p class="mb-3 inline-block rounded-full border border-emerald-400/40 bg-emerald-400/10 px-3 py-1 text-xs font-semibold text-emerald-200">{{ __('For licensed pharmacies only') }}</p>
                <h1 class="text-3xl leading-tight font-bold text-white sm:text-4xl">{{ __('Order your pharmacy stock directly from the warehouse') }}</h1>
                <p class="mt-4 max-w-xl text-base text-navy-100">{{ __('Trade prices, live availability and clear order tracking — one account for your whole pharmacy.') }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('register') }}" class="btn btn-primary">{{ __('Register a pharmacy') }}</a>
                    <a href="{{ route('login') }}" class="btn border border-white/30 text-white hover:bg-white/10">{{ __('Sign in') }}</a>
                </div>
            </div>
            <div class="rounded-2xl border border-white/10 bg-white/5 p-5 sm:p-6" aria-hidden="true">
                <div class="space-y-3">
                    @foreach ([[__('Search by barcode or name'), '0001234567890'], [__('Live stock, batch by batch'), __('Available')], [__('Bank transfer or cash on delivery'), __('Your choice')]] as [$a, $b])
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-white/10 px-4 py-3">
                            <span class="text-sm font-medium text-white">{{ $a }}</span>
                            <span class="ltr rounded-md bg-emerald-400/20 px-2 py-1 text-xs font-semibold text-emerald-100">{{ $b }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
    <section class="mx-auto max-w-6xl px-4 py-10">
        <h2 class="text-xl font-bold">{{ __('How it works') }}</h2>
        <ol class="mt-5 grid gap-4 sm:grid-cols-3">
            @foreach ([
                [__('Register and upload your documents'), __('Commercial registration, licenses and your pharmacy license. It takes a few minutes.')],
                [__('We review your application'), __('You can follow the status online and replace a document if we ask for it.')],
                [__('Order at trade prices'), __('Fast repeat ordering, invoices and your account statement in one place.')],
            ] as $i => [$heading, $text])
                <li class="card card-body">
                    <span class="grid size-9 place-items-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-900 tnum">{{ $i + 1 }}</span>
                    <h3 class="mt-3 font-semibold">{{ $heading }}</h3>
                    <p class="mt-1 text-sm text-slate-600">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
    </section>
</x-layouts.public>
