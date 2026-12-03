<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyGroup extends Model
{
    protected $fillable = ['name', 'code', 'teacher_id'];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members')->withTimestamps();
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    /** ¿Este usuario puede administrar el grupo? (su profesor o un admin) */
    public function isManagedBy(User $user): bool
    {
        return $user->isAdmin() || $this->teacher_id === $user->id;
    }

    /** ¿Este usuario puede ver el grupo? (administra o es alumno inscrito) */
    public function canBeSeenBy(User $user): bool
    {
        return $this->isManagedBy($user) || $this->members()->whereKey($user->id)->exists();
    }
}
