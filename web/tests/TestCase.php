<?php

namespace Tests;

use App\Models\Lesson;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    private int $contador = 0;

    protected function crearUsuario(string $role = 'alumno'): User
    {
        $this->contador++;

        return User::create([
            'name' => ucfirst($role).' '.$this->contador,
            'email' => $role.$this->contador.'@prueba.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    protected function crearGrupo(User $profesor, array $alumnos = []): StudyGroup
    {
        $grupo = StudyGroup::create(['name' => 'Grupo', 'code' => 'ABC'.random_int(100, 999), 'teacher_id' => $profesor->id]);
        $grupo->members()->attach(collect($alumnos)->pluck('id')->all());

        return $grupo;
    }

    protected function crearClase(StudyGroup $grupo, string $estado = Lesson::SCHEDULED): Lesson
    {
        return Lesson::create([
            'study_group_id' => $grupo->id,
            'title' => 'Clase',
            'status' => $estado,
            'live_slot' => $estado === Lesson::LIVE ? $grupo->id : null,
        ]);
    }
}
