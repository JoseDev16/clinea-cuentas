<?php

namespace Tests\Feature;

use App\Models\SolicitudDemo;
use App\Services\MensajesDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Los WhatsApp automáticos de la demo: al pedirla y a las 3 horas. */
class MensajesDemoTest extends TestCase
{
    use RefreshDatabase;

    private const SV = 'HXdc4a78abc76c4a9d0303afb5015dd6bd';

    private const NO_ENTRO = 'HX28215b3ca3e0e509c8a5ef9f8fb416e7';

    private const OPINION = 'HX74474b2730b8fc5a5b21be5fc5467ca9';

    private ?string $primerIngreso = null;

    private bool $demoCaida = false;

    private array $agentes = [201, ['ok' => true]];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['', 'hn.', 'gt.'] as $i) {
            config(["clinea.demo.{$i}url" => 'https://demo.test', "clinea.demo.{$i}token" => 't']);
        }
        config(['clinea.demo.mensajes.inicial' => true, 'clinea.demo.mensajes.control' => true,
            'clinea.demo.mensajes.url' => 'https://agentes.test/p', 'clinea.demo.mensajes.token' => 'cnl']);
        Http::fake([
            'demo.test/api/accesos-demo/actividad*' => fn () => $this->demoCaida ? Http::response('', 500) : Http::response(['demos' => [
                ['correo' => 'ana@correo.com', 'primer_ingreso_en' => $this->primerIngreso, 'ultimo_ingreso_en' => null, 'ingresos' => 0, 'expira_en' => null],
            ]]),
            'agentes.test/*' => fn () => Http::response($this->agentes[1], $this->agentes[0]),
        ]);
        $this->a('2027-01-05 10:00');
    }

    private function a(string $hora): void
    {
        $this->travelTo(Carbon::parse($hora, 'America/El_Salvador'));
    }

    private function pide(array $extra = []): SolicitudDemo
    {
        return SolicitudDemo::create($extra + ['nombre' => 'Dra. Ana  López', 'especialidad' => 'Pediatría', 'email' => 'ana@correo.com', 'pais' => 'SV',
            'estado' => 'enviada', 'whatsapp' => '7884-5819', 'instancia' => 'sv', 'demo_expira_at' => now()->addDays(7)]);
    }

    private function revisar(): int
    {
        return app(MensajesDemo::class)->revisar();
    }

    /** Plantillas que le llegaron a Agentes, en orden. */
    private function enviadas(): array
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), 'agentes.test'))->map(fn ($p) => $p[0]['plantilla'])->values()->all();
    }

    public function test_al_pedirla_sale_la_bienvenida_una_sola_vez(): void
    {
        $d = $this->pide();

        $this->assertSame(1, $this->revisar());
        $this->assertSame(0, $this->revisar());

        $this->assertSame([self::SV], $this->enviadas());
        Http::assertSent(fn ($r) => $r->url() === 'https://agentes.test/p' && $r->hasHeader('Authorization', 'Bearer cnl')
            && $r['telefono'] === '+50378845819' && $r['variables'] === ['Dra. Ana López', 'martes 12 de enero']
            && str_starts_with($r['texto'], 'Hola Dra. Ana López, gracias') && ! str_contains($r['texto'], '{{')
            && $r['referencia'] === "demo:{$d->id}:inicial");
    }

    public function test_a_las_tres_horas_sin_entrar_le_pregunta_si_tuvo_problema(): void
    {
        $d = $this->pide();
        $this->revisar();

        $this->a('2027-01-05 12:59');
        $this->assertSame(0, $this->revisar());
        $this->a('2027-01-05 13:00');
        $this->assertSame(1, $this->revisar());
        $this->a('2027-01-05 16:00');
        $this->assertSame(0, $this->revisar());

        $this->assertSame([self::SV, self::NO_ENTRO], $this->enviadas());
        $this->assertSame('no_entro', $d->refresh()->mensaje_control);
        Http::assertSent(fn ($r) => ($r['plantilla'] ?? '') === self::NO_ENTRO && Carbon::parse($r['solo_si_callado_desde'])->equalTo($d->created_at));
    }

    public function test_si_ya_entro_le_pregunta_que_le_parecio(): void
    {
        $this->pide();
        $this->revisar();
        $this->primerIngreso = '2027-01-05T11:20:00-06:00';

        $this->a('2027-01-05 13:00');
        $this->revisar();

        $this->assertSame([self::SV, self::OPINION], $this->enviadas());
        Http::assertSent(fn ($r) => ($r['plantilla'] ?? '') === self::OPINION && $r['variables'] === ['Dra. Ana López']);
    }

    #[DataProvider('horas')]
    public function test_de_noche_espera_a_las_ocho(string $pedida, string $control): void
    {
        $this->assertSame($control, MensajesDemo::horaDeControl(Carbon::parse($pedida, 'America/El_Salvador'))->format('Y-m-d H:i'));
    }

    public static function horas(): array
    {
        return [
            'de día' => ['2027-01-05 16:59', '2027-01-05 19:59'],
            'cae a las 8 p. m.' => ['2027-01-05 17:00', '2027-01-06 08:00'],
            'cruza la medianoche' => ['2027-01-05 22:30', '2027-01-06 08:00'],
            'de madrugada' => ['2027-01-05 02:00', '2027-01-05 08:00'],
            'muy temprano' => ['2027-01-05 06:00', '2027-01-05 09:00'],
        ];
    }

    public function test_pedida_de_noche_la_bienvenida_sale_al_momento_y_el_control_a_las_ocho(): void
    {
        $this->a('2027-01-05 21:00');
        $this->pide();
        $this->assertSame(1, $this->revisar());
        $this->a('2027-01-06 00:05');
        $this->assertSame(0, $this->revisar());
        $this->a('2027-01-06 08:00');
        $this->assertSame(1, $this->revisar());
        $this->assertSame([self::SV, self::NO_ENTRO], $this->enviadas());
    }

    public function test_si_ya_conversa_con_sofia_no_le_cae_el_control(): void
    {
        $d = $this->pide();
        $this->revisar();
        $this->agentes = [200, ['ok' => true, 'omitido' => true]];

        $this->a('2027-01-05 13:00');
        $this->assertSame(0, $this->revisar());
        $this->assertSame('conversando', $d->refresh()->mensaje_control);
    }

    public function test_si_vuelve_a_pedirla_no_se_repiten_los_mensajes(): void
    {
        $this->pide();
        $this->revisar();
        $this->a('2027-01-05 10:30');
        $segunda = $this->pide(['whatsapp' => '+503 7884 5819']);
        $this->revisar();
        $this->a('2027-01-05 13:45');
        $this->revisar();

        $this->assertSame([self::SV, self::NO_ENTRO], $this->enviadas());
        $this->assertSame(['repetido', 'no_entro'], [$segunda->refresh()->mensaje_inicial, $segunda->mensaje_control]);
    }

    public function test_sin_saber_si_entro_no_adivina(): void
    {
        $d = $this->pide();
        $this->revisar();
        $this->demoCaida = true;
        $this->a('2027-01-05 13:00');
        $this->assertSame(0, $this->revisar());
        $this->assertNull($d->refresh()->mensaje_control);

        $this->demoCaida = false;
        $this->assertSame(1, $this->revisar());
    }

    public function test_si_agentes_falla_reintenta_tres_veces_y_para(): void
    {
        $d = $this->pide();
        $this->agentes = [502, ['ok' => false, 'error' => 'caído']];
        foreach (range(1, 5) as $_) {
            $this->revisar();
        }
        $this->assertCount(3, $this->enviadas());
        $this->assertSame('fallo', $d->refresh()->mensaje_inicial);
    }

    public function test_honduras_usa_su_plantilla_y_su_prefijo(): void
    {
        $this->pide(['instancia' => 'hn', 'pais' => 'HN', 'whatsapp' => '9988-7766']);
        $this->revisar();

        Http::assertSent(fn ($r) => $r['plantilla'] === 'HX3d2fcab3d0940c32d5c7769dec48c081' && $r['telefono'] === '+50499887766');
    }

    public function test_guatemala_odontologos_y_psicologos_no_reciben_nada_por_ahora(): void
    {
        foreach (['gt', 'odonto', 'odontohn', 'odontogt', 'psico'] as $n => $instancia) {
            $this->pide(['instancia' => $instancia, 'whatsapp' => "7000-000{$n}", 'email' => "{$instancia}@correo.com"]);
        }
        $this->assertSame(0, $this->revisar());
        $this->a('2027-01-05 13:00');
        $this->assertSame(0, $this->revisar());
        Http::assertNothingSent();
    }

    public function test_apagado_o_con_demos_viejas_no_escribe_a_nadie(): void
    {
        $this->pide();
        config(['clinea.demo.mensajes.inicial' => false, 'clinea.demo.mensajes.control' => false]);
        $this->assertSame(0, $this->revisar());

        // Al encenderlo días después, los que pidieron la demo antes no reciben nada.
        config(['clinea.demo.mensajes.inicial' => true, 'clinea.demo.mensajes.control' => true]);
        $this->a('2027-01-08 10:00');
        $this->assertSame(0, $this->revisar());
        $this->assertSame([], $this->enviadas());
    }

    public function test_al_encenderlo_no_le_escribe_a_quien_la_pidio_horas_antes(): void
    {
        $this->pide();
        $this->a('2027-01-05 13:30');
        $this->assertSame(0, $this->revisar());
        $this->assertSame([], $this->enviadas());
    }

    public function test_la_que_creo_sofia_en_el_chat_no_recibe_bienvenida(): void
    {
        $this->pide(['mensaje_inicial' => 'por_chat', 'mensaje_inicial_at' => now()]);
        $this->assertSame(0, $this->revisar());
        $this->a('2027-01-05 13:00');
        $this->assertSame(1, $this->revisar());
        $this->assertSame([self::NO_ENTRO], $this->enviadas());
    }
}
