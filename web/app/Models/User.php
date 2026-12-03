<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public const ROLES = ['admin', 'profesor', 'alumno'];

    protected $fillable = ['name', 'email', 'password', 'role'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTeacher(): bool
    {
        return $this->role === 'profesor';
    }

    /** Admin y profesor pueden crear grupos y clases. */
    public function canTeach(): bool
    {
        return $this->isAdmin() || $this->isTeacher();
    }

    public function taughtGroups(): HasMany
    {
        return $this->hasMany(StudyGroup::class, 'teacher_id');
    }

    public function memberGroups(): BelongsToMany
    {
        return $this->belongsToMany(StudyGroup::class, 'group_members')->withTimestamps();
    }
}
