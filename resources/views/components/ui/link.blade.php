@props([
    'variant' => 'default',
    'size' => 'default',
])

<a {{ $attributes->merge([
    'class' => "ef-button ef-button--{$variant} ef-button--{$size}",
]) }}>
    {{ $slot }}
</a>
