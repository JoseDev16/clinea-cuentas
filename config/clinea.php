<?php

return [

    /*
     * Planes por país. El monto es lo que Wompi cobra cada mes (en USD: la
     * cuenta de Wompi es de El Salvador). La landing (clinea.app) muestra
     * estos mismos precios; si cambias uno aquí, cámbialo también allá.
     */
    'planes' => [
        // Se pueden cambiar por .env sin tocar la landing (p. ej. CLINEA_SV_EXPEDIENTE=1
        // para una compra de prueba con tarjeta real). Sin la variable: $9 / $14.
        'SV' => [
            'expediente' => ['nombre' => 'Expediente clínico', 'monto' => (float) env('CLINEA_SV_EXPEDIENTE', 9.00)],
            'whatsapp' => ['nombre' => 'Expediente + WhatsApp', 'monto' => (float) env('CLINEA_SV_WHATSAPP', 14.00)],
        ],
        // Honduras y Guatemala: Wompi solo cobra en USD y el banco del cliente gana algo en
        // la conversión, así que se cobra un poco menos ($8 / $13) y la landing
        // anuncia un precio redondo en lempiras (L240 / L370) que lo cubre.
        'HN' => [
            // «anunciado»: el precio en lempiras de la landing; el cliente nunca paga más.
            'expediente' => ['nombre' => 'Expediente clínico', 'monto' => (float) env('CLINEA_HN_EXPEDIENTE', 8.00), 'anunciado' => 'L240'],
            'whatsapp' => ['nombre' => 'Expediente + WhatsApp', 'monto' => (float) env('CLINEA_HN_WHATSAPP', 13.00), 'anunciado' => 'L370'],
        ],
        // Guatemala: misma lógica. $8 / $13 ≈ Q61 / Q99 a ~Q7.63 por dólar; se
        // anuncia Q65 / Q105, que aguanta hasta ~Q8.08 por dólar.
        'GT' => [
            'expediente' => ['nombre' => 'Expediente clínico', 'monto' => (float) env('CLINEA_GT_EXPEDIENTE', 8.00), 'anunciado' => 'Q65'],
            'whatsapp' => ['nombre' => 'Expediente + WhatsApp', 'monto' => (float) env('CLINEA_GT_WHATSAPP', 13.00), 'anunciado' => 'Q105'],
        ],
    ],

    /*
     * Honduras y Guatemala: «Contratar» manda a un enlace FIJO de Wompi (creado
     * en el panel de Wompi), de un solo pago por un mes. El pago se detecta por
     * el webhook (/cuentas/wompi/webhook) y, de respaldo, preguntándole a Wompi
     * cada 5 minutos por las transacciones del enlace. El Salvador sigue por
     * WhatsApp. El enlace_id es el idEnlace de Wompi (no el código del link corto).
     */
    'pago_unico' => [
        'HN' => [
            'enlace_id' => env('CLINEA_HN_ENLACE_ID', '4598413'),
            'url' => env('CLINEA_HN_ENLACE_URL', 'https://s.wompi.sv/2434832wB7'),
            'monto' => 13.00,
            'anunciado' => 'L370',
        ],
        'GT' => [
            'enlace_id' => env('CLINEA_GT_ENLACE_ID', '4598430'),
            'url' => env('CLINEA_GT_ENLACE_URL', 'https://s.wompi.sv/2434848-iz'),
            'monto' => 13.00,
            'anunciado' => 'Q105',
        ],
    ],

    // La revisión de respaldo deja pasar estos minutos antes de tomar un pago
    // como suyo: así el webhook, que trae el correo del cliente, llega primero.
    'minutos_espera_webhook' => (int) env('CLINEA_MINUTOS_ESPERA_WEBHOOK', 3),

    'paises' => [
        'SV' => 'El Salvador',
        'HN' => 'Honduras',
        'GT' => 'Guatemala',
    ],

    // Moneda local de los países que pagan en dólares con precio anunciado en su moneda.
    'monedas_locales' => [
        'HN' => 'lempiras',
        'GT' => 'quetzales',
    ],

    // A quién avisar de contrataciones, pagos y atrasos (separados por coma).
    'avisos_a' => array_filter(array_map('trim', explode(',', (string) env('CLINEA_AVISOS_A', 'hello@fstudios.dev')))),

    // Además, quién recibe el aviso de cada PAGO de Honduras / Guatemala.
    'avisos_pago_a' => array_filter(array_map('trim', explode(',', (string) env('CLINEA_AVISOS_PAGO_A', 'josefbarillas@gmail.com')))),

    // Días de margen después del día de cobro antes de marcar una suscripción como atrasada.
    'dias_gracia' => (int) env('CLINEA_DIAS_GRACIA', 3),

    // Wompi no admite el día 29-31 en todos los meses; se cobra a más tardar el 28.
    'dia_cobro_maximo' => 28,

    'whatsapp_soporte' => env('CLINEA_WHATSAPP', '50379647141'),
    'correo_soporte' => env('CLINEA_CORREO_SOPORTE', 'hello@fstudios.dev'),

    // Así se escribe la marca en todo lo que ve el cliente: sin tilde.
    'marca' => 'Clinea',

    // Horas que le prometemos al cliente, desde que se suscribe en Wompi,
    // para tener lista su instancia y que un técnico lo contacte.
    'horas_instancia' => (int) env('CLINEA_HORAS_INSTANCIA', 3),

    // Cuántas horas después de pedir el enlace se sigue consultando Wompi cada
    // minuto para detectar la suscripción casi al instante.
    'horas_vigilancia' => (int) env('CLINEA_HORAS_VIGILANCIA', 48),

    // Token con el que FSTUDIOS Agentes consulta /cuentas/api/contacto.
    'agentes_token' => env('AGENTES_API_TOKEN'),

    // «Prueba gratis»: la landing pide la demo y aquí se crea el
    // acceso en la instancia demo (POST {url}/api/accesos-demo con el token).
    'demo' => [
        'url' => env('CLINEA_DEMO_URL', 'https://demo.clinea.app'),
        'token' => env('CLINEA_DEMO_API_TOKEN'),
        // Los doctores de Honduras van a su propia demo (demohn.clinea.app),
        // configurada en lempiras, con DNI y sedes de allá. Sin token, también
        // van a la de El Salvador.
        'hn' => [
            'url' => env('CLINEA_DEMO_HN_URL', 'https://demohn.clinea.app'),
            'token' => env('CLINEA_DEMO_HN_API_TOKEN'),
        ],
        'gt' => [
            'url' => env('CLINEA_DEMO_GT_URL', 'https://demogt.clinea.app'),
            'token' => env('CLINEA_DEMO_GT_API_TOKEN'),
        ],
        // Odontólogos: demos dentales (odontograma, tratamientos por cuotas),
        // una por país. Sin token, van a la médica de su país.
        'odonto' => [
            'url' => env('CLINEA_DEMO_ODONTO_URL', 'https://odonto.clinea.app'),
            'token' => env('CLINEA_DEMO_ODONTO_API_TOKEN'),
        ],
        'odontohn' => [
            'url' => env('CLINEA_DEMO_ODONTOHN_URL', 'https://odontohn.clinea.app'),
            'token' => env('CLINEA_DEMO_ODONTOHN_API_TOKEN'),
        ],
        'odontogt' => [
            'url' => env('CLINEA_DEMO_ODONTOGT_URL', 'https://odontogt.clinea.app'),
            'token' => env('CLINEA_DEMO_ODONTOGT_API_TOKEN'),
        ],
        // Psicólogos: nota de sesión, citas fijas, sesiones en línea y
        // consentimientos. Una sola para todos los países. Sin token, van a la médica.
        'psico' => [
            'url' => env('CLINEA_DEMO_PSICO_URL', 'https://psico.clinea.app'),
            'token' => env('CLINEA_DEMO_PSICO_API_TOKEN'),
        ],
        // Cuánto dura el acceso, en palabras (lo decide User::HORAS_DEMO en el EMR).
        'duracion' => '7 días',
        // Solicitudes con el mismo correo en 24 h (cada una genera otra contraseña).
        'maximo_por_correo' => 2,
    ],

    // Lista del formulario de demo; la landing muestra exactamente estas.
    'especialidades' => [
        'Medicina general', 'Medicina familiar', 'Medicina interna', 'Pediatría',
        'Ginecología y obstetricia', 'Cardiología', 'Dermatología',
        'Ortopedia y traumatología', 'Neurología', 'Gastroenterología',
        'Endocrinología', 'Psicología', 'Psiquiatría', 'Nutrición',
        'Odontología', 'Fisioterapia', 'Otra especialidad',
    ],

    /*
     * Formulario «Configura tu clínica»: el doctor llena sus datos con un enlace
     * privado, José los revisa y el servidor levanta la instancia
     * (scripts/servidor/atender-altas.sh del EMR). Solo clínicas médicas y de
     * psicología: las dentales y las veterinarias se siguen creando a mano.
     */
    'altas' => [
        'dominio' => 'clinea.app',
        'dias_enlace' => (int) env('CLINEA_ALTAS_DIAS_ENLACE', 30),
        // A este correo se crea el súper administrador de cada instancia y le
        // llega la copia de los accesos.
        'super_admin' => env('CLINEA_ALTAS_SUPER_ADMIN', 'hello@fstudios.dev'),
        // Días que se guardan (cifradas) las contraseñas por si hay que reenviarlas.
        'dias_accesos' => 7,
        // Dónde viven las instancias en el servidor, para no proponer un subdominio usado.
        'carpeta_instancias' => env('CLINEA_ALTAS_CARPETA', '/var/www'),
        'subdominios_reservados' => ['www', 'mail', 'smtp', 'imap', 'pop', 'ftp', 'send', 'resend', 'ns1', 'ns2', 'cuentas'],

        'especialidades' => [
            'Medicina general', 'Medicina familiar', 'Medicina interna', 'Pediatría', 'Ginecología y obstetricia',
            'Alergología e inmunología', 'Cardiología', 'Cirugía general', 'Dermatología', 'Endocrinología', 'Fisioterapia',
            'Gastroenterología', 'Geriatría', 'Hematología', 'Infectología', 'Nefrología', 'Neumología', 'Neurología',
            'Nutrición', 'Oftalmología', 'Oncología', 'Optometría', 'Ortopedia y traumatología', 'Otorrinolaringología',
            'Psicología', 'Psiquiatría', 'Reumatología', 'Urología',
        ],
        // Estas carreras no siempre tienen número de junta o colegiado médico.
        'junta_opcional' => ['Fisioterapia', 'Nutrición', 'Optometría', 'Psicología', 'otra'],

        // Lo mismo que Clinica::CREDENCIALES y el prefijo telefónico del EMR.
        'paises' => [
            'SV' => ['bandera' => '🇸🇻', 'prefijo' => '+503', 'junta' => 'Número de junta', 'sigla' => 'JVPM', 'entidad' => 'Junta de Vigilancia de la Profesión Médica'],
            'GT' => ['bandera' => '🇬🇹', 'prefijo' => '+502', 'junta' => 'Número de colegiado', 'sigla' => 'Col.', 'entidad' => 'Colegio de Médicos y Cirujanos de Guatemala'],
            'HN' => ['bandera' => '🇭🇳', 'prefijo' => '+504', 'junta' => 'Número de colegiado', 'sigla' => 'C.M.H.', 'entidad' => 'Colegio Médico de Honduras'],
        ],
    ],

    'direccion_fstudios' => 'Plaza El Triángulo, Avenida Roosevelt Sur, San Miguel, El Salvador',

    // Orígenes desde los que se acepta el formulario de contratar (la landing).
    'origenes' => array_filter(array_map('trim', explode(',', (string) env('CLINEA_ORIGENES', 'https://clinea.app,https://www.clinea.app')))),
];
