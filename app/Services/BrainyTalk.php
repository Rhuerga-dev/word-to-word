<?php

namespace App\Services;

use App\Models\SpeakingSession;
use App\Models\User;
use App\Models\UserWord;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * "Talk with Brainy": a short voice chat with the pet.
 *
 * - The AI is only called on a student turn (Brainy's opening line is fixed text, by mood and name).
 * - Limits: per student per day (pet.talk.daily_turns) and for the whole app per day (pet.talk.global_daily_turns).
 * - Talking IS care: a turn with 3+ words gives joy (XP source `brainy_talk`), using a target word of today
 *   gives food (`brainy_word`). Both follow their XP daily cap, so chatting can't be farmed for hearts.
 * - Memory: every few turns one cheap call keeps up to 3 short facts about the student (sanitized, capped).
 */
class BrainyTalk
{
    public const TIRED = 'Brainy está cansado, vuelve mañana.';

    public function __construct(
        private ClaudeService $claude,
        private PetCare $care,
        private PetService $pet,
        private SrsService $srs,
        private XpService $xp,
        private SpeakingService $speaking,
    ) {}

    /** The day the caps count (school timezone, the same for every student so the global cap is one number). */
    public static function day(): string
    {
        return now(config('vocab.timezone'))->toDateString();
    }

    /** Turns the student used today. */
    public function used(User $user): int
    {
        $row = $this->care->row($user);

        return substr((string) ($row->talk_day ?? ''), 0, 10) === self::day() ? (int) $row->talk_turns : 0;
    }

    public function left(User $user): int
    {
        return max(0, (int) config('pet.talk.daily_turns') - $this->used($user));
    }

    /** Can the student talk now? No when a daily cap is reached or the AI is off. */
    public function available(User $user): bool
    {
        return $this->claude->enabled() && $this->turnsLeft($user);
    }

    private function turnsLeft(User $user): bool
    {
        return $this->left($user) > 0
            && (int) DB::table('pets')->where('talk_day', self::day())->sum('talk_turns') < (int) config('pet.talk.global_daily_turns');
    }

    /** What the app needs before the first turn: Brainy's opening line and how many turns are left today. */
    public function info(User $user, string $name, string $mood): array
    {
        $taught = BrainyTeach::splitTaught($this->care->row($user)->taught ?? null);

        return ['opener' => self::opener($name, $mood, $taught[0] ?? null), 'left' => $this->left($user), 'limit' => (int) config('pet.talk.daily_turns')];
    }

    /** Brainy's first line (no AI): short, easy English, by its mood and its name. */
    public static function opener(string $name, string $mood, ?string $taught = null): string
    {
        // Brainy uses the last word the student taught it (6b), when it is in a good mood to chat.
        if ($taught !== null && in_array($mood, ['ok', 'happy', 'bored', 'hungry', 'messy'], true)) {
            return "Hi! It's {$name}. You taught me the word \"{$taught}\", and now I use it! How is your day going?";
        }

        return match ($mood) {
            'hungry' => "Hi! It's {$name}. I'm a little hungry for new words. What did you do today?",
            'bored' => "Hi, it's {$name}! I was so bored. Let's talk! How is your day?",
            'happy' => "Hi! {$name} here, and I'm happy to see you! How is your day going?",
            'sick' => "Hi… I don't feel great, but talking with you helps. How are you today?",
            'asleep', 'hibernating' => "Yawn… Hi! I was sleeping. What did you do today?",
            'messy' => "Hi! It's {$name}. My room is a mess, but I want to talk! How was your day?",
            default => "Hi! It's {$name}. How is your day going?",
        };
    }

    /**
     * One student turn. $messages ends with the student's message. Throws 429 when Brainy is tired (a cap),
     * RuntimeException when the AI fails (the controller turns it into a friendly 502).
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    public function turn(User $user, array $messages, ?SpeakingSession $session): array
    {
        $day = self::day();
        if (! $this->turnsLeft($user)) {
            throw new HttpException(429, self::TIRED);
        }

        $state = $this->pet->state($user);
        $row = $this->care->row($user);
        $memory = self::splitFacts($row->memory ?? null);
        $taught = BrainyTeach::splitTaught($row->taught ?? null);
        // Words the student taught Brainy (6b) go first: Brainy is proud to use them.
        $targets = array_values(array_unique(array_merge($taught, $this->targets($user))));

        // The path: until today's short chat is done, Brainy steers it to the topic of the learner's stage.
        $journey = app(JourneyService::class);
        $topic = $journey->talkTopic($user);

        $out = $this->claude->explainIn(app(SpanishService::class)->coachLang($user))
            ->brainyTalk($messages, $targets, $memory, $state['name'], $state['care']['mood'] ?? 'ok', $user->cefr_level, $taught, $topic);

        $this->count($user, $day);

        // Talking is care: only real turns (3+ words) and only the target words of today.
        $said = (string) end($messages)['content'];
        $journey->countTurn($user, $said);
        $gained = 0;
        if (self::words($said) >= (int) config('pet.talk.min_words')) {
            $gained += $this->xp->add($user, 'brainy_talk');
            $lower = mb_strtolower($said);
            $used = array_filter($out['used'], fn ($w) => in_array(mb_strtolower(trim($w)), array_map('mb_strtolower', $targets), true)
                && str_contains($lower, mb_strtolower(trim($w))));
            if ($used !== []) {
                $gained += $this->xp->add($user, 'brainy_word');
            }
        }

        $mistakes = $this->speaking->saveMistakes($user, $out['mistakes'], $session, $this->srs->today($user));

        // Memory: every few student turns, one cheap call. A failure never breaks the chat.
        $studentLines = array_values(array_map(fn ($m) => $m['content'], array_filter($messages, fn ($m) => $m['role'] === 'user')));
        $every = max(1, (int) config('pet.talk.memory_every'));
        if (count($studentLines) % $every === 0) {
            $this->remember($user, $memory, $studentLines);
        }

        return [
            'reply' => $out['reply'],
            'feedback' => $out['feedback'],
            'used' => array_values($out['used']),
            'mistakes' => $mistakes,
            'xp_gained' => $gained,
            'left' => $this->left($user),
            'limit' => (int) config('pet.talk.daily_turns'),
            'pet' => $this->pet->state($user),
        ];
    }

    /** Updates the facts Brainy remembers (sanitized and capped). */
    public function remember(User $user, array $old, array $studentLines): void
    {
        try {
            $facts = self::cleanFacts($this->claude->brainyMemory($old, $studentLines));
            if ($facts === [] && $old !== []) {
                return;   // nothing new: keep what it knew
            }
            DB::table('pets')->where('user_id', $user->id)->update(['memory' => $facts === [] ? null : implode("\n", $facts), 'updated_at' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** What may be stored: short, plain facts with nothing sensitive (no health, money, addresses, contacts…). */
    public static function cleanFacts(array $facts): array
    {
        $max = (int) config('pet.talk.memory_fact_chars', 90);
        $sensitive = '/\b(health|sick|ill|illness|doctor|hospital|clinic|medic\w*|pill\w*|pregnan\w*|disease|cancer|diabet\w*|depress\w*|anxiety|'
            .'therap\w*|surgery|money|salary|wage|debt\w*|loan\w*|bank\w*|credit|card|cash|rent|price|dollars?|pay\w*|income|tax\w*|'
            .'address|street|avenue|ave|apartment|apt|zip|lives? (in|at|on)|phone|email|e-mail|password|ssn|social security|passport|'
            .'visa|green card|immigra\w*|asylum|religio\w*|church|politic\w*|vote\w*|sex\w*|divorc\w*)\b/i';
        $out = [];
        foreach ($facts as $fact) {
            if (! is_string($fact)) {
                continue;
            }
            $fact = trim(preg_replace('/\s+/u', ' ', strip_tags($fact)), " \t-*•.\"'");
            if ($fact === '' || preg_match($sensitive, $fact) || preg_match('/[@$€£]|\d{3,}|https?:|www\./i', $fact)) {
                continue;
            }
            $fact = mb_substr($fact, 0, $max);
            if (! in_array(mb_strtolower($fact), array_map('mb_strtolower', $out), true)) {
                $out[] = $fact;
            }
            if (count($out) >= (int) config('pet.talk.memory_facts', 3)) {
                break;
            }
        }

        return $out;
    }

    /** @return string[] */
    public static function splitFacts(?string $memory): array
    {
        return self::cleanFacts(preg_split('/\R/', (string) $memory) ?: []);
    }

    public static function words(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }

    /** Words of today (new or reviewed today); if none, the latest learned. */
    private function targets(User $user): array
    {
        $today = $this->srs->today($user);
        $targets = UserWord::with('word')->where('user_id', $user->id)->whereNotNull('introduced_at')
            ->where(fn ($q) => $q->whereDate('introduced_at', $today)->orWhereDate('updated_at', today()))
            ->limit(10)->get()->pluck('word.word');
        if ($targets->isEmpty()) {
            $targets = UserWord::with('word')->where('user_id', $user->id)->whereNotNull('introduced_at')
                ->latest('introduced_at')->limit(8)->get()->pluck('word.word');
        }

        return $targets->filter()->values()->all();
    }

    private function count(User $user, string $day): void
    {
        $row = $this->care->row($user);
        $same = substr((string) ($row->talk_day ?? ''), 0, 10) === $day;
        DB::table('pets')->where('id', $row->id)->update([
            'talk_day' => $day,
            'talk_turns' => $same ? DB::raw('talk_turns + 1') : 1,
            'updated_at' => now(),
        ]);
    }
}
