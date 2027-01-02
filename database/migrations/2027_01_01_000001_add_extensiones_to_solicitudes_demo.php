<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cuántas veces el agente de ventas le dio más días a esta demo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes_demo', function (Blueprint $table) {
            $table->unsignedInteger('extensiones')->default(0);
            $table->timestamp('extendida_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_demo', function (Blueprint $table) {
            $table->dropColumn(['extensiones', 'extendida_at']);
        });
    }
};
