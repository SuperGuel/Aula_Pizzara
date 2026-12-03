<?php

namespace Database\Seeders;

use App\Models\Lesson;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Usuarios de prueba. Todos usan la contraseña: password */
    public function run(): void
    {
        User::create(['name' => 'Admin Demo', 'email' => 'admin@aula.test', 'password' => 'password', 'role' => 'admin']);
        $profe = User::create(['name' => 'Profe Demo', 'email' => 'profe@aula.test', 'password' => 'password', 'role' => 'profesor']);
        $ana = User::create(['name' => 'Ana Alumna', 'email' => 'ana@aula.test', 'password' => 'password', 'role' => 'alumno']);
        $beto = User::create(['name' => 'Beto Alumno', 'email' => 'beto@aula.test', 'password' => 'password', 'role' => 'alumno']);

        $group = StudyGroup::create(['name' => 'Grupo de prueba', 'code' => 'DEMO23', 'teacher_id' => $profe->id]);
        $group->members()->attach([$ana->id, $beto->id]);
        Lesson::create(['study_group_id' => $group->id, 'title' => 'Primera clase']);
    }
}
