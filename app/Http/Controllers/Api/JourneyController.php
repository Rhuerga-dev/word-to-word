<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\JourneyService;
use App\Services\JourneySuggestions;
use App\Services\JourneyTest;
use App\Services\SrsService;
use Illuminate\Http\Request;

/**
 * The 0-100 path (docs/contrato-camino.md). 404 without modules or in another course: the app keeps its 5 tabs.
 * Always the logged-in learner. The answers of a test go to LookController with `test=<id>`.
 */
class JourneyController extends Controller
{
    public function __construct(private JourneyService $journey) {}

    public function show(Request $request)
    {
        abort_unless($this->journey->enabledFor($request->user()), 404);

        return $this->journey->show($request->user());
    }

    public function startTest(Request $request, JourneyTest $tests)
    {
        abort_unless($this->journey->enabledFor($request->user()), 404);
        $test = $tests->start($request->user());
        abort_if($test === null, 422, 'Todavía no puedes hacer la prueba. Practica un poco más.');

        return $test;
    }

    public function finishTest(Request $request, string $id, JourneyTest $tests)
    {
        abort_unless($this->journey->enabledFor($request->user()), 404);

        return $tests->finish($request->user(), $id);
    }

    public function suggestion(Request $request, JourneySuggestions $suggestions, SrsService $srs)
    {
        $user = $request->user();
        abort_unless($this->journey->enabledFor($user), 404);
        $data = $request->validate(['id' => ['required', 'string', 'max:80'], 'accept' => ['required', 'boolean']]);
        $suggestions->answer($user, $data['id'], $request->boolean('accept'), $this->journey->show($user)['suggestion'], $srs->today($user));

        return $this->journey->show($user);
    }
}
