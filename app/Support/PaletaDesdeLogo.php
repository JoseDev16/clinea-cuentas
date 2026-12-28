<?php

namespace App\Support;

/**
 * Saca los colores de los documentos PDF a partir del logo del doctor.
 *
 * Mira los píxeles con color (descarta el fondo, los blancos, los negros y los
 * grises), los agrupa por tono y se queda con los dos tonos que más pesan: el
 * primero es el principal y el segundo el acento. El principal se oscurece lo
 * necesario para que el texto blanco de las barras se lea bien sobre él.
 *
 * Copia exacta de App\Support\PaletaDesdeLogo del EMR (emr-fstudios): el doctor
 * debe ver aquí los mismos colores con los que saldrá su receta.
 */
class PaletaDesdeLogo
{
    private const TONOS_POR_GRUPO = 30;

    /** Distancia mínima de tono para que el acento se distinga del principal. */
    private const DISTANCIA_ACENTO = 30;

    /** Contraste mínimo del texto blanco sobre el color principal (WCAG AA). */
    private const CONTRASTE_MINIMO = 4.5;

    /** @return array<string, string>|null Colores para DisenoDocumentos, o null si no se pudo leer la imagen */
    public static function extraer(string $rutaAbsoluta): ?array
    {
        $contenido = @file_get_contents($rutaAbsoluta);
        $imagen = $contenido === false ? false : @imagecreatefromstring($contenido);
        if (! $imagen) {
            return null;
        }

        imagepalettetotruecolor($imagen);
        $muestra = imagescale($imagen, 64, -1, IMG_BILINEAR_FIXED) ?: $imagen;
        [$grupos, $grises] = self::agrupar($muestra);

        if ($grupos === []) {
            return self::desdeGrises($grises);
        }

        uasort($grupos, fn ($a, $b) => $b['peso'] <=> $a['peso']);
        $orden = array_values($grupos);
        $principal = self::promedio($orden[0]);
        $tonoPrincipal = self::hsl($principal)[0];

        foreach (array_slice($orden, 1) as $grupo) {
            $color = self::promedio($grupo);
            $distancia = abs(self::hsl($color)[0] - $tonoPrincipal);
            if (min($distancia, 360 - $distancia) >= self::DISTANCIA_ACENTO) {
                return self::armar(self::hex($principal), self::hex($color));
            }
        }

        // Logo de un solo color: el acento es una versión más clara del mismo.
        return self::armar(self::hex($principal), self::hex(self::mezclar($principal, [255, 255, 255], 0.35)));
    }

    /**
     * Arma todos los colores que usan las plantillas a partir de los dos que se
     * escogen. El de alerta no cambia: las alergias se ven igual en todo papel.
     *
     * @return array<string, string>
     */
    public static function armar(string $principal, string $acento): array
    {
        $rgb = self::legibleSobreBlanco(self::rgb($principal));

        return [
            'pri' => self::hex($rgb),
            'deep' => self::hex(self::mezclar($rgb, [0, 0, 0], 0.25)),
            'acc' => strtoupper($acento),
            'tint' => self::hex(self::mezclar($rgb, [255, 255, 255], 0.88)),
            'ink' => '#23282E',
            'muted' => '#6B7680',
            'alert' => '#C6462E',
            'alertbg' => '#FBEAE6',
        ];
    }

    /** @return array{0: array<int, array{r: int, g: int, b: int, n: int, peso: float}>, 1: array{r: int, g: int, b: int, n: int}} */
    private static function agrupar(\GdImage $imagen): array
    {
        $grupos = [];
        $grises = ['r' => 0, 'g' => 0, 'b' => 0, 'n' => 0];

        for ($y = 0; $y < imagesy($imagen); $y++) {
            for ($x = 0; $x < imagesx($imagen); $x++) {
                $pixel = imagecolorat($imagen, $x, $y);
                if ((($pixel >> 24) & 0x7F) > 90) {
                    continue; // transparente
                }

                $rgb = [($pixel >> 16) & 0xFF, ($pixel >> 8) & 0xFF, $pixel & 0xFF];
                [$tono, $saturacion, $luz] = self::hsl($rgb);

                if ($luz > 0.93) {
                    continue; // fondo blanco
                }

                if ($saturacion < 0.18 || $luz < 0.08) {
                    $grises['r'] += $rgb[0];
                    $grises['g'] += $rgb[1];
                    $grises['b'] += $rgb[2];
                    $grises['n']++;

                    continue;
                }

                $clave = (int) floor($tono / self::TONOS_POR_GRUPO);
                $grupos[$clave] ??= ['r' => 0, 'g' => 0, 'b' => 0, 'n' => 0, 'peso' => 0.0];
                $grupos[$clave]['r'] += $rgb[0];
                $grupos[$clave]['g'] += $rgb[1];
                $grupos[$clave]['b'] += $rgb[2];
                $grupos[$clave]['n']++;
                $grupos[$clave]['peso'] += $saturacion;
            }
        }

        return [$grupos, $grises];
    }

    /** Logo en negro o gris: papel sobrio con el tono del propio logo. */
    private static function desdeGrises(array $grises): ?array
    {
        if ($grises['n'] === 0) {
            return null;
        }

        return self::armar(self::hex(self::promedio($grises)), '#7A8691');
    }

    private static function promedio(array $grupo): array
    {
        return [
            (int) round($grupo['r'] / $grupo['n']),
            (int) round($grupo['g'] / $grupo['n']),
            (int) round($grupo['b'] / $grupo['n']),
        ];
    }

    private static function legibleSobreBlanco(array $rgb): array
    {
        for ($i = 0; $i < 20 && self::contrasteConBlanco($rgb) < self::CONTRASTE_MINIMO; $i++) {
            $rgb = self::mezclar($rgb, [0, 0, 0], 0.08);
        }

        return $rgb;
    }

    private static function contrasteConBlanco(array $rgb): float
    {
        $canal = function (int $c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $luminancia = 0.2126 * $canal($rgb[0]) + 0.7152 * $canal($rgb[1]) + 0.0722 * $canal($rgb[2]);

        return 1.05 / ($luminancia + 0.05);
    }

    private static function mezclar(array $a, array $b, float $cuanto): array
    {
        return array_map(fn ($x, $y) => (int) round($x + ($y - $x) * $cuanto), $a, $b);
    }

    /** @return array{0: float, 1: float, 2: float} tono (0-360), saturación y luz (0-1) */
    private static function hsl(array $rgb): array
    {
        [$r, $g, $b] = array_map(fn ($c) => $c / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        $luz = ($max + $min) / 2;

        if ($delta == 0) {
            return [0.0, 0.0, $luz];
        }

        $saturacion = $delta / (1 - abs(2 * $luz - 1));
        $tono = match ($max) {
            $r => 60 * fmod(($g - $b) / $delta + 6, 6),
            $g => 60 * (($b - $r) / $delta + 2),
            default => 60 * (($r - $g) / $delta + 4),
        };

        return [$tono, $saturacion, $luz];
    }

    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private static function hex(array $rgb): string
    {
        return sprintf('#%02X%02X%02X', ...$rgb);
    }
}
