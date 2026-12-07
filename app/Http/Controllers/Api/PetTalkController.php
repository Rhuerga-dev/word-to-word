<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SpeakingSession;
use App\Services\BrainyTalk;
use App\Services\ClaudeService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** POST /pet/talk: one student turn of "Talk with Brainy" (fixed inputs; always the logged-in student's pet). */
class PetTalkController extends Controller
{
    public function __invoke(Request $request, BrainyTalk $talk, ClaudeService $claude)
    {
        abort_unless($claude->enabled(), 503, 'Brainy no puede hablar ahora. Inténtalo más tarde.');
        $max = (int) config('pet.talk.max_history');
        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:'.$max],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:'.(int) config('pet.talk.max_message_chars')],
            'session_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        // AI only on a student turn: the last message must be the student's.
        $messages = array_map(fn ($m) => ['role' => $m['role'], 'content' => trim($m['content'])], array_values($data['messages']));
        abort_unless(end($messages)['role'] === 'user' && end($messages)['content'] !== '', 422, 'Di algo para que Brainy conteste.');

        $user = $request->user();
        // The student's own speaking session (another student's is ignored).
        $session = isset($data['session_id']) ? SpeakingSession::where('user_id', $user->id)->find($data['session_id']) : null;

        try {
            return $talk->turn($user, $messages, $session);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage(), 'left' => 0], $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            abort(502, 'Brainy no te oyó bien. Intenta otra vez.');
        }
    }
}
