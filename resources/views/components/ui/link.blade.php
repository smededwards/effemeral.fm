@props([
    'variant' => 'default',
    'size' => 'default',
])

<a {{ $attributes->merge([
    'class' => "ef-link ef-link--{$variant} ef-link--{$size}",
]) }}>
    {{ $slot }}
</a>
