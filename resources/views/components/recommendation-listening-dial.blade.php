@props(['id', 'label' => 'Exclude albums heard within', 'windows', 'selected' => '1_year'])

@php
    $values = array_keys($windows);
    $selectedIndex = array_search($selected, $values, true);
    $selectedIndex = $selectedIndex === false ? 0 : $selectedIndex;
    $selectedValue = $values[$selectedIndex];
@endphp

<div class="listening-window-dial" data-listening-window-dial data-values='@json($values)'>
    <label class="block text-sm text-ef-muted" for="{{ $id }}">{{ $label }}</label>
    <input id="{{ $id }}" class="listening-window-dial__input mt-3 block w-full" type="range" min="0"
        max="{{ count($values) - 1 }}" step="1" value="{{ $selectedIndex }}"
        aria-describedby="{{ $id }}-value" aria-valuetext="{{ $windows[$selectedValue] }}">
    <input type="hidden" name="listened_within" value="{{ $selectedValue }}">
    <output id="{{ $id }}-value" class="mt-2 block text-sm font-semibold text-ef-text"
        for="{{ $id }}" aria-live="polite">{{ $windows[$selectedValue] }}</output>
    <div class="mt-2 flex justify-between gap-2 text-xs text-ef-muted" aria-hidden="true">
        @foreach ($windows as $windowValue => $windowLabel)
            <span data-window-option="{{ $windowValue }}"
                class="{{ $windowValue === $selectedValue ? 'is-selected' : '' }}">{{ $windowLabel }}</span>
        @endforeach
    </div>
</div>
