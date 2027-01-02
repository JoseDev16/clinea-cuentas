<?php

namespace Tests\Feature;

use App\Http\Controllers\AgentesController;
use App\Mail\DemoLista;
use App\Models\SolicitudDemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** POST /cuentas/api/demo: el agente de ventas crea la demo desde el chat. */
class AgentesDemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'clinea.agentes_token' => 'tok-agentes',
            'clinea.demo.url' => 'https://demo.clinea.app',
            'clinea.demo.token' => 'tok-demo',
        ]);
        Mail::fake();
    }

    private function datos(array $extra = []): array
    {
        return array_merge(['nombre' => 'Dra. Ana López', 'especialidad' => 'ginecóloga', 'correo' => 'Ana@Correo.com', 'telefono' => '+503 7884 5819'], $extra);
    }

    public function test_crea_la_demo_y_devuelve_el_acceso(): void
    {
        Http::fake(['demo.clinea.app/api/accesos-demo' => Http::response([
            'url' => 'https://demo.clinea.app/entrar', 'correo' => 'ana@correo.com', 'password' => 'Secreta123', 'expira_en' => now()->addDay()->toIso8601String(), 'nuevo' => true,
        ])]);

        $r = $this->withToken('tok-agentes')->postJson('/cuentas/api/demo', $this->datos())->assertCreated();

        $this->assertSame('creada', $r->json('resultado'));
        $this->assertSame('Secreta123', $r->json('contrasena'));
        $d = SolicitudDemo::sole();
        $this->assertSame('enviada', $d->estado);
        $this->assertSame('Ginecología y obstetricia', $d->especialidad);
        $this->assertSame('ana@correo.com', $d->email);
        $this->assertSame('SV', $d->pais);
        Mail::assertSent(DemoLista::class);
    }

    public function test_si_el_telefono_ya_tiene_demo_vigente_no_crea_otra(): void
    {
        SolicitudDemo::create(['nombre' => 'Ana', 'especialidad' => 'Pediatría', 'email' => 'ana@correo.com', 'pais' => 'SV',
            'estado' => 'enviada', 'whatsapp' => '78845819', 'instancia' => 'sv', 'demo_expira_at' => now()->addHours(5)]);
        Http::fake();

        $r = $this->withToken('tok-agentes')->postJson('/cuentas/api/demo', $this->datos())->assertOk();

        $this->assertSame('ya_tiene_demo', $r->json('resultado'));
        $this->assertSame(1, SolicitudDemo::count());
        Http::assertNothingSent();
    }

    public function test_reenviar_genera_contrasena_nueva_de_la_demo_vigente_del_telefono(): void
    {
        SolicitudDemo::create(['nombre' => 'Ana', 'especialidad' => 'Pediatría', 'email' => 'ana@correo.com', 'pais' => 'SV',
            'estado' => 'enviada', 'whatsapp' => '78845819', 'instancia' => 'sv', 'demo_expira_at' => now()->addHours(5)]);
        Http::fake(['demo.clinea.app/api/accesos-demo' => Http::response([
            'url' => 'https://demo.clinea.app/entrar', 'correo' => 'ana@correo.com', 'password' => 'Nueva999', 'expira_en' => now()->addDays(7)->toIso8601String(), 'nuevo' => false,
        ])]);

        $r = $this->withToken('tok-agentes')->postJson('/cuentas/api/demo', ['reenviar' => true, 'telefono' => '+503 7884 5819'])->assertOk();

        $this->assertSame('reenviada', $r->json('resultado'));
        $this->assertSame('Nueva999', $r->json('contrasena'));
        Http::assertSent(fn ($req) => $req['correo'] === 'ana@correo.com');

        $this->withToken('tok-agentes')->postJson('/cuentas/api/demo', ['reenviar' => true, 'telefono' => '70001111'])->assertNotFound();
    }

    public function test_correo_de_cuenta_real(): void
    {
        Http::fake(['demo.clinea.app/*' => Http::response(['message' => 'existe'], 409)]);

        $r = $this->withToken('tok-agentes')->postJson('/cuentas/api/demo', $this->datos())->assertStatus(409);
        $this->assertSame('correo_registrado', $r->json('resultado'));
    }

    public function test_sin_token_no_crea_nada(): void
    {
        $this->postJson('/cuentas/api/demo', $this->datos())->assertUnauthorized();
        $this->assertSame(0, SolicitudDemo::count());
    }

    public function test_especialidad_dicha_en_el_chat(): void
    {
        $this->assertSame('Odontología', AgentesController::especialidad('Soy dentista'));
        $this->assertSame('Medicina interna', AgentesController::especialidad('internista'));
        $this->assertSame('Pediatría', AgentesController::especialidad('pediatria'));
        $this->assertSame('Otra especialidad', AgentesController::especialidad('urólogo'));
    }

    private function demo(array $extra = []): SolicitudDemo
    {
        return SolicitudDemo::create($extra + ['nombre' => 'Ana', 'especialidad' => 'Pediatría', 'email' => 'ana@correo.com', 'pais' => 'SV',
            'estado' => 'enviada', 'whatsapp' => '78845819', 'instancia' => 'sv', 'demo_expira_at' => now()->subDays(2)]);
    }

    private function extender(string $tel = '+503 7884 5819')
    {
        return $this->withToken('tok-agentes')->postJson('/cuentas/api/demo', ['extender' => true, 'telefono' => $tel]);
    }

    /** La instancia demo confirma la fecha que se le pide. */
    private function demoConfirma(): void
    {
        Http::fake(['demo.clinea.app/api/accesos-demo/extender' => fn ($req) => Http::response([
            'url' => 'https://demo.clinea.app/login', 'correo' => $req['correo'], 'expira_en' => $req['expira_en'],
        ])]);
    }

    public function test_reactiva_una_demo_vencida_siete_dias_desde_hoy(): void
    {
        $this->freezeSecond();
        $d = $this->demo();
        $this->demoConfirma();

        $r = $this->extender()->assertOk()->assertJsonPath('resultado', 'reactivada')->assertJsonPath('usuario', 'ana@correo.com');

        $this->assertArrayNotHasKey('contrasena', $r->json());
        $this->assertSame(now()->addDays(7)->timestamp, $d->refresh()->demo_expira_at->timestamp);
        $this->assertSame(1, $d->extensiones);

        // Repetir el pedido no suma más días.
        $this->extender()->assertOk()->assertJsonPath('resultado', 'aun_vigente');
        $this->assertSame(1, $d->refresh()->extensiones);
        Http::assertSentCount(1);
    }

    public function test_extiende_la_que_esta_por_vencer_desde_su_vencimiento(): void
    {
        $this->freezeSecond();
        $d = $this->demo(['demo_expira_at' => now()->addDay()]);
        $this->demoConfirma();

        $this->extender()->assertOk()->assertJsonPath('resultado', 'extendida');

        $this->assertSame(now()->addDays(8)->timestamp, $d->refresh()->demo_expira_at->timestamp);
    }

    public function test_pasado_el_maximo_lo_decide_una_persona(): void
    {
        // Cuenta por teléfono: pedir otra demo no reinicia la cuenta.
        $this->demo(['extensiones' => 2]);
        $this->demo(['email' => 'otra@correo.com']);
        Http::fake();

        $this->extender()->assertOk()->assertJsonPath('resultado', 'limite');
        Http::assertNothingSent();
    }

    public function test_extender_sin_demo_o_con_la_instancia_caida(): void
    {
        $this->extender('70001111')->assertNotFound()->assertJsonPath('resultado', 'sin_demo');

        $d = $this->demo();
        Http::fakeSequence('demo.clinea.app/*')->push(['error' => 'no_es_demo'], 404)->push('no existe', 404)->push('caído', 500);
        $this->extender()->assertNotFound()->assertJsonPath('resultado', 'sin_demo');
        $this->extender()->assertStatus(502)->assertJsonPath('resultado', 'fallo');
        $this->extender()->assertStatus(502);
        $this->assertSame(0, $d->refresh()->extensiones);
        $this->assertTrue($d->demo_expira_at->isPast());
    }

    public function test_extender_pide_token(): void
    {
        $this->postJson('/cuentas/api/demo', ['extender' => true, 'telefono' => '78845819'])->assertUnauthorized();
    }
}
