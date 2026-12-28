<?php

namespace App\Models;

use App\Support\PasosAlta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una clínica por crear: el doctor llena su formulario (con un enlace que solo
 * él tiene), José lo revisa y el servidor levanta la instancia con esos datos.
 */
class Alta extends Model
{
    protected $table = 'altas';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash', 'accesos'];

    public const ESTADOS = [
        'abierta' => 'Esperando al doctor',
        'enviada' => 'Por revisar',
        'aprobada' => 'En cola',
        'creando' => 'Creando…',
        'lista' => 'Lista',
        'error' => 'Se detuvo',
        'anulada' => 'Anulada',
    ];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'accesos' => 'encrypted:array',
            'datos' => 'array',
            'con_whatsapp' => 'boolean',
            'vence_at' => 'datetime',
            'enviada_at' => 'datetime',
            'aprobada_at' => 'datetime',
            'creando_at' => 'datetime',
            'lista_at' => 'datetime',
            'accesos_enviados_at' => 'datetime',
        ];
    }

    public function suscripcion(): BelongsTo
    {
        return $this->belongsTo(Suscripcion::class);
    }

    public static function porToken(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))->first();
    }

    public function dato(string $clave, mixed $porDefecto = null): mixed
    {
        return data_get($this->datos, $clave) ?? $porDefecto;
    }

    public function etiquetaEstado(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    /** Cómo reconocerla en el panel, aunque el doctor todavía no haya escrito nada. */
    public function nombre(): string
    {
        return (string) ($this->dato('clinica') ?: $this->para ?: 'Formulario #'.$this->id);
    }

    public function enlace(): string
    {
        return route('configurar', $this->token);
    }

    public function dominio(): ?string
    {
        return $this->subdominio ? $this->subdominio.'.'.config('clinea.altas.dominio') : null;
    }

    public function vencida(): bool
    {
        return $this->estado === 'abierta' && $this->vence_at->isPast();
    }

    /**
     * El doctor corrige lo que quiera hasta que José aprueba. Si la creación se
     * detuvo, solo José (con su sesión) puede arreglar el dato que estorbó.
     */
    public function editable(bool $esDelEquipo = false): bool
    {
        return in_array($this->estado, ['abierta', 'enviada'], true) || ($esDelEquipo && $this->estado === 'error');
    }

    /** @return list<string> claves de los pasos a los que todavía les falta algo */
    public function pasosPendientes(): array
    {
        return PasosAlta::pendientes($this->datos ?? []);
    }

    /** Cambia cada vez que cambian los datos: así José no aprueba algo distinto de lo que vio. */
    public function huella(): string
    {
        return substr(hash('sha256', json_encode([$this->datos, $this->logo])), 0, 16);
    }
}
