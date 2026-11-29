<?php

namespace App\Http\Controllers;

use App\Models\MobileAppSetting;
use Illuminate\Http\Request;

class MobileAppSettingsController extends Controller
{
    private const VERSION_RULE = ['nullable', 'string', 'max:20', 'regex:/^\d+(\.\d+){0,3}$/'];

    public function edit()
    {
        $settings = MobileAppSetting::current();

        return view('mobile-app.settings', compact('settings'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'ios_store_url' => 'nullable|url|max:255',
            'android_store_url' => 'nullable|url|max:255',
            'latest_version_ios' => self::VERSION_RULE,
            'latest_version_android' => self::VERSION_RULE,
            'minimum_version_ios' => self::VERSION_RULE,
            'minimum_version_android' => self::VERSION_RULE,
            'update_message' => 'nullable|string|max:500',
        ], [
            '*.regex' => 'Use a version like 1.1.0, or leave it empty.',
        ]);

        MobileAppSetting::current()->update($validated);

        return redirect()
            ->route('mobile-app.settings.edit')
            ->with('success', 'Mobile app version settings saved.');
    }
}
