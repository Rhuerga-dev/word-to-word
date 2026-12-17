<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ModuleService;
use App\Services\PaceService;
use Illuminate\Http\Request;

/**
 * Adaptive pace (plan-modulos F6). Always the logged-in learner's own data.
 *  GET /pace → daily_new, automatic on/off, limits and the last change with its reason (for the in-app notice).
 * Changing it goes through PUT /settings (daily_new, daily_new_auto).
 * Behind W2W_MODULES: when modules are off for this learner it answers 404, as if it did not exist.
 */
class PaceController extends Controller
{
    public function show(Request $request, ModuleService $modules, PaceService $pace)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        return $pace->summary($user);
    }
}
