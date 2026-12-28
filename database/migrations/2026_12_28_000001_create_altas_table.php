<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** El formulario con el que cada doctor configura su clínica antes de crearle la instancia. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('altas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('suscripcion_id')->nullable()->constrained('suscripciones')->nullOnDelete();
            // El enlace lleva la clave: se busca por su huella y se guarda cifrada
            // para poder volver a mostrarle el enlace a José.
            $table->string('token_hash', 64)->unique();
            $table->text('token');
            $table->timestamp('vence_at');
            $table->string('estado', 12)->default('abierta')->index();
            $table->string('para', 120)->nullable();
            $table->boolean('con_whatsapp')->default(false);
            $table->json('datos')->nullable();
            $table->string('logo')->nullable();
            $table->string('subdominio', 40)->nullable()->unique();
            $table->text('detalle')->nullable();
            $table->text('accesos')->nullable();
            $table->timestamp('enviada_at')->nullable();
            $table->timestamp('aprobada_at')->nullable();
            $table->timestamp('creando_at')->nullable();
            $table->timestamp('lista_at')->nullable();
            $table->timestamp('accesos_enviados_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('altas');
    }
};
