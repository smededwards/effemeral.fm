@props([
    'variant' => 'default',
])

<div {{ $attributes->merge([
    'class' => "ef-alert ef-alert--{$variant}",
]) }}
    role="{{ $variant === 'error' ? 'alert' : 'status' }}">
    {{ $slot }}
</div>
