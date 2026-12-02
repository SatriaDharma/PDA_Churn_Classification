<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public const ROLE_ANALIS = 'analis';
    public const ROLE_MANAJER = 'manajer';

    protected $primaryKey = 'user_id';
    public const UPDATED_AT = null;

    protected $fillable = ['name', 'email', 'password_hash', 'role'];
    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return ['password_hash' => 'hashed', 'created_at' => 'datetime'];
    }

    /** Kolom password mengikuti ERD (password_hash), bukan bawaan Laravel (password). */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** ERD tidak memiliki kolom remember_token, jadi fitur "ingat saya" dimatikan. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function isAnalis(): bool
    {
        return $this->role === self::ROLE_ANALIS;
    }

    public function roleLabel(): string
    {
        return $this->isAnalis() ? 'Analis Data' : 'Manajer Bank';
    }

    public function datasets(): HasMany
    {
        return $this->hasMany(Dataset::class, 'user_id');
    }
}
