<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Support\Hs256;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['aula.jwt_secret' => 'secreto-de-pruebas-1234', 'aula.rt_ws_url' => 'ws://rt.test/ws']);
    }

    public function test_el_alumno_del_grupo_recibe_un_ticket_con_rol_alumno(): void
    {
        $ana = $this->crearUsuario();
        $grupo = $this->crearGrupo($this->crearUsuario('profesor'), [$ana]);
        $clase = $this->crearClase($grupo, Lesson::LIVE);

        $resp = $this->actingAs($ana)->postJson("/clases/{$clase->id}/ticket")->assertOk();

        $claims = Hs256::decode($resp->json('ticket'), 'secreto-de-pruebas-1234');
        $this->assertSame('alumno', $claims['role']);
        $this->assertSame((string) $ana->id, $claims['sub']);
        $this->assertSame($clase->id, $claims['lesson']);
        $this->assertSame('pizarra-rt', $claims['aud']);
        $this->assertGreaterThan(time(), $claims['exp']);
        $this->assertLessThanOrEqual(time() + 60, $claims['exp']);
        $this->assertSame('ws://rt.test/ws', $resp->json('ws_url'));
    }

    public function test_el_profesor_del_grupo_y_el_admin_reciben_rol_profesor(): void
    {
        $profe = $this->crearUsuario('profesor');
        $admin = $this->crearUsuario('admin');
        $clase = $this->crearClase($this->crearGrupo($profe), Lesson::LIVE);

        foreach ([$profe, $admin] as $u) {
            $resp = $this->actingAs($u)->postJson("/clases/{$clase->id}/ticket")->assertOk();
            $this->assertSame('profesor', Hs256::decode($resp->json('ticket'), 'secreto-de-pruebas-1234')['role']);
        }
    }

    public function test_un_profesor_ajeno_no_recibe_ticket(): void
    {
        $clase = $this->crearClase($this->crearGrupo($this->crearUsuario('profesor')), Lesson::LIVE);

        $this->actingAs($this->crearUsuario('profesor'))->postJson("/clases/{$clase->id}/ticket")->assertForbidden();
    }

    public function test_sin_clase_en_vivo_no_hay_ticket(): void
    {
        $profe = $this->crearUsuario('profesor');
        $clase = $this->crearClase($this->crearGrupo($profe));

        $this->actingAs($profe)->postJson("/clases/{$clase->id}/ticket")->assertStatus(409);
    }

    public function test_sin_iniciar_sesion_responde_401(): void
    {
        $clase = $this->crearClase($this->crearGrupo($this->crearUsuario('profesor')), Lesson::LIVE);

        $this->postJson("/clases/{$clase->id}/ticket")->assertUnauthorized();
    }
}
