<?php

namespace Tests\Unit;

use App\Support\Hs256;
use PHPUnit\Framework\TestCase;

class Hs256Test extends TestCase
{
    public function test_el_ticket_tiene_tres_partes_y_se_puede_leer_con_el_mismo_secreto(): void
    {
        $token = Hs256::encode(['sub' => '7', 'lesson' => 3], 'secreto');

        $this->assertCount(3, explode('.', $token));
        $this->assertSame(['sub' => '7', 'lesson' => 3], Hs256::decode($token, 'secreto'));
    }

    public function test_con_otro_secreto_no_se_acepta(): void
    {
        $token = Hs256::encode(['sub' => '7'], 'secreto');

        $this->assertNull(Hs256::decode($token, 'otro-secreto'));
    }

    public function test_si_alguien_cambia_los_datos_la_firma_falla(): void
    {
        [$h, , $s] = explode('.', Hs256::encode(['role' => 'alumno'], 'secreto'));
        $falso = rtrim(strtr(base64_encode('{"role":"profesor"}'), '+/', '-_'), '=');

        $this->assertNull(Hs256::decode("$h.$falso.$s", 'secreto'));
    }
}
