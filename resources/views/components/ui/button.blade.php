@props([
    'variant' => 'default',
    'size' => 'default',
])

<button {{ $attributes->merge([
    'class' => "ef-button ef-button--{$variant} ef-button--{$size}",
]) }}>
    {{ $slot }}
</button>
