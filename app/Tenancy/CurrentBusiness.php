<?php

namespace App\Tenancy;

use App\Models\Business;
use App\Models\User;

/** Request-scoped holder of the active tenant and acting user's role. */
class CurrentBusiness
{
    private ?Business $business = null;

    private ?string $role = null;

    private ?User $user = null;

    private bool $readOnly = false;

    public function set(Business $b, ?User $u, ?string $role, bool $readOnly = false): void
    {
        $this->readOnly = $readOnly;
        $this->business = $b;
        $this->user = $u;
        $this->role = $role;
    }

    public function clear(): void
    {
        $this->business = $this->user = $this->role = null;
    }

    public function business(): ?Business
    {
        return $this->business;
    }

    public function id(): ?int
    {
        return $this->business?->id;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function role(): ?string
    {
        return $this->role;
    }

    public function can(string $permission): bool
    {
        if ($this->role === null || ! in_array($permission, config('roles.'.$this->role, []), true)) {
            return false;
        }

        return ! $this->readOnly || in_array($permission, config('roles.viewer'), true);
    }
}
