<?php

namespace App\Http\Controllers;

use App\Models\MarzPaySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MarzPaySettingsController extends Controller
{
    public function edit()
    {
        $this->authorizeSuperAdmin();

        $settings = MarzPaySetting::current();

        return view('marzpay.settings', compact('settings'));
    }

    public function update(Request $request)
    {
        $this->authorizeSuperAdmin();

        $validated = $request->validate([
            'mobile_money_charge_type' => 'required|in:fixed,percent',
            'mobile_money_charge_value' => 'required|numeric|min:0',
            'card_charge_type' => 'required|in:fixed,percent',
            'card_charge_value' => 'required|numeric|min:0',
            'marzpay_api_key' => 'nullable|string|max:4000',
            'marzpay_api_secret' => 'nullable|string|max:4000',
        ]);

        if ($validated['mobile_money_charge_type'] === 'percent' && $validated['mobile_money_charge_value'] > 100) {
            return back()->withInput($this->safeInput($request))->withErrors([
                'mobile_money_charge_value' => 'Mobile money percentage charge cannot exceed 100%.',
            ]);
        }

        if ($validated['card_charge_type'] === 'percent' && $validated['card_charge_value'] > 100) {
            return back()->withInput($this->safeInput($request))->withErrors([
                'card_charge_value' => 'Card percentage charge cannot exceed 100%.',
            ]);
        }

        $settings = MarzPaySetting::current();
        $settings->fill([
            'mobile_money_charge_type' => $validated['mobile_money_charge_type'],
            'mobile_money_charge_value' => $validated['mobile_money_charge_value'],
            'card_charge_type' => $validated['card_charge_type'],
            'card_charge_value' => $validated['card_charge_value'],
        ]);

        $apiKey = trim((string) ($validated['marzpay_api_key'] ?? ''));
        $apiSecret = trim((string) ($validated['marzpay_api_secret'] ?? ''));

        if (($apiKey === '') xor ($apiSecret === '')) {
            return back()->withInput($this->safeInput($request))->withErrors([
                'marzpay_api_key' => 'Paste the API key and the API secret together. Leave both empty to keep the saved key.',
            ]);
        }

        if ($apiKey !== '' && $apiSecret !== '') {
            $settings->marzpay_api_key = $apiKey;
            $settings->marzpay_api_secret = $apiSecret;
        }

        $settings->save();

        return redirect()
            ->route('marzpay.settings.edit')
            ->with('success', $apiKey !== ''
                ? 'MarzPay settings updated. The new API key is saved and is not shown on this page.'
                : 'MarzPay settings updated successfully.');
    }

    protected function authorizeSuperAdmin(): void
    {
        if (! Auth::check() || (int) Auth::user()->business_id !== 1) {
            abort(403, 'Only super administrators can manage MarzPay settings.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function safeInput(Request $request): array
    {
        return $request->except([
            'marzpay_api_key',
            'marzpay_api_secret',
        ]);
    }
}
