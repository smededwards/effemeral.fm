@props(['items' => []])

<nav class="archive-breadcrumbs" aria-label="Breadcrumb">
    <ol>
        <li>
            <a href="{{ route('dashboard', [], false) }}">Home</a>
        </li>
        @foreach ($items as $item)
            <li aria-hidden="true">/</li>
            <li @if ($loop->last) aria-current="page" @endif>
                @if (!$loop->last && isset($item['url']))
                    <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                @else
                    {{ $item['label'] }}
                @endif
            </li>
        @endforeach
    </ol>
</nav>
