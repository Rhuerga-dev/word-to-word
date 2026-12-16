<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ModuleService;
use Illuminate\Http\Request;

/**
 * Modules of 100 words (plan-modulos F1). Always the logged-in learner's own progress.
 *  GET /modules → current module, its progress, the locked next one and the archive (passed / skipped).
 *  GET /modules/{n}/pack → words of module n to keep on the phone (F3); 404 when the module is locked.
 * Behind W2W_MODULES: when modules are off for this learner it answers 404, as if it did not exist.
 */
class ModuleController extends Controller
{
    public function index(Request $request, ModuleService $modules)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        return $modules->summary($user);
    }

    public function pack(Request $request, ModuleService $modules, int $module)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        $pack = $modules->pack($user, $module);
        abort_if($pack === null, 404);

        return $pack;
    }
}
