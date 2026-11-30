@props(['from' => null, 'to' => null])
<form method="GET" class="no-print mb-4 flex flex-wrap items-end gap-2">
    {{ $slot }}
    <div><label for="from" class="field-label">{{ __('From') }}</label><input id="from" type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label for="to" class="field-label">{{ __('To') }}</label><input id="to" type="date" name="to" value="{{ $to }}" class="input"></div>
    <button class="btn btn-secondary">{{ __('Apply') }}</button>
</form>
