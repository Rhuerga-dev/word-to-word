<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\InvitationCode;
use App\Models\User;
use App\Services\InviteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Invitation codes that carry a course: the code is the permission, even for a course that is not open yet. */
class InviteCourseTest extends TestCase
{
    use RefreshDatabase;

    private Course $spanish;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['vocab.course_testers' => []]);
        $this->spanish = Course::create(['code' => 'es-en', 'learn' => 'es', 'from' => 'en', 'name' => 'Spanish for English speakers', 'speech_locale' => 'es-US', 'active' => false]);
    }

    private function register(string $email, string $invite, ?string $course = null)
    {
        return $this->postJson('/api/auth/register', array_filter([
            'name' => 'Coworker', 'email' => $email, 'password' => 'secret-pass-123', 'invite' => $invite, 'course' => $course,
        ]));
    }

    public function test_a_code_with_an_inactive_course_puts_the_student_in_it_with_an_english_ui(): void
    {
        app(InviteService::class)->create(5, null, 'Trabajo', 'WORK-ES', 'es-en');

        $r = $this->register('coworker@example.com', 'WORK-ES')->assertCreated();

        $this->assertSame($this->spanish->id, (int) User::whereEmail('coworker@example.com')->value('course_id'));
        $this->assertSame('es-en', $r->json('user.course.code'));
        // The UI language follows the course's "from" language: English for this course.
        $this->assertSame('en', $r->json('user.spanish.ui'));
    }

    public function test_the_codes_course_wins_over_the_one_picked_in_the_form(): void
    {
        app(InviteService::class)->create(5, null, null, 'WORK-ES', 'es-en');

        $this->register('coworker@example.com', 'WORK-ES', 'en-es')->assertCreated();

        $this->assertSame($this->spanish->id, (int) User::whereEmail('coworker@example.com')->value('course_id'));
    }

    public function test_a_code_without_course_keeps_the_old_behavior(): void
    {
        app(InviteService::class)->create(5, null, 'Familia', 'FAMILIA');

        $r = $this->register('primo@example.com', 'FAMILIA')->assertCreated();

        $this->assertSame(Course::DEFAULT_ID, (int) User::whereEmail('primo@example.com')->value('course_id'));
        $this->assertSame('es', $r->json('user.spanish.ui'));
        // The form still cannot pick a course that is switched off.
        $this->register('otro@example.com', 'FAMILIA', 'es-en')->assertUnprocessable()->assertJsonValidationErrors('course');
    }

    public function test_the_inactive_course_from_the_code_stays_visible_and_selectable(): void
    {
        app(InviteService::class)->create(5, null, null, 'WORK-ES', 'es-en');
        $this->register('coworker@example.com', 'WORK-ES')->assertCreated();
        $user = User::whereEmail('coworker@example.com')->first();
        Sanctum::actingAs($user);

        $r = $this->getJson('/api/courses')->assertOk();
        $this->assertSame('es-en', $r->json('current'));
        $this->assertSame(['en-es', 'es-en'], collect($r->json('courses'))->pluck('code')->all());

        // Switch to English and back: the code's course is still offered after leaving it.
        $this->putJson('/api/course', ['code' => 'en-es'])->assertOk()->assertJsonPath('current', 'en-es');
        $this->assertSame(['en-es', 'es-en'], collect($this->getJson('/api/courses')->json('courses'))->pluck('code')->all());
        $this->putJson('/api/course', ['code' => 'es-en'])->assertOk()->assertJsonPath('current', 'es-en');
    }

    public function test_other_students_still_do_not_see_the_inactive_course(): void
    {
        app(InviteService::class)->create(5, null, null, 'WORK-ES', 'es-en');
        app(InviteService::class)->create(5, null, null, 'FAMILIA');
        $this->register('coworker@example.com', 'WORK-ES')->assertCreated();
        $this->register('primo@example.com', 'FAMILIA')->assertCreated();
        Sanctum::actingAs(User::whereEmail('primo@example.com')->first());

        $this->assertSame(['en-es'], collect($this->getJson('/api/courses')->json('courses'))->pluck('code')->all());
        $this->putJson('/api/course', ['code' => 'es-en'])->assertStatus(422);
    }

    public function test_the_panel_command_creates_a_code_with_a_course_and_lists_the_courses(): void
    {
        $this->artisan('invites', ['action' => 'create', '--uses' => 3, '--note' => 'Trabajo', '--code' => 'work-es', '--course' => 'es-en'])
            ->expectsOutputToContain('"course":"es-en"')->assertSuccessful();
        $this->assertSame($this->spanish->id, (int) InvitationCode::where('code', 'WORK-ES')->value('course_id'));

        $this->artisan('invites', ['action' => 'create', '--uses' => 1, '--code' => 'SIN-CURSO'])
            ->expectsOutputToContain('"course":null')->assertSuccessful();
        $this->assertNull(InvitationCode::where('code', 'SIN-CURSO')->value('course_id'));

        $this->artisan('invites', ['action' => 'list'])
            ->expectsOutputToContain('"courses":[{"code":"en-es","name":"Inglés para hispanohablantes","active":true},{"code":"es-en","name":"Spanish for English speakers","active":false}]')
            ->assertSuccessful();

        $this->artisan('invites', ['action' => 'create', '--uses' => 1, '--course' => 'xx-yy'])
            ->expectsOutputToContain('Ese curso no existe.')->assertFailed();
        $this->assertSame(2, InvitationCode::count());
    }
}
