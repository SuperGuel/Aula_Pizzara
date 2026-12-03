<?php

namespace Tests\Feature;

use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LessonTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_profesor_crea_e_inicia_una_clase(): void
    {
        $profe = $this->crearUsuario('profesor');
        $grupo = $this->crearGrupo($profe);

        $this->actingAs($profe)->post("/grupos/{$grupo->id}/clases", ['title' => 'Álgebra'])->assertRedirect();
        $clase = Lesson::first();

        $this->actingAs($profe)->post("/clases/{$clase->id}/iniciar")->assertRedirect("/aulas/{$clase->id}");

        $this->assertTrue($clase->fresh()->isLive());
    }

    public function test_un_alumno_no_puede_iniciar_ni_crear_clases(): void
    {
        $ana = $this->crearUsuario();
        $grupo = $this->crearGrupo($this->crearUsuario('profesor'), [$ana]);
        $clase = $this->crearClase($grupo);

        $this->actingAs($ana)->post("/clases/{$clase->id}/iniciar")->assertForbidden();
        $this->actingAs($ana)->post("/grupos/{$grupo->id}/clases", ['title' => 'X'])->assertForbidden();
    }

    public function test_solo_puede_haber_una_clase_en_vivo_por_grupo(): void
    {
        $profe = $this->crearUsuario('profesor');
        $grupo = $this->crearGrupo($profe);
        $this->crearClase($grupo, Lesson::LIVE);
        $otra = $this->crearClase($grupo);

        $this->actingAs($profe)->post("/clases/{$otra->id}/iniciar")->assertSessionHasErrors('lesson');

        $this->assertSame(Lesson::SCHEDULED, $otra->fresh()->status);
    }

    public function test_al_finalizar_se_avisa_al_servicio_de_rust_y_se_libera_el_cupo(): void
    {
        Http::fake();
        config(['aula.rt_internal_url' => 'http://rt.test', 'aula.rt_service_token' => 'tok']);
        $profe = $this->crearUsuario('profesor');
        $grupo = $this->crearGrupo($profe);
        $clase = $this->crearClase($grupo, Lesson::LIVE);

        $this->actingAs($profe)->post("/clases/{$clase->id}/finalizar")->assertRedirect();

        $clase->refresh();
        $this->assertSame(Lesson::FINISHED, $clase->status);
        $this->assertNull($clase->live_slot);
        Http::assertSent(fn ($r) => $r->url() === "http://rt.test/internal/lessons/{$clase->id}/close"
            && $r->header('X-Service-Token')[0] === 'tok');

        // ya se puede iniciar otra
        $otra = $this->crearClase($grupo);
        $this->actingAs($profe)->post("/clases/{$otra->id}/iniciar")->assertRedirect();
    }

    public function test_si_rust_esta_apagado_finalizar_igual_funciona(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('apagado'));
        $profe = $this->crearUsuario('profesor');
        $clase = $this->crearClase($this->crearGrupo($profe), Lesson::LIVE);

        $this->actingAs($profe)->post("/clases/{$clase->id}/finalizar")->assertRedirect();

        $this->assertSame(Lesson::FINISHED, $clase->fresh()->status);
    }

    public function test_el_aula_solo_abre_para_gente_del_grupo_y_con_clase_en_vivo(): void
    {
        $ana = $this->crearUsuario();
        $intruso = $this->crearUsuario();
        $grupo = $this->crearGrupo($this->crearUsuario('profesor'), [$ana]);
        $viva = $this->crearClase($grupo, Lesson::LIVE);

        $this->actingAs($ana)->get("/aulas/{$viva->id}")->assertOk()->assertSee('id="board"', false);
        $this->actingAs($intruso)->get("/aulas/{$viva->id}")->assertForbidden();

        $programada = $this->crearClase($this->crearGrupo($this->crearUsuario('profesor'), [$ana]));
        $this->actingAs($ana)->get("/aulas/{$programada->id}")->assertRedirect();
    }
}
