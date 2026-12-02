<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Serves application preferences.
 */
class SettingsController extends Controller
{
    /**
     * Show the application settings.
     *
     * @return View The settings page.
     */
    public function index(): View
    {
        return view('settings.index');
    }
}
