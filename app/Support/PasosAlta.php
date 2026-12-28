<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Los pasos de «Configura tu clínica»: qué pregunta cada uno y cómo se valida. */
class PasosAlta
{
    public const PASOS = [
        'clinica' => 'Tu clínica',
        'doctor' => 'El doctor',
        'horario' => 'Horario y citas',
        'equipo' => 'Tu equipo',
        'receta' => 'Logo y receta',
    ];

    public const DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    public const TRATAMIENTOS = ['Dr.', 'Dra.', 'Lic.', 'Licda.', ''];

    private const HORA = 'date_format:H:i';

    /** Lo que se propone antes de que el doctor toque nada (sin la duración: así «Horario» queda pendiente hasta que lo vea). */
    public static function iniciales(): array
    {
        return [
            'horario' => array_map(fn ($i) => ['abierto' => $i < 5, 'desde' => '08:00', 'hasta' => $i === 5 ? '12:00' : '17:00'], range(0, 6)),
            'pausa' => false, 'pausa_desde' => '12:00', 'pausa_hasta' => '14:00',
            'administra' => 'doctor',
            'diseno' => 'clasico',
        ];
    }

    /** Toma de lo enviado solo los campos del paso, ya limpios. */
    public static function limpiar(string $paso, array $enviado): array
    {
        $nombre = fn (string $k) => FormularioPublico::limpiar(strtr(self::cadena($enviado, $k), ['’' => "'", '‘' => "'", '´' => "'"]));
        $texto = fn (string $k) => trim((string) preg_replace(['/[<>{}`\\\\]+/u', '/[\p{C}\s]+/u'], ' ', self::cadena($enviado, $k)));
        $correo = fn (string $k) => mb_strtolower(preg_replace('/\s+/u', '', self::cadena($enviado, $k)) ?? '');
        $si = fn (string $k) => filter_var($enviado[$k] ?? false, FILTER_VALIDATE_BOOL);
        // Los navegadores mandan «08:00», pero algunos teléfonos agregan los segundos.
        $hora = fn (mixed $v) => is_string($v) ? substr($v, 0, 5) : '';

        return match ($paso) {
            'clinica' => [
                'pais' => self::cadena($enviado, 'pais'),
                'clinica' => $nombre('clinica'),
                'especialidad' => self::cadena($enviado, 'especialidad'),
                'especialidad_otra' => $nombre('especialidad_otra'),
                'telefono' => $texto('telefono'),
                'direccion' => $texto('direccion'),
            ],
            'doctor' => [
                // «Solo mi nombre» llega vacío; si no tocó ninguna opción, no llega.
                'tratamiento' => array_key_exists('tratamiento', $enviado) ? self::cadena($enviado, 'tratamiento') : null,
                'doctor' => $nombre('doctor'),
                'junta' => $texto('junta'),
                'descripcion' => $texto('descripcion'),
                'correo' => $correo('correo'),
            ],
            'horario' => [
                'horario' => array_map(function ($i) use ($enviado, $hora) {
                    $dia = is_array($enviado['horario'][$i] ?? null) ? $enviado['horario'][$i] : [];

                    return [
                        'abierto' => filter_var($dia['abierto'] ?? false, FILTER_VALIDATE_BOOL),
                        'desde' => $hora($dia['desde'] ?? ''),
                        'hasta' => $hora($dia['hasta'] ?? ''),
                    ];
                }, range(0, 6)),
                'pausa' => $si('pausa'),
                'pausa_desde' => $hora($enviado['pausa_desde'] ?? ''),
                'pausa_hasta' => $hora($enviado['pausa_hasta'] ?? ''),
                'duracion' => self::cadena($enviado, 'duracion'),
            ],
            'equipo' => [
                'asistente' => match (self::cadena($enviado, 'asistente')) {
                    '1' => true, '0' => false, default => null
                },
                'asistente_nombre' => $nombre('asistente_nombre'),
                'asistente_correo' => $correo('asistente_correo'),
                'administra' => self::cadena($enviado, 'administra'),
                'admin_nombre' => $nombre('admin_nombre'),
                'admin_correo' => $correo('admin_correo'),
            ],
            'receta' => [
                'diseno' => self::cadena($enviado, 'diseno'),
                'colores' => self::cadena($enviado, 'colores'),
                'principal' => strtoupper(self::cadena($enviado, 'principal')),
                'acento' => strtoupper(self::cadena($enviado, 'acento')),
            ],
        };
    }

    /** @param array $datos todo lo que ya se sabe (los correos se comparan entre pasos) */
    public static function validador(string $paso, array $datos): \Illuminate\Validation\Validator
    {
        return Validator::make($datos, self::reglas($paso, $datos), self::MENSAJES);
    }

    /** @return list<string> */
    public static function pendientes(array $datos): array
    {
        return array_values(array_filter(array_keys(self::PASOS), fn ($paso) => self::validador($paso, $datos)->fails()));
    }

    /** El número como sale en la firma: «JVPM 1234», o tal cual si ya trae letras. */
    public static function junta(array $datos): string
    {
        $numero = (string) ($datos['junta'] ?? '');

        return $numero === '' || preg_match('/\pL/u', $numero)
            ? $numero
            : config('clinea.altas.paises.'.($datos['pais'] ?? 'SV').'.sigla').' '.$numero;
    }

    public static function especialidad(array $datos): string
    {
        return (string) (($datos['especialidad'] ?? '') === 'otra' ? ($datos['especialidad_otra'] ?? '') : ($datos['especialidad'] ?? ''));
    }

    private static function reglas(string $paso, array $datos): array
    {
        $nombre = FormularioPublico::reglasNombre();
        $correo = ['required', 'email:rfc', 'max:160', Rule::notIn([config('clinea.altas.super_admin')])];
        $color = ['required', 'regex:/^#[0-9A-F]{6}$/'];

        return match ($paso) {
            'clinica' => [
                'pais' => ['required', Rule::in(array_keys(config('clinea.altas.paises')))],
                'clinica' => $nombre,
                'especialidad' => ['required', Rule::in([...config('clinea.altas.especialidades'), 'otra'])],
                'especialidad_otra' => ($datos['especialidad'] ?? '') === 'otra' ? [...$nombre, self::sinDentalNiVeterinaria()] : [],
                'telefono' => ['required', 'max:30', 'regex:/^[+\d\s\-()]+$/', self::ochoDigitos()],
                'direccion' => ['required', 'string', 'min:8', 'max:200'],
            ],
            'doctor' => [
                'tratamiento' => ['present', self::tratamientoEscogido()],
                'doctor' => $nombre,
                'junta' => [in_array($datos['especialidad'] ?? '', config('clinea.altas.junta_opcional'), true) ? 'nullable' : 'required', 'string', 'max:40'],
                'descripcion' => ['nullable', 'string', 'max:100'],
                'correo' => $correo,
            ],
            'horario' => [
                'horario' => ['required', 'array', 'size:7', self::algunDiaAbierto()],
                'horario.*' => [self::diaValido()],
                'pausa_desde' => ($datos['pausa'] ?? false) ? ['required', self::HORA] : [],
                'pausa_hasta' => ($datos['pausa'] ?? false) ? ['required', self::HORA, 'after:pausa_desde'] : [],
                'duracion' => ['required', 'integer', 'min:5', 'max:240'],
            ],
            'equipo' => [
                'asistente' => ['required', 'boolean'],
                'asistente_nombre' => ($datos['asistente'] ?? false) ? $nombre : [],
                'asistente_correo' => ($datos['asistente'] ?? false) ? [...$correo, 'different:correo'] : [],
                'administra' => ['required', Rule::in(['doctor', 'otra'])],
                'admin_nombre' => ($datos['administra'] ?? '') === 'otra' ? $nombre : [],
                'admin_correo' => ($datos['administra'] ?? '') === 'otra'
                    ? [...$correo, 'different:correo', ...(($datos['asistente'] ?? false) ? ['different:asistente_correo'] : [])]
                    : [],
            ],
            'receta' => [
                'diseno' => ['required', Rule::in(array_keys(Recetas::DISENOS))],
                'colores' => ['required', Rule::in([...array_keys(Recetas::PALETAS), 'propios', ...(isset($datos['logo_principal']) ? ['logo'] : [])])],
                'principal' => ($datos['colores'] ?? '') === 'propios' ? $color : [],
                'acento' => ($datos['colores'] ?? '') === 'propios' ? $color : [],
            ],
        };
    }

    private const MENSAJES = [
        'required' => 'Falta este dato.',
        'min' => 'Está muy corto: revísalo.',
        'max' => 'Está muy largo: acórtalo un poco.',
        'email' => 'Ese correo no está bien escrito.',
        'pais.*' => 'Escoge el país de tu clínica.',
        'especialidad.*' => 'Escoge tu especialidad.',
        'telefono.regex' => 'Escribe solo números, espacios y guiones.',
        'tratamiento.*' => 'Escoge cómo te presentas.',
        'junta.required' => 'Falta tu número: sale en la firma de tus recetas.',
        'regex' => 'Usa solo letras, números y signos comunes (. , - \' & #).',
        'not_regex' => 'Escribe solo el nombre, sin enlaces ni páginas web.',
        'asistente.*' => 'Dinos si trabajas con asistente.',
        'administra.*' => 'Dinos quién administrará la clínica.',
        'different' => 'Cada persona necesita su propio correo: este ya lo usaste.',
        'correo.not_in' => 'Ese es un correo de Clinea: escribe el tuyo.',
        'asistente_correo.not_in' => 'Ese es un correo de Clinea: escribe el de tu asistente.',
        'admin_correo.not_in' => 'Ese es un correo de Clinea: escribe el de quien administra.',
        'pausa_hasta.after' => 'La hora en que vuelven debe ser después de la hora en que cierran.',
        'date_format' => 'Escribe la hora completa.',
        'duracion.*' => 'Escribe cuántos minutos dura una cita (entre 5 y 240).',
        'colores.*' => 'Escoge los colores de tu receta.',
        'diseno.*' => 'Escoge un modelo de receta.',
    ];

    private static function cadena(array $enviado, string $clave): string
    {
        $valor = $enviado[$clave] ?? '';

        return is_scalar($valor) ? trim((string) $valor) : '';
    }

    private static function tratamientoEscogido(): Closure
    {
        return function ($campo, $valor, $falla) {
            if (! in_array($valor, self::TRATAMIENTOS, true)) {
                $falla('Escoge cómo te presentas.');
            }
        };
    }

    private static function ochoDigitos(): Closure
    {
        return function ($campo, $valor, $falla) {
            if (strlen((string) preg_replace('/\D/', '', (string) $valor)) < 8) {
                $falla('Al número le faltan dígitos.');
            }
        };
    }

    private static function sinDentalNiVeterinaria(): Closure
    {
        return function ($campo, $valor, $falla) {
            if (preg_match('/odont|dent(al|ist)|ortodon|veterin/iu', (string) $valor)) {
                $falla('Las clínicas dentales y veterinarias las preparamos aparte: escríbenos por WhatsApp y te ayudamos.');
            }
        };
    }

    private static function algunDiaAbierto(): Closure
    {
        return function ($campo, $valor, $falla) {
            if (is_array($valor) && ! array_filter(array_column($valor, 'abierto'))) {
                $falla('Marca al menos un día de atención.');
            }
        };
    }

    private static function diaValido(): Closure
    {
        return function ($campo, $dia, $falla) {
            if (! ($dia['abierto'] ?? false)) {
                return;
            }
            $hora = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (! preg_match($hora, $dia['desde'] ?? '') || ! preg_match($hora, $dia['hasta'] ?? '')) {
                $falla('Escribe a qué hora abren y a qué hora cierran.');
            } elseif ($dia['hasta'] <= $dia['desde']) {
                $falla('La hora de cierre debe ser después de la de apertura.');
            }
        };
    }
}
