<?php

namespace Tests\Feature;

use App\Http\Middleware\LogSecurityEvents;
use App\Models\User;
use App\Services\InviteService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** storage/logs/security.jsonl, read by the «Seguridad» screen of the Huerga Labs panel. Tests write to a temporary file. */
class LogSecurityEventsTest extends TestCase
{
    use RefreshDatabase;

    private const IP = '203.0.113.7';

    private string $dir;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/security-log-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->file = $this->dir.'/security.jsonl';
        config(['logging.security_path' => $this->file]);
        $this->withHeaders(['CF-Connecting-IP' => self::IP, 'CF-IPCountry' => 'US', 'User-Agent' => 'TestBrowser/1.0']);
        Route::any('/_security/{status}/{rest?}', fn (int $status) => abort($status))->where('rest', '.*');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> */
    private function events(): array
    {
        $lines = is_file($this->file) ? file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

        return array_map(fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), $lines);
    }

    /** @return list<string> */
    private function types(): array
    {
        return array_column($this->events(), 'type');
    }

    private function raw(): string
    {
        return is_file($this->file) ? (string) file_get_contents($this->file) : '';
    }

    // ---------- Sign-in, password and signup of this app ----------

    public function test_a_failed_login_is_recorded_without_the_email_or_the_password(): void
    {
        User::factory()->create(['email' => 'rosa@gmail.com', 'password' => 'clave-buena-123']);
        $this->postJson('/api/auth/login', ['email' => 'rosa@gmail.com', 'password' => 'Clave-Mala-999'])->assertStatus(422);

        $event = $this->events()[0];
        $this->assertCount(1, $this->events());
        $this->assertSame(['login_failed', 'POST', '/api/auth/login', 422, 'r***@g***.com'], [$event['type'], $event['method'], $event['path'], $event['status'], $event['who']]);
        $this->assertStringNotContainsString('Clave-Mala-999', $this->raw());
        $this->assertStringNotContainsString('rosa', $this->raw());
    }

    public function test_a_password_typed_in_the_email_box_is_not_written(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'Clave-Buena-123', 'password' => 'x'])->assertStatus(422);
        $this->assertSame(['login_failed'], $this->types());
        $this->assertArrayNotHasKey('who', $this->events()[0]);
        $this->assertStringNotContainsString('lave-', $this->raw());
    }

    public function test_a_good_login_is_recorded(): void
    {
        $user = User::factory()->create(['email' => 'rosa@gmail.com', 'password' => 'clave-buena-123']);
        $this->postJson('/api/auth/login', ['email' => 'rosa@gmail.com', 'password' => 'clave-buena-123'])->assertSuccessful();

        $event = $this->events()[0];
        $this->assertSame(['login_ok'], $this->types());
        $this->assertSame('r***@g***.com', $event['who']);
        $this->assertSame((string) $user->id, $event['user']);
        $this->assertStringNotContainsString('clave-buena-123', $this->raw());
    }

    public function test_a_new_account_is_a_signup_and_a_bad_invite_is_not(): void
    {
        Notification::fake();
        app(InviteService::class)->create(5, null, 'test', 'FAMILIA');
        $body = ['name' => 'Rosa', 'email' => 'rosa@gmail.com', 'password' => 'secret-pass-123'];
        $this->postJson('/api/auth/register', $body + ['invite' => 'no-existe'])->assertStatus(422);
        $this->assertSame([], $this->types());
        $this->postJson('/api/auth/register', $body + ['invite' => 'familia'])->assertCreated();
        $this->assertSame(['signup'], $this->types());
        $this->assertSame((string) User::sole()->id, $this->events()[0]['user']);
        $this->assertStringNotContainsString('rosa', strtolower($this->raw()));
    }

    public function test_password_reset(): void
    {
        $user = User::factory()->create(['email' => 'rosa@gmail.com']);
        $new = ['email' => 'rosa@gmail.com', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'];
        $this->postJson('/api/auth/reset-password', $new + ['token' => 'falso'])->assertStatus(422);
        $this->assertSame([], $this->types());
        $this->postJson('/api/auth/reset-password', $new + ['token' => Password::createToken($user)])->assertOk();
        $this->assertSame(['password_changed'], $this->types());
        $this->assertStringNotContainsString('new-secret', $this->raw());
    }

    // ---------- The same in every app ----------

    public function test_it_is_the_outermost_middleware(): void
    {
        $this->assertSame(LogSecurityEvents::class, app(Kernel::class)->getGlobalMiddleware()[0]);
    }

    public function test_scanner_paths_are_probes(): void
    {
        $paths = ['/.env', '/wp-login.php', '/.git/config', '/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php', '/cgi-bin/x', '/a/..%2f..%2fetc/passwd'];
        foreach ($paths as $path) {
            $this->get($path);
        }
        $events = $this->events();
        $this->assertSame(array_fill(0, count($paths), 'probe'), array_column($events, 'type'));
        $this->assertSame(['/.env', '/wp-login.php'], array_slice(array_column($events, 'path'), 0, 2));
        $this->assertSame([self::IP, 'US', 'GET', 'TestBrowser/1.0'], [$events[0]['ip'], $events[0]['country'], $events[0]['method'], $events[0]['ua']]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $events[0]['id']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/', $events[0]['t']);
        $this->assertCount(count($paths), array_unique(array_column($events, 'id')));
    }

    public function test_ordinary_404_and_expired_session_are_not_recorded(): void
    {
        $this->get('/esta-pagina-no-existe')->assertNotFound();
        $this->get('/.well-known/security.txt');
        $this->getJson('/_security/401')->assertUnauthorized();
        $this->getJson('/api/me')->assertUnauthorized();
        $this->assertSame('', $this->raw());
    }

    public function test_requests_that_did_not_come_from_the_internet_are_not_recorded(): void
    {
        $this->withoutHeader('CF-Connecting-IP')->get('/.env');
        $this->withHeader('CF-Connecting-IP', 'not an ip')->get('/.env');
        $this->assertSame('', $this->raw());
    }

    public function test_429_403_and_5xx_are_recorded(): void
    {
        $this->get('/_security/429')->assertStatus(429);
        $this->get('/_security/403')->assertForbidden();
        $this->get('/_security/500')->assertStatus(500);
        $this->get('/_security/503')->assertStatus(503);
        $this->assertSame(['throttled', 'denied', 'error', 'error'], $this->types());
    }

    public function test_country_is_omitted_when_unknown_and_kept_for_tor(): void
    {
        $this->withHeader('CF-IPCountry', 'XX')->get('/.env');
        $this->withHeader('CF-IPCountry', 'T1')->get('/.env');
        $events = $this->events();
        $this->assertArrayNotHasKey('country', $events[0]);
        $this->assertSame('T1', $events[1]['country']);
    }

    public function test_the_query_string_is_never_written(): void
    {
        $this->get('/_security/403?token=SECRETO&password=SECRETO');
        $this->get('/_security/403/x%3Ftoken=SECRETO');
        $this->get('/_security/403/x%253Ftoken=SECRETO');
        $this->assertCount(3, $this->events());
        $this->assertStringNotContainsString('SECRETO', $this->raw());
        $this->assertStringNotContainsString('token', $this->raw());
    }

    public function test_codes_tokens_emails_and_addresses_in_the_path_are_replaced(): void
    {
        foreach (['K7P2M9QX', 'a1b2c3d4e5f6a7b8c9d0', '9b2f4c1e-7a53-4d2b-8f16-0c9e5d7a1b34', 'ana%40example.com', 'ana%2540example.com',
            '0x52908400098527886E0F7030069857D2E4169EE7', 'ZXhhbXBsZS10b2tlbg==', 'sbJnQwErTyUiOpAsDfGh'] as $secret) {
            $this->get('/_security/403/'.$secret.'/fin');
        }
        $this->assertSame(['/_security/403/{x}/fin'], array_values(array_unique(array_column($this->events(), 'path'))));

        $this->get('/_security/403/ajustes/cuenta-nueva/42');
        $this->assertSame('/_security/403/ajustes/cuenta-nueva/42', last($this->events())['path']);
    }

    public function test_long_texts_are_cut_and_control_characters_removed(): void
    {
        $this->withHeader('User-Agent', "Bad\x07 ".str_repeat('u', 500))->get('/_security/403/a%0Ab/'.str_repeat('corto/', 60));
        $event = $this->events()[0];
        $this->assertCount(1, $this->events());
        $this->assertStringStartsWith('/_security/403/ab/corto/', $event['path']);
        $this->assertSame([160, 160], [mb_strlen($event['path']), mb_strlen($event['ua'])]);
        $this->assertStringStartsWith('Bad u', $event['ua']);
    }

    public function test_an_unwritable_log_does_not_break_the_response(): void
    {
        config(['logging.security_path' => $this->dir.'/missing/folder/security.jsonl']);
        $this->get('/_security/403')->assertForbidden();
        $this->get('/.env')->assertNotFound();

        mkdir($this->file); // the log itself cannot be written
        config(['logging.security_path' => $this->file]);
        $this->get('/_security/403')->assertForbidden();
        rmdir($this->file);
    }

    public function test_without_a_chosen_file_tests_never_touch_the_real_log(): void
    {
        config(['logging.security_path' => null]);
        $real = storage_path('logs/security.jsonl');
        $before = is_file($real) ? filesize($real) : null;
        $this->get('/.env');
        clearstatcache();
        $this->assertSame($before, is_file($real) ? filesize($real) : null);
    }

    public function test_flood_guard_stops_after_30_a_minute_and_counts_the_rest(): void
    {
        $this->travelTo('2026-12-23 10:00:05');
        for ($i = 0; $i < 42; $i++) {
            $this->get('/.env');
        }
        $this->assertCount(30, $this->events());
        $this->get('/_security/403'); // another type of the same IP is not affected
        $this->withHeader('CF-Connecting-IP', '198.51.100.9')->get('/.env'); // nor another IP
        $this->assertCount(32, $this->events());

        $this->travelTo('2026-12-23 10:01:10');
        $this->withHeader('CF-Connecting-IP', self::IP)->get('/.env');
        $events = $this->events();
        $this->assertCount(33, $events);
        $this->assertSame(13, $events[32]['n'], '12 not written + this one');
        $this->assertArrayNotHasKey('n', $events[0]);
        $this->get('/.env');
        $this->assertArrayNotHasKey('n', $this->events()[33]);
    }

    public function test_a_burst_that_ended_is_counted_by_the_next_event_of_anyone(): void
    {
        $this->travelTo('2026-12-23 10:00:05');
        for ($i = 0; $i < 35; $i++) {
            $this->get('/.env');
        }
        $this->travelTo('2026-12-23 10:03:00');
        $this->withHeader('CF-Connecting-IP', '198.51.100.9')->get('/_security/403');
        [$burst, $new] = array_slice($this->events(), -2);
        $this->assertCount(32, $this->events());
        $this->assertSame(['probe', self::IP, 5], [$burst['type'], $burst['ip'], $burst['n']]);
        $this->assertStringContainsString('10:00:05', $burst['t']);
        $this->assertSame(['denied', '198.51.100.9'], [$new['type'], $new['ip']]);
        $this->assertCount(32, array_unique(array_column($this->events(), 'id')));
    }

    public function test_the_log_rotates_at_5_mb_and_keeps_one_old_copy(): void
    {
        file_put_contents($this->file, str_repeat('x', 5 * 1024 * 1024 + 1));
        $this->get('/.env');
        $this->assertCount(1, $this->events());
        $this->assertSame(5 * 1024 * 1024 + 1, filesize($this->dir.'/security-1.jsonl'));
    }
}
