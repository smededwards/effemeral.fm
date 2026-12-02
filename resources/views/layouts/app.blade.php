<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ?? 'Effemeral' }}</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/site.webmanifest">
        @php
            $vite = app(\Illuminate\Foundation\Vite::class);
            $stylesheet = parse_url($vite->asset('resources/css/app.css'), PHP_URL_PATH);
            $script = parse_url($vite->asset('resources/js/app.js'), PHP_URL_PATH);
        @endphp
        <link rel="preload" as="style" href="{{ $stylesheet }}" />
        <link rel="modulepreload" as="script" href="{{ $script }}" />
        <link rel="stylesheet" href="{{ $stylesheet }}" />
        <script type="module" src="{{ $script }}"></script>
    </head>

    <body class="min-h-screen bg-ef-canvas text-ef-text antialiased">
        <div class="min-h-screen border-t-2 border-ef-accent">
            <a class="sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:not-sr-only focus:bg-ef-accent focus:px-4 focus:py-3 focus:text-ef-accent-ink"
                href="#main-content">Skip to Main Content</a>
            <header class="mx-auto max-w-7xl px-5 pt-5 sm:px-8 lg:px-12 lg:pt-8">
                <div
                    class="flex flex-col gap-6 border-b border-ef-line pb-5 lg:flex-row lg:items-end lg:justify-between lg:gap-8">
                    <a class="flex w-fit shrink-0 items-center gap-3" href="{{ route('dashboard', [], false) }}">
                        <span
                            class="archive-mark inline-flex h-12 w-12 items-center justify-center border font-sans text-lg font-bold leading-none text-ef-accent-strong"
                            aria-hidden="true">EFM</span>
                        <span>
                            <span
                                class="archive-wordmark block text-sm font-semibold text-ef-accent-strong">Effemeral</span>
                            <span class="mt-1 block text-xs uppercase tracking-[0.12em] text-ef-muted">Listening
                                archive</span>
                        </span>
                    </a>
                    @php
                        $primaryNavigation = [
                            ['route' => 'dashboard', 'active' => ['dashboard'], 'label' => 'Home'],
                            [
                                'route' => 'playlists.index',
                                'active' => ['playlists.*', 'album-playlists.*'],
                                'label' => 'Playlists',
                            ],
                            [
                                'route' => 'catalogue.index',
                                'active' => ['catalogue.*', 'artists.show', 'albums.show', 'genres.show'],
                                'label' => 'Explore',
                            ],
                            ['route' => 'listening.index', 'active' => ['listening.*'], 'label' => 'Listening'],
                        ];
                        $secondaryNavigation = [
                            ['route' => 'library.index', 'active' => ['library.*'], 'label' => 'Library'],
                            [
                                'route' => 'recommendations.index',
                                'active' => ['recommendations.*'],
                                'label' => 'To Complete',
                            ],
                            [
                                'route' => 'spotify-playlists.index',
                                'active' => ['spotify-playlists.*'],
                                'label' => 'Spotify Archive',
                            ],
                            ['route' => 'imports.index', 'active' => ['imports.*'], 'label' => 'Sources'],
                        ];
                    @endphp
                    <nav class="archive-navigation w-full lg:w-auto" aria-label="Main Navigation">
                        <ul
                            class="grid grid-cols-2 gap-px border border-ef-line bg-ef-line sm:grid-cols-4 lg:flex lg:flex-wrap lg:justify-end">
                            @foreach ($primaryNavigation as $item)
                                @php($isActive = request()->routeIs(...$item['active']))
                                <li>
                                    <a class="flex min-h-11 items-center border-l-2 bg-ef-surface px-4 py-2 text-xs font-semibold text-ef-muted transition-colors hover:text-ef-text lg:justify-center lg:border-l-0 lg:border-b-2 lg:px-3 {{ $isActive ? 'border-ef-accent' : 'border-transparent' }}"
                                        href="{{ route($item['route'], [], false) }}"
                                        @if ($isActive) aria-current="page" @endif>{{ $item['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                    <nav class="archive-support-navigation border-t border-ef-line pt-3 lg:ml-auto lg:border-t-0 lg:pt-0"
                        aria-label="Supporting Navigation">
                        <ul class="flex flex-wrap justify-end gap-x-4 gap-y-2 text-[0.65rem] font-semibold">
                            @foreach ($secondaryNavigation as $item)
                                @php($isActive = request()->routeIs(...$item['active']))
                                <li>
                                    <a class="{{ $isActive ? 'text-ef-accent-strong' : 'text-ef-muted hover:text-ef-text' }}"
                                        href="{{ route($item['route'], [], false) }}"
                                        @if ($isActive) aria-current="page" @endif>{{ $item['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                </div>
            </header>

            <main id="main-content" class="page-enter mx-auto max-w-7xl px-5 py-6 sm:px-8 lg:px-12 lg:py-10"
                tabindex="-1">
                @if (session('success'))
                    <div class="mt-6 border-l-4 border-ef-accent bg-ef-surface px-4 py-3 text-sm text-ef-accent-soft"
                        role="status">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="mt-6 border-l-4 border-red-800 bg-ef-surface px-4 py-3 text-sm text-red-200"
                        role="alert">
                        {{ session('error') }}</div>
                @endif
                @if ($errors->any())
                    <div class="mt-6 border-l-4 border-red-800 bg-ef-surface px-4 py-3 text-sm text-red-200"
                        role="alert">
                        <ul class="list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="space-y-10 pt-10">
                    @yield('content')
                </div>
            </main>
        </div>

        @stack('scripts')
    </body>

</html>
