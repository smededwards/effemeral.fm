@props([
    'variant' => 'default',
])

<div {{ $attributes->merge([
    'class' => "ef-card ef-card--{$variant}",
]) }}>
    {{ $slot }}
</div>
