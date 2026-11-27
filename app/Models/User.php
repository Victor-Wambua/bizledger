<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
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
