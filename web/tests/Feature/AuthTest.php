<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_quien_se_registra_siempre_es_alumno(): void
    {
        $this->post('/registro', [
            'name' => 'Luis', 'email' => 'luis@test.com',
            'password' => 'secreto123', 'password_confirmation' => 'secreto123',
            'role' => 'admin', // intento de colarse como admin
        ])->assertRedirect('/panel');

        $this->assertSame('alumno', User::first()->role);
        $this->assertAuthenticated();
    }

    public function test_login_correcto_e_incorrecto(): void
    {
        $user = $this->crearUsuario();

        $this->post('/login', ['email' => $user->email, 'password' => 'mala'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/panel');
        $this->assertAuthenticatedAs($user);
    }

    public function test_el_panel_pide_iniciar_sesion(): void
    {
        $this->get('/panel')->assertRedirect('/login');
    }

    public function test_solo_el_admin_entra_a_administracion_y_puede_cambiar_roles(): void
    {
        $admin = $this->crearUsuario('admin');
        $alumno = $this->crearUsuario();

        $this->actingAs($alumno)->get('/admin')->assertForbidden();
        $this->actingAs($admin)->get('/admin')->assertOk();

        $this->actingAs($admin)->patch("/admin/usuarios/{$alumno->id}", ['role' => 'profesor'])->assertRedirect();
        $this->assertSame('profesor', $alumno->fresh()->role);

        $this->actingAs($admin)->patch("/admin/usuarios/{$admin->id}", ['role' => 'alumno'])->assertSessionHasErrors('role');
    }
}
