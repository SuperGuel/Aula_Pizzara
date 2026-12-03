<?php

namespace Tests\Feature;

use App\Models\StudyGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_profesor_crea_un_grupo_con_codigo(): void
    {
        $profe = $this->crearUsuario('profesor');

        $this->actingAs($profe)->post('/grupos', ['name' => 'Matemáticas'])->assertRedirect();

        $grupo = StudyGroup::first();
        $this->assertSame($profe->id, $grupo->teacher_id);
        $this->assertSame(6, strlen($grupo->code));
    }

    public function test_un_alumno_no_puede_crear_grupos(): void
    {
        $this->actingAs($this->crearUsuario())->post('/grupos', ['name' => 'X'])->assertForbidden();
    }

    public function test_el_alumno_se_une_con_el_codigo(): void
    {
        $grupo = $this->crearGrupo($this->crearUsuario('profesor'));
        $ana = $this->crearUsuario();

        $this->actingAs($ana)->post('/grupos/unirse', ['code' => strtolower($grupo->code)])->assertRedirect();

        $this->assertTrue($grupo->members()->whereKey($ana->id)->exists());
    }

    public function test_codigo_equivocado_da_error(): void
    {
        $this->actingAs($this->crearUsuario())->post('/grupos/unirse', ['code' => 'NOEXISTE'])->assertSessionHasErrors('code');
    }

    public function test_quien_no_es_del_grupo_no_lo_ve(): void
    {
        $grupo = $this->crearGrupo($this->crearUsuario('profesor'));

        $this->actingAs($this->crearUsuario())->get("/grupos/{$grupo->id}")->assertForbidden();
    }

    public function test_el_alumno_ve_el_grupo_pero_no_el_codigo_ni_los_botones_de_profesor(): void
    {
        $ana = $this->crearUsuario();
        $grupo = $this->crearGrupo($this->crearUsuario('profesor'), [$ana]);

        $this->actingAs($ana)->get("/grupos/{$grupo->id}")
            ->assertOk()
            ->assertDontSee($grupo->code)
            ->assertDontSee('Crear clase');
    }
}
