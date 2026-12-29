<?php

namespace App\Support;

/**
 * Los modelos de receta y las paletas que se le ofrecen al doctor. Las muestras
 * salen de las plantillas reales del EMR: se regeneran allá con
 * `php artisan clinea:muestras-receta ../clinea-cuentas/resources/muestras/recetas.json`.
 *
 * En la página van con nombres propios: las claves del EMR son nombres de otras
 * clínicas y no tienen por qué verlos los demás doctores.
 */
class Recetas
{
    public const DISENOS = [
        'clasico' => ['emr' => 'clinea', 'nombre' => 'Clásico', 'nota' => 'Tu logo y tus datos arriba, limpio y ordenado.'],
        'banda' => ['emr' => 'reumatologia', 'nombre' => 'Con banda de color', 'nota' => 'Encabezado de color y tus datos de contacto a un lado.'],
        'recetario' => ['emr' => 'avatrauma', 'nombre' => 'Recetario impreso', 'nota' => 'Como el talonario de siempre, con tu logo en grande. Escógelo solo si tu logo ya trae el nombre de tu clínica.'],
    ];

    public const PALETAS = [
        'verde-azulado' => ['emr' => 'teal', 'nombre' => 'Verde azulado'],
        'azul' => ['emr' => 'azul', 'nombre' => 'Azul'],
        'marino' => ['emr' => 'reumatologia', 'nombre' => 'Marino y celeste'],
        'acero' => ['emr' => 'beltran', 'nombre' => 'Marino y acero'],
        'petroleo' => ['emr' => 'avatrauma', 'nombre' => 'Petróleo y oro'],
        'verde' => ['emr' => 'santamaria', 'nombre' => 'Verde y oro'],
        'salud' => ['emr' => 'medisalud', 'nombre' => 'Azul y verde'],
        'dorado' => ['emr' => 'genesis', 'nombre' => 'Dorado y café'],
        'calido' => ['emr' => 'calido', 'nombre' => 'Cálido'],
        'sobrio' => ['emr' => 'sobrio', 'nombre' => 'Gris sobrio'],
    ];

    /** @return array{disenos: array<string, array>, paletas: array<string, array<string, string>>} con las claves públicas */
    public static function muestras(): array
    {
        $emr = json_decode((string) file_get_contents(resource_path('muestras/recetas.json')), true, flags: JSON_THROW_ON_ERROR);

        return [
            'disenos' => array_map(fn ($d) => array_intersect_key($emr['disenos'][$d['emr']], ['con_logo' => 1, 'sin_logo' => 1]), self::DISENOS),
            'paletas' => array_map(fn ($p) => $emr['paletas'][$p['emr']], self::PALETAS),
        ];
    }

    /**
     * Los dos colores que mandan según lo que escogió: una paleta, los de su
     * logo o los que eligió a mano.
     *
     * @return array{paleta: ?string, principal: ?string, acento: ?string} listo para la ficha del EMR
     */
    public static function colores(array $datos): array
    {
        $eleccion = $datos['colores'] ?? null;
        if (isset(self::PALETAS[$eleccion])) {
            return ['paleta' => self::PALETAS[$eleccion]['emr'], 'principal' => null, 'acento' => null];
        }
        [$principal, $acento] = $eleccion === 'logo'
            ? [$datos['logo_principal'] ?? null, $datos['logo_acento'] ?? null]
            : [$datos['principal'] ?? null, $datos['acento'] ?? null];

        return $principal && $acento
            ? ['paleta' => null, 'principal' => $principal, 'acento' => $acento]
            : ['paleta' => 'teal', 'principal' => null, 'acento' => null];
    }

    public static function nombreColores(array $datos): string
    {
        return match ($eleccion = $datos['colores'] ?? '') {
            'logo' => 'Los de su logo',
            'propios' => 'Elegidos a mano',
            default => self::PALETAS[$eleccion]['nombre'] ?? '—',
        };
    }
}
