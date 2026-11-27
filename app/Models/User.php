<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $email
 * @property string $name
 * @property string|null $totp_secret
 * @property Carbon|null $totp_confirmed_at
 * @property int $totp_last_step
 * @property int $mfa_failures
 * @property Carbon|null $mfa_locked_until
 */
class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'totp_secret'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'totp_secret' => 'encrypted', 'totp_confirmed_at' => 'datetime', 'mfa_locked_until' => 'datetime'];
    }

    /** @return BelongsToMany<Business, $this, Pivot&object{role: string}> */
    public function businesses(): BelongsToMany
    {
        // @phpstan-ignore return.type (the 'role' pivot column is declared in the docblock)
        return $this->belongsToMany(Business::class)->withPivot('role')->withTimestamps();
    }

    public function roleIn(Business|int $b): ?string
    {
        $id = $b instanceof Business ? $b->id : $b;

        return $this->businesses()->where('businesses.id', $id)->first()?->pivot->role;
    }
}
