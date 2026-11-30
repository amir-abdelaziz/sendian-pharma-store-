@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'required' => false, 'as' => 'input', 'options' => [], 'placeholder' => null, 'ltr' => false, 'rows' => 3, 'bag' => 'default', 'fresh' => false])
@php
    $key = str_replace(['[', ']'], ['.', ''], $name);
    $id = $attributes->get('id') ?? 'f-'.str_replace(['.', '[', ']'], '-', $key);
    $error = $errors->getBag($bag)->first($key);
    $current = $type === 'password' ? '' : ($fresh ? $value : old($key, $value));
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" class="field-label">{{ $label }}@if ($required) <span class="text-rose-700" aria-hidden="true">*</span>@else <span class="font-normal text-slate-500">({{ __('optional') }})</span>@endif</label>
    @if ($as === 'select')
        <select id="{{ $id }}" name="{{ $name }}" class="input" @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes->except(['class', 'id']) }}>
            @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        </select>
    @elseif ($as === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" class="input" @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes->except(['class', 'id']) }}>{{ $current }}</textarea>
    @elseif ($as === 'file')
        <input id="{{ $id }}" name="{{ $name }}" type="file" class="input-file" @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes->except(['class', 'id']) }}>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}" class="input" @if($ltr) dir="ltr" @endif @if($placeholder) placeholder="{{ $placeholder }}" @endif @required($required) @if($error) aria-invalid="true" @endif @if($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes->except(['class', 'id']) }}>
    @endif
    @if ($hint)<p id="{{ $id }}-hint" class="field-hint">{{ $hint }}</p>@endif
    @if ($error)
        <p id="{{ $id }}-error" class="field-error"><svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a1 1 0 0 0-1 1v4a1 1 0 0 0 2 0V6a1 1 0 0 0-1-1Zm0 10a1.2 1.2 0 1 0 0-2.4 1.2 1.2 0 0 0 0 2.4Z" clip-rule="evenodd"/></svg><span>{{ $error }}</span></p>
    @endif
</div>
