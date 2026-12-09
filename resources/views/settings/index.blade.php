@extends('layouts.app', ['title' => 'Settings · Effemeral'])

@section('content')
    <header class="archive-page-header">
        <p class="archive-kicker">Effemeral</p>
        <h1 class="archive-page-title">Settings</h1>
        <p class="archive-page-intro">Choose how Effemeral looks in this browser. Your preference stays local and does not
            change your listening data.</p>
    </header>

    <section class="settings-panel" aria-labelledby="appearance-settings">
        <div>
            <p class="archive-kicker">Appearance</p>
            <h2 id="appearance-settings">Theme</h2>
            <p>System follows your device preference. Light and dark can be selected explicitly.</p>
        </div>
        <button class="theme-toggle settings-theme-toggle ef-button ef-button--ghost" type="button" data-theme-toggle
            aria-label="Theme: System">
            <span aria-hidden="true" data-theme-icon>◐</span>
            <span data-theme-label>Theme: System</span>
        </button>
    </section>
@endsection
