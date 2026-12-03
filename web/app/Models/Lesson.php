<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lesson extends Model
{
    public const SCHEDULED = 'programada';
    public const LIVE = 'en_vivo';
    public const FINISHED = 'terminada';

    protected $fillable = ['study_group_id', 'title', 'status', 'live_slot', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(StudyGroup::class, 'study_group_id');
    }

    public function isLive(): bool
    {
        return $this->status === self::LIVE;
    }

    /**
     * Rol que tendrá esta persona DENTRO de esta clase: 'profesor', 'alumno' o null (sin acceso).
     * El rol se calcula por clase: un profesor es "alumno" en la clase de otro profesor... y
     * no entra si no pertenece al grupo.
     */
    public function roleFor(User $user): ?string
    {
        $group = $this->group;

        if ($group->isManagedBy($user)) {
            return 'profesor';
        }

        return $group->members()->whereKey($user->id)->exists() ? 'alumno' : null;
    }
}
