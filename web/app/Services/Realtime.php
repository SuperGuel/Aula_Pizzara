<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\User;
use App\Support\Hs256;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Todo lo que Laravel le dice al servicio de pizarra hecho en Rust. */
class Realtime
{
    /** Ticket corto que el navegador le entrega al servicio de Rust para entrar a la pizarra. */
    public function ticketFor(User $user, Lesson $lesson, string $role): string
    {
        return Hs256::encode([
            'iss' => 'aula-sync-web',
            'aud' => 'pizarra-rt',
            'sub' => (string) $user->id,
            'name' => $user->name,
            'role' => $role,
            'lesson' => $lesson->id,
            'exp' => time() + (int) config('aula.ticket_ttl'),
        ], (string) config('aula.jwt_secret'));
    }

    /** Avisa que la clase terminó para que la pizarra se cierre. Si Rust está apagado, no pasa nada. */
    public function closeLesson(Lesson $lesson): void
    {
        try {
            Http::withHeaders(['X-Service-Token' => (string) config('aula.rt_service_token')])
                ->timeout(3)
                ->post(rtrim(config('aula.rt_internal_url'), '/')."/internal/lessons/{$lesson->id}/close");
        } catch (\Throwable $e) {
            Log::warning('No pude avisar al servicio de pizarra: '.$e->getMessage());
        }
    }
}
