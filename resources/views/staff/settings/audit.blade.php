<x-layouts.staff :title="__('Audit history')">
    <x-page-header :title="__('Audit history')" :subtitle="__('Account reviews, bank settings, imports, payment confirmations, financial adjustments and exports.')" />
    <x-date-filter :from="$filters['from'] ?? null" :to="$filters['to'] ?? null">
        <div><label for="action" class="field-label">{{ __('Action starts with') }}</label><input id="action" name="action" value="{{ $filters['action'] ?? '' }}" class="input" dir="ltr" placeholder="payment."></div>
        <div><label for="actor" class="field-label">{{ __('Staff member') }}</label><select id="actor" name="actor" class="input"><option value="">{{ __('All') }}</option>@foreach ($actors as $a)<option value="{{ $a->id }}" @selected(($filters['actor'] ?? '') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    </x-date-filter>
    @if ($logs->isEmpty())
        <x-empty :title="__('No audit records match these filters')" />
    @else
        <div class="table-wrap" role="region" aria-label="{{ __('Audit history') }}" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('By') }}</th><th scope="col">{{ __('Action') }}</th><th scope="col">{{ __('Record') }}</th><th scope="col">{{ __('Details') }}</th></tr></thead>
                <tbody>
                    @foreach ($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->timezone(config('sendian.timezone'))->translatedFormat('j M Y, H:i') }}</td>
                            <td>{{ $log->actor?->name ?? __('System') }}</td>
                            <td><x-ltr class="font-mono text-xs">{{ $log->action }}</x-ltr></td>
                            <td>@if ($log->subject_type)<x-ltr>{{ $log->subject_type }} #{{ $log->subject_id }}</x-ltr>@endif</td>
                            <td class="max-w-md whitespace-normal">
                                @if ($log->note)<p>{{ $log->note }}</p>@endif
                                @if ($log->before || $log->after)<details class="text-xs"><summary class="cursor-pointer font-medium text-navy-700">{{ __('Before / after') }}</summary><pre class="mt-1 overflow-x-auto rounded bg-navy-50 p-2 text-start" dir="ltr">{{ json_encode(['before' => $log->before, 'after' => $log->after], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-layouts.staff>
