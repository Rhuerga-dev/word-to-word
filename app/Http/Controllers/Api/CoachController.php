<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CoachService;
use App\Services\ModuleService;
use Illuminate\Http\Request;

/**
 * Weekly coach (plan-modulos F7). GET /coach → the logged-in learner's latest report (never anyone else's).
 * 404 when modules are off for this learner (as if it did not exist); 204 when there is no report yet.
 */
class CoachController extends Controller
{
    public function __invoke(Request $request, ModuleService $modules, CoachService $coach)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        $report = $coach->latest($user);

        return $report === null ? response()->noContent() : response()->json($report);
    }
}
