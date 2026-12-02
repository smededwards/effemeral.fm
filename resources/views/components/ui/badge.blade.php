@props([
    'variant' => 'default',
])

<span {{ $attributes->merge([
    'class' => "ef-badge ef-badge--{$variant}",
]) }}>
    {{ $slot }}
</span>
