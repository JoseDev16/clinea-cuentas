<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los WhatsApp automáticos de cada demo: el de bienvenida y el de las 3 horas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes_demo', function (Blueprint $table) {
            $table->string('mensaje_inicial', 20)->nullable();
            $table->timestamp('mensaje_inicial_at')->nullable();
            $table->string('mensaje_control', 20)->nullable();
            $table->timestamp('mensaje_control_at')->nullable();
            $table->unsignedTinyInteger('mensaje_intentos')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_demo', function (Blueprint $table) {
            $table->dropColumn(['mensaje_inicial', 'mensaje_inicial_at', 'mensaje_control', 'mensaje_control_at', 'mensaje_intentos']);
        });
    }
};
