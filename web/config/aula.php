<?php

return [
    // Secreto para firmar los "tickets" que entiende el servicio de Rust.
    'jwt_secret' => env('AULA_JWT_SECRET', ''),
    // Cuántos segundos dura un ticket (solo se usa para conectarse, por eso es corto).
    'ticket_ttl' => 60,
    'rt_ws_url' => env('AULA_RT_WS_URL', 'ws://localhost:8081/ws'),
    'rt_internal_url' => env('AULA_RT_INTERNAL_URL', 'http://localhost:8081'),
    'rt_service_token' => env('AULA_RT_SERVICE_TOKEN', ''),
];
