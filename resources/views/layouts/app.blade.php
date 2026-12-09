<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="system">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? 'Effemeral' }}</title>
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/site.webmanifest">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet"
            href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;500;600;700&family=Noto+Serif:wght@400;600;700&display=swap">
        @php
            $vite = app(\Illuminate\Foundation\Vite::class);
            $stylesheet = parse_url($vite->asset('resources/css/app.css'), PHP_URL_PATH);
            $customStylesheet = parse_url($vite->asset('resources/scss/app.scss'), PHP_URL_PATH);
            $script = parse_url($vite->asset('resources/js/app.js'), PHP_URL_PATH);
            $themePreload = parse_url($vite->asset('resources/js/theme-preload.js'), PHP_URL_PATH);
        @endphp
        <script src="{{ $themePreload }}"></script>
        <link rel="preload" as="style" href="{{ $stylesheet }}" />
        <link rel="preload" as="style" href="{{ $customStylesheet }}" />
        <link rel="modulepreload" as="script" href="{{ $script }}" />
        <link rel="stylesheet" href="{{ $stylesheet }}" />
        <link rel="stylesheet" href="{{ $customStylesheet }}" />
        <script type="module" src="{{ $script }}"></script>
    </head>

    <body class="min-h-screen bg-ef-canvas text-ef-text antialiased">
        <div class="archive-app-shell min-h-screen border-t-2 border-ef-accent">
            <a class="sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:not-sr-only focus:bg-ef-accent focus:px-4 focus:py-3 focus:text-ef-accent-ink"
                href="#main-content">Skip to Main Content</a>
            <header class="archive-sidebar" data-sidebar>
                <button class="archive-sidebar-toggle ef-button ef-button--default ef-button--sm" type="button"
                    data-sidebar-toggle aria-expanded="false" aria-controls="archive-sidebar-panel">
                    <span aria-hidden="true">☰</span>
                    <span>Menu</span>
                </button>
                <div id="archive-sidebar-panel" class="archive-sidebar-inner" data-sidebar-panel>
                    <a class="flex w-fit shrink-0 items-center gap-3" href="{{ route('dashboard', [], false) }}">
                        <span
                            class="archive-mark inline-flex h-12 w-12 items-center justify-center border font-serif text-3xl leading-none text-ef-accent-strong"
                            aria-hidden="true">♪</span>
                        <span>
                            <span
                                class="archive-wordmark block text-sm font-semibold text-ef-accent-strong">Effemeral</span>
                            <span class="mt-1 block text-xs text-ef-muted">Listening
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
                            ['route' => 'settings.index', 'active' => ['settings.*'], 'label' => 'Settings'],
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
                    <div class="archive-sidebar-secondary">
                        <p class="archive-nav-label">More</p>
                        <nav class="archive-support-navigation border-t border-ef-line pt-3 lg:border-t-0 lg:pt-0"
                            aria-label="Supporting Navigation">
                            <ul class="grid gap-px border border-ef-line bg-ef-line text-sm font-semibold">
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
                </div>
                <button class="archive-sidebar-backdrop" type="button" data-sidebar-close tabindex="-1"
                    aria-label="Close menu"></button>
            </header>

            <main id="main-content" class="archive-workspace page-enter" tabindex="-1">
                @if (session('success'))
                    <x-ui.alert variant="success" class="mt-6">{{ session('success') }}</x-ui.alert>
                @endif
                @if (session('error'))
                    <x-ui.alert variant="error" class="mt-6">{{ session('error') }}</x-ui.alert>
                @endif
                @if ($errors->any())
                    <x-ui.alert variant="error" class="mt-6">
                        <ul class="list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-ui.alert>
                @endif

                <div class="space-y-10 pt-10">
                    @yield('content')
                </div>
            </main>
        </div>

        @stack('scripts')
    </body>

</html>
