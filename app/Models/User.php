<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\PasskeyAuthenticatable;

/**
 * @property int $user_id
 * @property int|null $department_id
 * @property string $person_key
 * @property string|null $student_number
 * @property string $email
 * @property string $display_name
 * @property string $role_code
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $last_totp_step
 * @property bool $is_active
 * @property bool $must_change_password
 * @property int $session_epoch
 * @property Carbon|null $last_login_at_utc
 * @property Carbon $created_at_utc
 * @property Carbon $updated_at_utc
 * @property string $row_version
 * @property Carbon|null $notifications_last_seen_at_utc
 */
#[Fillable(['display_name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const CREATED_AT = 'created_at_utc';

    public const UPDATED_AT = 'updated_at_utc';

    /**
     * BAKAS users table primary key.
     */
    protected $primaryKey = 'user_id';

    /**
     * The users table has no remember_token column; remember-me cookies are
     * deliberately disabled (idle + absolute session limits instead).
     */
    protected $rememberTokenName = '';

    /**
     * Passkeys belong to users through the explicit user_id column (the
     * Eloquent default would derive user_user_id from the user_id key name).
     *
     * @return HasMany<Passkey, $this>
     */
    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class, 'user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at_utc' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_totp_step' => 'integer',
            'session_epoch' => 'integer',
        ];
    }
}
