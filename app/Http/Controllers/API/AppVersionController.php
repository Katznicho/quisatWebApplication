<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\MobileAppSetting;
use Illuminate\Http\JsonResponse;

/**
 * Public version policy for the mobile app force-update gate.
 * Managed by super admins at /mobile-app/settings.
 */
class AppVersionController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => MobileAppSetting::current()->toAppPayload(),
        ]);
    }
}
