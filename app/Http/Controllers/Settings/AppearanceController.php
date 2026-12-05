<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\SettingsScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppearanceController extends Controller
{
    /**
     * Show the user's appearance settings page.
     */
    public function edit(Request $request): Response
    {
        $scope = SettingsScope::normalize($request->route('settingsScope'));

        return Inertia::render('Settings/Appearance', [
            'settingsScope' => $scope,
            'settingsBaseUrl' => SettingsScope::baseUrl($scope),
        ]);
    }
}
