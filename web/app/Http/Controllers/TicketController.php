<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    /** El navegador pide aquí su ticket y luego se conecta directo al servicio de Rust. */
    public function store(Request $request, Lesson $lesson, Realtime $realtime): JsonResponse
    {
        $user = $request->user();
        $role = $lesson->roleFor($user);

        abort_if($role === null, 403, 'No perteneces a este grupo.');

        if (! $lesson->isLive()) {
            return response()->json(['message' => 'La clase no está en vivo.'], 409);
        }

        return response()->json([
            'ticket' => $realtime->ticketFor($user, $lesson, $role),
            'ws_url' => config('aula.rt_ws_url'),
            'role' => $role,
            'expires_in' => config('aula.ticket_ttl'),
        ]);
    }
}
