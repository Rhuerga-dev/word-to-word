<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes security events (sign-ins, failed sign-ins, 429, 403, scanners, 5xx) as JSON lines in
 * storage/logs/security.jsonl. The Huerga Labs panel reads that file for its «Seguridad» screen.
 *
 * The same class lives in every Huerga Labs app: only the constants of the "Per app" block change.
 * Fix a bug here → fix it in all of them.
 *
 * - Global and OUTERMOST middleware: it sees the final response of everything inside, also of middleware that stops
 *   the request and of exceptions already turned into a 4xx/5xx page.
 * - Only internet traffic (requests with CF-Connecting-IP). It never breaks a request: every step is in a try/catch.
 * - Never written: passwords, codes, tokens, cookies, the body, the query string or a full email.
 */
class LogSecurityEvents
{
    // ---------- Per app ----------

    /**
     * What to look at on each route ("METHOD path"):
     * - does: sign-in, signup or password (= a password is changed or reset).
     * - token: the answer 200/201 IS the sign-in (API). Without it, only a real session login counts, so
     *   «password right, now the code» is not a sign-in yet.
     * - pending: JSON keys of a half-way answer, neither a success nor a failure.
     * - failed: 4xx statuses that here do mean a wrong credential. when: only with these input values.
     */
    private const ROUTES = [
        'POST api/auth/login' => ['does' => 'sign-in', 'token' => true],
        'POST api/auth/register' => ['does' => 'signup'],
        'POST api/auth/reset-password' => ['does' => 'password'],
    ];

    /** The table of people: a row created or a password changed during one of those requests is the proof. */
    private const ACCOUNT_MODEL = User::class;

    /** Extra guards (besides the default one) => prefix of their user id. */
    private const GUARDS = [];

    /** Session key with the account id, for apps that do not use a Laravel guard. */
    private const SESSION_USER = null;

    // ---------- The same in every app ----------

    private const MAX_BYTES = 5 * 1024 * 1024;

    /** Lines per minute for one type + IP. After that they are only counted, and a later line carries the count in `n`. */
    private const MAX_PER_MINUTE = 30;

    /** Type + IP pairs remembered by the flood guard. */
    private const MAX_TRACKED = 300;

    /** 4xx answers that are not a wrong credential: 403, 419 and 429 have their own type, the others are not a try. */
    private const NOT_A_FAILURE = [403, 404, 405, 410, 419, 429];

    /** Route parameters that are secret or personal whatever they look like. */
    private const SECRET_PARAMETERS = ['token', 'code', 'hash', 'secret', 'signature', 'invite', 'invitation', 'email', 'address'];

    /** Paths no app of ours has and scanners try (hidden files, WordPress, PHP files, admin tools, traversal). */
    private const PROBE = '~(?:^|/)\.(?!well-known(?:/|$))[^/]|\.\.[/\\\\]|(?<!/index)\.(?:php\d?|phtml)(?:/|$)'
        .'|\.(?:aspx?|jspx?|cgi|sql|bak)$|/etc/passwd|vendor/phpunit'
        .'|(?:^|/)(?:wp-|(?:wordpress|xmlrpc|phpmyadmin|pma|cgi-bin|actuator|_ignition|_profiler|boaform|hnap1|solr|server-status)(?:/|$))~i';

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->watch($request);
        } catch (Throwable) {
            // Statistics can never take the app down.
        }

        $response = $next($request);

        try {
            if ($event = $this->event($request, $response)) {
                $request->attributes->set('security.event', $event);
                // Hanging up before reading the answer must not leave a try unrecorded.
                ignore_user_abort(true);
            }
        } catch (Throwable) {
            // Same: never break the response.
        }

        return $response;
    }

    /** After the response was sent: the only part that touches the disk. */
    public function terminate(Request $request, Response $response): void
    {
        try {
            $event = $request->attributes->get('security.event');
            $file = $this->file();
            if (is_array($event) && $file !== null) {
                $this->write($file, $event);
            }
        } catch (Throwable) {
            // An unwritable log is not the visitor's problem.
        }
    }

    /** Tests never write to the real log: they must choose a file with config('logging.security_path'). */
    private function file(): ?string
    {
        return config('logging.security_path') ?? (app()->runningUnitTests() ? null : storage_path('logs/security.jsonl'));
    }

    // ---------- What happened ----------

    /** On the routes of the map: notes a real sign-in, a new account or a changed password while the request runs. */
    private function watch(Request $request): void
    {
        if ($this->ip($request) === null || $this->rule($request) === null) {
            return;
        }
        Event::listen(Login::class, function (Login $event) use ($request) {
            $request->attributes->set('security.login', $event);
        });
        Event::listen('eloquent.created: '.self::ACCOUNT_MODEL, function ($account) use ($request) {
            $request->attributes->set('security.created', $account);
        });
        Event::listen('eloquent.updated: '.self::ACCOUNT_MODEL, function ($account) use ($request) {
            if ($account->wasChanged('password')) {
                $request->attributes->set('security.password', $account);
            }
        });
    }

    /** @return array<string, mixed>|null the line to write, without its id */
    private function event(Request $request, Response $response): ?array
    {
        $ip = $this->ip($request);
        if ($ip === null) {
            return null;
        }
        $status = $response->getStatusCode();
        $rule = $this->rule($request);
        $type = $this->type($request, $response, $status, $rule);
        if ($type === null) {
            return null;
        }

        $country = strtoupper((string) $request->headers->get('CF-IPCountry'));
        $signIn = in_array($type, ['login_ok', 'login_failed'], true);

        return array_filter([
            't' => now()->toIso8601String(),
            'type' => $type,
            'ip' => $ip,
            'country' => preg_match('/^(?:[A-Z]{2}|T1)$/', $country) && $country !== 'XX' ? $country : null,
            'method' => $request->getMethod(),
            'path' => $this->safePath($request),
            'status' => $status,
            'ua' => mb_substr($this->clean((string) $request->userAgent()), 0, 160),
            'user' => $this->userId($request, $response, $type),
            'who' => $signIn ? $this->who($request) : null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /** @param array<string, mixed>|null $rule */
    private function type(Request $request, Response $response, int $status, ?array $rule): ?string
    {
        if ($status === 429) {
            return 'throttled';
        }
        if (preg_match(self::PROBE, $this->decodedPath($request)) === 1) {
            return 'probe';
        }
        if ($status >= 500) {
            return 'error';
        }
        if ($status === 403) {
            return 'denied';
        }
        if ($rule === null) {
            return null;
        }
        if ($status < 400 && $request->attributes->has('security.password') && $rule['does'] === 'password') {
            return 'password_changed';
        }
        if ($status < 400 && $request->attributes->has('security.created')) {
            return 'signup';
        }
        if ($rule['does'] !== 'sign-in') {
            return null;
        }
        if ($status === 419) {
            return 'denied';
        }
        if ($request->attributes->has('security.login')) {
            return 'login_ok';
        }
        // Half-way answers («now the code», «tell me your name») are neither a success nor a failure.
        $json = $response instanceof JsonResponse ? $response->getData(true) : null;
        foreach ($rule['pending'] ?? [] as $key) {
            if (is_array($json) && ! empty($json[$key])) {
                return null;
            }
        }
        if (($rule['token'] ?? false) && in_array($status, [200, 201], true)) {
            return 'login_ok';
        }
        $failed = $status >= 400
            ? ! in_array($status, array_diff(self::NOT_A_FAILURE, $rule['failed'] ?? []), true)
            : $status >= 300 && $this->hasFlashedError($request);

        return $failed ? 'login_failed' : null;
    }

    /**
     * The rule of the map for this request, if any. `when` limits it to requests with those input values.
     *
     * @return array<string, mixed>|null
     */
    private function rule(Request $request): ?array
    {
        foreach (self::ROUTES as $route => $rule) {
            [$method, $path] = explode(' ', $route, 2);
            if ($request->getMethod() !== $method || ! $request->is($path)) {
                continue;
            }
            foreach ($rule['when'] ?? [] as $field => $value) {
                if ($request->input($field) !== $value) {
                    return null;
                }
            }

            return $rule;
        }

        return null;
    }

    /** Web forms fail with a redirect: errors flashed by THIS request (the session drops the older ones when saved). */
    private function hasFlashedError(Request $request): bool
    {
        return $request->hasSession() && ($request->session()->has('errors') || $request->session()->has('error'));
    }

    // ---------- Who ----------

    private function ip(Request $request): ?string
    {
        return filter_var((string) $request->headers->get('CF-Connecting-IP'), FILTER_VALIDATE_IP) ?: null;
    }

    private function userId(Request $request, Response $response, string $type): ?string
    {
        try {
            if ($login = $request->attributes->get('security.login')) {
                return (self::GUARDS[$login->guard] ?? '').$login->user->getAuthIdentifier();
            }
            $account = $request->attributes->get('security.created') ?? $request->attributes->get('security.password');
            if ($account !== null && in_array($type, ['signup', 'password_changed'], true)) {
                return (string) $account->getKey();
            }
            if ($type === 'login_ok' && $response instanceof JsonResponse && is_scalar($id = data_get($response->getData(true), 'user.id'))) {
                return (string) $id;
            }
            if ($user = $request->user()) {
                return (string) $user->getAuthIdentifier();
            }
            foreach (self::GUARDS as $guard => $prefix) {
                if ($user = Auth::guard($guard)->user()) {
                    return $prefix.$user->getAuthIdentifier();
                }
            }
            if (self::SESSION_USER !== null && $request->hasSession() && is_scalar($id = $request->session()->get(self::SESSION_USER))) {
                return (string) $id;
            }
        } catch (Throwable) {
            // With the database down a 5xx is still worth its line, without the user.
        }

        return null;
    }

    /** The email that was typed (or the one of the account that signed in), masked: r***@g***.com */
    private function who(Request $request): ?string
    {
        $typed = $request->input('email');
        $email = is_string($typed) && $typed !== '' ? $typed : $request->attributes->get('security.login')?->user?->getAttribute('email');

        // Anything that is not an email is left out: people type their password in the wrong box.
        if (! is_string($email) || ! filter_var($email = trim($email), FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $at = (int) strrpos($email, '@');
        $domain = substr($email, $at + 1);
        $dot = strrpos($domain, '.');

        return mb_strtolower($email[0].'***@'.$domain[0].'***'.($dot === false ? '' : substr($domain, $dot)));
    }

    // ---------- Path ----------

    private function clean(string $text): string
    {
        return trim((string) preg_replace('/\p{C}+/u', '', mb_scrub(substr($text, 0, 2000), 'UTF-8')));
    }

    /** Without the query string, also when its «?» comes encoded (once or twice). */
    private function decodedPath(Request $request): string
    {
        $path = substr(explode('?', $request->getRequestUri(), 2)[0], 0, 2000);
        for ($i = 0; $i < 3 && str_contains($path, '%'); $i++) {
            $path = rawurldecode($path);
        }

        return '/'.ltrim($this->clean(explode('?', $path, 2)[0]), '/');
    }

    /** The path with codes, tokens, addresses and emails replaced by {x}. */
    private function safePath(Request $request): string
    {
        $secret = [];
        try {
            foreach ($request->route()?->originalParameters() ?? [] as $name => $value) {
                if (in_array($name, self::SECRET_PARAMETERS, true)) {
                    $secret[] = rawurldecode((string) $value);
                }
            }
        } catch (Throwable) {
            // No matched route: the shape of each segment decides.
        }
        $segments = array_map(
            fn (string $segment) => in_array($segment, $secret, true) || $this->isOpaque($segment) ? '{x}' : $segment,
            explode('/', $this->decodedPath($request)),
        );

        return mb_substr(implode('/', $segments), 0, 160);
    }

    /** Does it look like a code or a token rather than a word or a short number? In doubt, yes. */
    private function isOpaque(string $segment): bool
    {
        if (preg_match('/[@=%&]|^0x[0-9a-f]{8}/i', $segment)) {
            return true;
        }
        foreach (preg_split('/[^\pL\pN]+/u', $segment) ?: [] as $chunk) {
            $length = mb_strlen($chunk);
            $digit = preg_match('/\d/', $chunk) === 1;
            if ($length >= 24
                || ($length >= 12 && preg_match('/\p{Ll}/u', $chunk) && preg_match('/.\p{Lu}/u', $chunk))
                || ($length >= 8 && $digit)
                || ($length >= 6 && $digit && preg_match('/^[A-Z0-9]+$/', $chunk))) {
                return true;
            }
        }

        return false;
    }

    // ---------- File ----------

    /** @param array<string, mixed> $event */
    private function write(string $file, array $event): void
    {
        // A small file next to the log keeps the counters; its lock also covers the rotation.
        $handle = @fopen(preg_replace('/\.jsonl$/', '', $file).'-state.json', 'c+');
        if ($handle === false) {
            return;
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                return;
            }
            $state = json_decode((string) stream_get_contents($handle), true);
            [$events, $state] = $this->floodGuard($event, is_array($state) ? $state : [], intdiv(now()->getTimestamp(), 60));

            if ($events !== []) {
                clearstatcache(true, $file);
                if (is_file($file) && filesize($file) > self::MAX_BYTES) {
                    @rename($file, preg_replace('/\.jsonl$/', '-1.jsonl', $file));
                }
                $lines = array_map(fn (array $line) => $this->encode($line), $events);
                @file_put_contents($file, implode('', $lines), FILE_APPEND | LOCK_EX);
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        } finally {
            fclose($handle); // also frees the lock
        }
    }

    /**
     * State: "type|ip" => [minute, lines this minute, not written, last event not written].
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, array{0: int, 1: int, 2: int, 3: array<string, mixed>|null}>  $state
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>} the lines to write now and the new state
     */
    private function floodGuard(array $event, array $state, int $minute): array
    {
        $key = $event['type'].'|'.$event['ip'];
        [$since, $count, $skipped] = $state[$key] ?? [$minute, 0, 0];

        if ($since === $minute && $count >= self::MAX_PER_MINUTE) {
            $state[$key] = [$minute, $count, $skipped + 1, $event];

            return [[], $state];
        }
        $lines = [];
        if ($since !== $minute) {
            [$count, $event['n']] = [0, $skipped + 1];
        }
        unset($state[$key]); // back at the end: the first ones are the oldest
        // Bursts of other visitors that already ended: one line with what was not written, or nobody would ever know.
        foreach ($state as $other => [$otherMinute, , $otherSkipped, $last]) {
            if ($otherMinute !== $minute) {
                unset($state[$other]);
                if ($otherSkipped > 0 && is_array($last)) {
                    $lines[] = ['n' => $otherSkipped] + $last;
                }
            }
        }
        $state[$key] = [$minute, $count + 1, 0, null];
        $lines[] = $event;

        return [$lines, array_slice($state, -self::MAX_TRACKED, null, true)];
    }

    /** @param array<string, mixed> $event */
    private function encode(array $event): string
    {
        $n = $event['n'] ?? 1;
        unset($event['n']);
        $line = ['t' => $event['t'], 'id' => bin2hex(random_bytes(8))] + $event + ($n > 1 ? ['n' => $n] : []);

        return json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
    }
}
