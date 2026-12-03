<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_group_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('status')->default('programada'); // programada | en_vivo | terminada
            // Truco: cuando la clase está en vivo guardamos aquí el id del grupo; si no, NULL.
            // Como la columna es única, la base de datos misma impide dos clases en vivo en un grupo.
            $table->unsignedBigInteger('live_slot')->nullable()->unique();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lessons');
    }
};
