<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, HasPushSubscriptions, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'daily_new',
        'freelance_pack', 'family', 'reminder_enabled', 'reminder_time', 'timezone', 'speaking_goal', 'xp_goal',
        'profession', 'goal',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_study_day' => 'date',
            'last_reminded_on' => 'date',
            'freelance_pack' => 'boolean',
            'reminder_enabled' => 'boolean',
            'reminder_auto' => 'boolean',
            'streak_freezes' => 'integer',
            'daily_new_auto' => 'boolean',
        ];
    }

    /** El curso que estudia (qué idioma aprende). No se puede fijar desde fuera: no está en `$fillable`. */
    public function course(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function userWords(): HasMany
    {
        return $this->hasMany(UserWord::class);
    }

    /** Lo que la app necesita saber del usuario. */
    public function profile(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'demo' => \App\Services\DemoService::isDemo($this),
            'daily_new' => $this->daily_new,
            'cefr_level' => $this->cefr_level,
            // El curso que estudia (qué aprende y desde qué idioma). Una app antigua lo ignora.
            'course' => ($c = $this->course ?? Course::find(Course::DEFAULT_ID)) ? ['code' => $c->code, 'name' => $c->name, 'learn' => $c->learn, 'from' => $c->from] : null,
            'freelance_pack' => (bool) $this->freelance_pack,
            'family' => $this->family,
            'profession' => $this->profession,
            'goal' => $this->goal,
            'xp_goal' => (int) ($this->xp_goal ?: 100),
            'league_visible' => (bool) ($this->league_visible ?? true),
            'xp_total' => (int) $this->xp_total,
            'speaking_goal' => (int) ($this->speaking_goal ?: config('speaking.default_goal', 5)),
            'reminder' => [
                'enabled' => (bool) $this->reminder_enabled,
                'time' => $this->reminder_time,
                'timezone' => $this->timezone,
                // Automático: llega a su hora habitual de práctica (usual_time = null si aún no hay datos).
                'auto' => (bool) $this->reminder_auto,
                'usual_time' => $this->reminder_auto ? app(\App\Services\ReminderService::class)->usualTime($this) : null,
            ],
            'spanish' => app(\App\Services\SpanishService::class)->summary($this),
            // Experimento A/B: true = Modo Brainy encendido por defecto. null = sin experimento (la app sigue como siempre).
            'brainy_default' => app(\App\Services\BrainyExperiment::class)->default($this),
        ];
    }
}
