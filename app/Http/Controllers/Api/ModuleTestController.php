<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ModuleService;
use App\Services\ModuleTest;
use App\Services\PronunciationService;
use App\Support\CurrentCourse;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Throwable;

/**
 * Spoken module test (plan-modulos F5). Always the logged-in learner's own course and tests.
 *  POST /modules/{n}/test → {token, words: [{id, translation}]…}; 404 when module n can't be tested now.
 *  POST /modules/{n}/test/answer {token, word_id, heard | audio} → right/wrong + feedback; the last one adds the score.
 * Audio is only transcribed by the local Whisper, as in speak-review. Behind W2W_MODULES: 404 when off.
 */
class ModuleTestController extends Controller
{
    public function start(Request $request, ModuleService $modules, ModuleTest $tests, int $module)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        $test = $tests->start($user, $module);
        abort_if($test === null, 404, 'Ese módulo no tiene prueba ahora.');

        return $test;
    }

    public function answer(Request $request, ModuleService $modules, ModuleTest $tests, PronunciationService $pron, int $module)
    {
        $user = $request->user();
        abort_unless($modules->enabledFor($user), 404);

        $max = (int) config('modules.speak_review.max_answer_chars', 400);
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'word_id' => ['required', 'integer', 'min:1'],
            'audio' => ['sometimes', 'file', 'max:2048'],
            'heard' => ['sometimes', 'nullable', 'string', 'max:'.$max],
        ]);

        if ($request->hasFile('audio')) {
            abort_unless($pron->whisperUp(), 503, 'No te podemos oír ahora. Intenta en un rato.');
            try {
                $heard = $pron->whisper($request->file('audio')->get(), app(CurrentCourse::class)->speechLocale())['text'];
            } catch (Throwable $e) {
                report($e);
                abort(502, 'No te oímos bien. Intenta otra vez.');
            }
        } else {
            $heard = (string) ($data['heard'] ?? '');
        }
        $heard = trim(mb_substr(preg_replace('/\s+/u', ' ', $heard), 0, $max));
        if ($heard === '') {
            // Nothing heard: it is not an answer, the learner can try that word again.
            return ['heard' => '', 'silent' => true];
        }

        try {
            $out = $tests->answer($user, $module, strtolower($data['token']), (int) $data['word_id'], $heard);
        } catch (LockTimeoutException) {
            abort(429, 'Espera un momento e intenta otra vez.');
        }

        return response()->json($out['body'], $out['status']);
    }
}
