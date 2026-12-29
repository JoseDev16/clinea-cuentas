<?php

namespace Tests\Feature;

use App\Mail\AccesosClinica;
use App\Mail\Aviso;
use App\Mail\Bienvenida;
use App\Models\Alta;
use App\Models\Suscripcion;
use App\Models\User;
use App\Services\Altas;
use App\Services\Bienvenidas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Clínicas nuevas: el doctor llena, José revisa y aprueba, el servidor crea y llegan los accesos. */
class AltasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        config(['clinea.altas.carpeta_instancias' => '/no/existe', 'clinea.avisos_a' => ['hello@fstudios.dev']]);
    }

    private function altas(): Altas
    {
        return app(Altas::class);
    }

    private function jose(): User
    {
        return User::firstOrCreate(['email' => 'jose@fstudios.test'], ['name' => 'José', 'password' => 'una-clave-larga']);
    }

    private function paso(Alta $alta, string $paso, array $datos)
    {
        return $this->post("/cuentas/configurar/{$alta->token}/{$paso}", $datos);
    }

    private function horario(array $cambios = []): array
    {
        return array_replace(array_map(fn ($i) => $i < 5
            ? ['abierto' => '1', 'desde' => '08:00', 'hasta' => '17:00']
            : ['desde' => '08:00', 'hasta' => '12:00'], range(0, 6)), $cambios);
    }

    /** Lo que mandaría el navegador del doctor en cada paso. */
    private function llenar(Alta $alta, array $cambios = []): Alta
    {
        foreach (array_replace_recursive([
            'clinica' => ['pais' => 'GT', 'clinica' => 'Clínica O’Neill & Hijos', 'especialidad' => 'Pediatría', 'telefono' => '5555-1234', 'direccion' => '5a. Avenida 1-23, Zona 10, Guatemala'],
            'doctor' => ['tratamiento' => 'Dra.', 'doctor' => 'Ana Pérez', 'junta' => '12345', 'descripcion' => '', 'correo' => ' Ana@Correo.test '],
            'horario' => ['horario' => $this->horario(), 'pausa' => '1', 'pausa_desde' => '12:00', 'pausa_hasta' => '14:00', 'duracion' => '30'],
            'equipo' => ['asistente' => '1', 'asistente_nombre' => 'Luisa Gómez', 'asistente_correo' => 'luisa@correo.test', 'administra' => 'doctor'],
            'receta' => ['diseno' => 'banda', 'colores' => 'propios', 'principal' => '#0b5e40', 'acento' => '#b8995a'],
        ], $cambios) as $paso => $datos) {
            $this->paso($alta, $paso, $datos)->assertSessionHasNoErrors();
        }

        return $alta->refresh();
    }

    private function enviada(array $cambios = []): Alta
    {
        $alta = $this->llenar($this->altas()->crear(), $cambios);
        $this->post("/cuentas/configurar/{$alta->token}/enviar", ['notas' => 'También atiende el Dr. Ruiz']);

        return $alta->refresh();
    }

    private function crear(Alta $alta, array $cambios = [])
    {
        return $this->actingAs($this->jose())->post("/cuentas/instancias/{$alta->id}/crear", $cambios + [
            'huella' => $alta->huella(), 'subdominio' => $alta->subdominio, 'con_whatsapp' => '1',
        ]);
    }

    private function accesos(): array
    {
        return [
            ['rol' => 'Doctor y administrador', 'tipo' => 'doctor', 'nombre' => 'Dra. Ana Pérez', 'correo' => 'ana@correo.test', 'clave' => 'clave-doctora'],
            ['rol' => 'Asistente', 'tipo' => 'asistente', 'nombre' => 'Luisa Gómez', 'correo' => 'luisa@correo.test', 'clave' => 'clave-asistente'],
            ['rol' => 'Súper administrador', 'tipo' => 'super_admin', 'nombre' => 'FSTUDIOS', 'correo' => 'hello@fstudios.dev', 'clave' => 'clave-super'],
        ];
    }

    public function test_jose_genera_un_enlace_y_solo_quien_lo_tiene_entra(): void
    {
        $this->post('/cuentas/instancias')->assertRedirect('/cuentas/entrar');
        $this->actingAs($this->jose())->post('/cuentas/instancias', ['pais' => 'GT', 'con_whatsapp' => '1'])->assertSessionHasNoErrors();
        $alta = Alta::sole();
        $this->actingAs($this->jose())->get("/cuentas/instancias/{$alta->id}")->assertOk()->assertSee($alta->token);
        auth()->logout();

        $this->get($alta->enlace())->assertRedirect("/cuentas/configurar/{$alta->token}/clinica");
        $this->get("/cuentas/configurar/{$alta->token}/clinica")->assertOk()
            ->assertSee('¿En qué país está tu clínica?')->assertSee('no-referrer')->assertSee('noindex', false);
        $this->get('/cuentas/configurar/'.str_repeat('x', 40))->assertNotFound()->assertSee('ya no está activo');
        // La clave no queda legible en la base.
        $this->assertStringNotContainsString($alta->token, json_encode(\DB::table('altas')->first()));

        $anterior = $alta->token;
        $this->actingAs($this->jose())->post("/cuentas/instancias/{$alta->id}/enlace");
        auth()->logout();
        $this->get("/cuentas/configurar/{$anterior}")->assertNotFound();
        $this->get($alta->refresh()->enlace())->assertRedirect();

        $this->travel(31)->days();
        $this->get($alta->enlace())->assertNotFound();
    }

    public function test_todas_las_pantallas_abren_y_cada_paso_lleva_al_siguiente(): void
    {
        $alta = $this->altas()->crear();
        $url = "/cuentas/configurar/{$alta->token}";
        $this->paso($alta, 'clinica', ['pais' => 'SV', 'clinica' => 'Clínica Sol', 'especialidad' => 'Pediatría', 'telefono' => '2222-3333', 'direccion' => 'San Salvador, centro'])->assertRedirect("{$url}/doctor");
        $this->get("{$url}/doctor")->assertOk()->assertSee('JVPM');
        // Dr. o Dra. lo dice el doctor: si se lo salta, se le pregunta. «Solo mi nombre» sí vale.
        $sinTitulo = ['doctor' => 'Juan Sol', 'junta' => '99', 'correo' => 'juan@sol.test'];
        $this->followingRedirects()->paso($alta, 'doctor', $sinTitulo)->assertSee('Escoge cómo te presentas.');
        $this->paso($alta, 'doctor', ['tratamiento' => ''] + $sinTitulo)->assertSessionHasNoErrors();
        $this->paso($alta, 'doctor', ['tratamiento' => 'Dr.', 'doctor' => 'Juan Sol', 'junta' => '99', 'correo' => 'juan@sol.test'])->assertRedirect("{$url}/horario");
        // Lo propuesto no cuenta como contestado: si se va aquí, al volver sigue aquí.
        $this->get($url)->assertRedirect("{$url}/horario");
        $this->get("{$url}/horario")->assertOk();
        $this->paso($alta, 'horario', ['horario' => $this->horario(), 'duracion' => '20'])->assertRedirect("{$url}/equipo");
        $this->get("{$url}/equipo")->assertOk()->assertSee('Dr. Juan Sol');
        $this->paso($alta, 'equipo', ['asistente' => '0', 'administra' => 'doctor'])->assertRedirect("{$url}/receta");
        // El recetario impreso pone solo el logo: hay que avisarlo antes de escoger.
        $this->get("{$url}/receta")->assertOk()->assertSee('Recetario impreso')
            ->assertSee('Escógelo solo si tu logo ya trae el nombre de tu clínica.')
            // Los nombres internos de los diseños son clínicas de otros clientes.
            ->assertDontSee('avatrauma')->assertDontSee('beltran')->assertDontSee('genesis');
        $this->paso($alta, 'receta', ['diseno' => 'recetario', 'colores' => 'azul'])->assertRedirect("{$url}/revisar");
        $this->get("{$url}/revisar")->assertOk()->assertSee('Enviar mis datos')->assertSee('JVPM 99');
        // Una corrección con todo completo vuelve al resumen.
        $this->paso($alta, 'equipo', ['asistente' => '0', 'administra' => 'doctor'])->assertRedirect("{$url}/revisar");
    }

    public function test_los_errores_se_explican_y_no_se_guarda_nada(): void
    {
        $alta = $this->altas()->crear();
        $this->paso($alta, 'clinica', ['pais' => 'US', 'clinica' => 'www.spam.com', 'especialidad' => 'otra', 'especialidad_otra' => 'Odontología', 'telefono' => '123', 'direccion' => ''])
            ->assertRedirect("/cuentas/configurar/{$alta->token}/clinica")
            ->assertSessionHasErrors(['pais', 'clinica', 'especialidad_otra', 'telefono', 'direccion']);
        $this->assertNull($alta->refresh()->dato('clinica'));

        $this->paso($alta, 'horario', ['horario' => $this->horario([0 => ['abierto' => '1', 'desde' => '17:00', 'hasta' => '08:00']]), 'duracion' => '2'])
            ->assertSessionHasErrors(['horario.0', 'duracion']);
        $this->paso($alta, 'horario', ['duracion' => '30'])->assertSessionHasErrors('horario');
        $this->paso($alta, 'doctor', ['doctor' => 'Ana', 'correo' => 'hello@fstudios.dev'])->assertSessionHasErrors(['junta', 'correo']);

        // Cada quien con su correo: el sistema no admite dos usuarios con el mismo.
        $this->paso($alta, 'doctor', ['tratamiento' => 'Dra.', 'doctor' => 'Ana Pérez', 'junta' => '1', 'correo' => 'ana@correo.test']);
        $this->paso($alta, 'equipo', ['asistente' => '1', 'asistente_nombre' => 'Luisa', 'asistente_correo' => 'ANA@correo.test', 'administra' => 'otra', 'admin_nombre' => 'Carlos', 'admin_correo' => 'ana@correo.test'])
            ->assertSessionHasErrors(['asistente_correo', 'admin_correo']);
    }

    public function test_el_logo_se_redibuja_y_da_los_colores(): void
    {
        $alta = $this->altas()->crear();
        $url = "/cuentas/configurar/{$alta->token}/logo";
        $imagen = imagecreatetruecolor(1600, 400);
        imagefill($imagen, 0, 0, imagecolorallocate($imagen, 11, 94, 64));
        imagepng($imagen, $ruta = tempnam(sys_get_temp_dir(), 'logo'));

        $r = $this->post($url, ['logo' => new UploadedFile($ruta, 'logo.png', 'image/png', null, true)])->assertOk();
        $this->assertSame('#0B5E40', $r->json('principal'));
        [$ancho, $alto] = getimagesizefromstring($this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());
        $this->assertSame([800, 200], [$ancho, $alto]);
        $this->assertSame('logo', $alta->refresh()->dato('colores'));

        $this->post($url, ['logo' => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')])->assertStatus(422)->assertJsonStructure(['error']);
        $this->delete($url)->assertOk();
        $this->assertNull($alta->refresh()->logo);
        $this->assertNull($alta->dato('colores'));
        $this->assertSame([], Storage::allFiles('altas'));
    }

    public function test_al_enviar_se_avisa_a_jose_una_sola_vez_y_el_doctor_aun_puede_corregir(): void
    {
        $alta = $this->enviada();
        $this->assertSame('enviada', $alta->estado);
        $this->assertSame('clinicaoneillhijos', $alta->subdominio);
        $this->paso($alta, 'clinica', ['pais' => 'GT', 'clinica' => 'Clínica Nueva', 'especialidad' => 'Pediatría', 'telefono' => '5555-1234', 'direccion' => 'Zona 10, Guatemala']);
        $this->post("/cuentas/configurar/{$alta->token}/enviar");

        $this->assertSame('Clínica Nueva', $alta->refresh()->dato('clinica'));
        Mail::assertSent(Aviso::class, 1);
        Mail::assertSent(Aviso::class, fn ($m) => str_contains($m->asunto, 'llenó su formulario') && $m->hasTo('hello@fstudios.dev'));
        $this->get($alta->enlace())->assertOk()->assertSee('Recibimos los datos');
        $this->actingAs($this->jose())->get('/cuentas/instancias')->assertOk()->assertSee('Revisar y crear')->assertSee(route('altas.show', $alta));
    }

    public function test_no_se_envia_ni_se_crea_un_formulario_incompleto(): void
    {
        $alta = $this->altas()->crear();
        $this->post("/cuentas/configurar/{$alta->token}/enviar")->assertRedirect("/cuentas/configurar/{$alta->token}/clinica");
        $this->assertSame('abierta', $alta->refresh()->estado);

        $alta->update(['estado' => 'enviada']);
        $this->crear($alta, ['subdominio' => 'nueva'])->assertSessionHas('error');
        $this->assertSame('enviada', $alta->refresh()->estado);
    }

    public function test_jose_no_aprueba_algo_distinto_de_lo_que_vio(): void
    {
        $alta = $this->enviada();
        $huella = $alta->huella();
        $this->paso($alta, 'doctor', ['tratamiento' => 'Dra.', 'doctor' => 'Ana Pérez', 'junta' => '777', 'correo' => 'otra@correo.test']);
        $this->crear($alta->refresh(), ['huella' => $huella])->assertSessionHas('error');
        $this->assertSame('enviada', $alta->refresh()->estado);
    }

    public function test_el_subdominio_se_revisa_antes_de_crear(): void
    {
        $this->altas()->crear()->update(['subdominio' => 'ocupado']);
        $carpeta = sys_get_temp_dir().'/instancias-'.uniqid();
        mkdir("{$carpeta}/deotro.clinea.app", recursive: true);
        config(['clinea.altas.carpeta_instancias' => $carpeta]);

        $alta = $this->enviada();
        foreach (['ocupado', 'deotro', 'www', '9abc', 'con espacio', 'a;rm -rf', '-x', ''] as $malo) {
            $this->crear($alta, ['subdominio' => $malo])->assertSessionHas('error');
            $this->assertSame('enviada', $alta->refresh()->estado, $malo);
        }
        $this->crear($alta, ['subdominio' => 'DraAna'])->assertSessionHas('ok');
        $this->assertSame(['aprobada', 'draana', true], [$alta->refresh()->estado, $alta->subdominio, $alta->con_whatsapp]);
        rmdir("{$carpeta}/deotro.clinea.app");
        rmdir($carpeta);
    }

    public function test_el_servidor_recibe_la_ficha_y_los_accesos_llegan_a_cada_quien(): void
    {
        $s = Suscripcion::create(['pais' => 'GT', 'plan' => 'whatsapp', 'tipo' => 'unico', 'estado' => 'activa', 'monto' => 13, 'dia_cobro' => 5,
            'nombre_contacto' => 'Dra. Ana Pérez', 'clinica' => 'Clínica Ana', 'email' => 'ana@correo.test', 'whatsapp' => '+502 5555 1234']);
        $alta = $this->altas()->paraSuscripcion($s);
        $this->assertTrue($this->altas()->paraSuscripcion($s)->is($alta));
        $this->assertSame(['Dra.', 'Ana Pérez', true], [$alta->dato('tratamiento'), $alta->dato('doctor'), $alta->con_whatsapp]);

        $this->llenar($alta, ['equipo' => ['administra' => 'otra', 'admin_nombre' => 'Carlos Ruiz', 'admin_correo' => 'carlos@correo.test']]);
        $this->post("/cuentas/configurar/{$alta->token}/enviar");
        $this->assertNull($this->altas()->siguiente(), 'Nada se crea sin que José apruebe');
        $this->crear($alta->refresh());

        $pedido = $this->altas()->siguiente();
        $this->assertSame(['clinicaoneillhijos', true, null], [$pedido['subdominio'], $pedido['whatsapp'], $pedido['logo']]);
        $ficha = $pedido['ficha'];
        $this->assertSame("Clínica O'Neill & Hijos", $ficha['clinica']);
        $this->assertSame(['nombre' => 'Carlos Ruiz', 'correo' => 'carlos@correo.test'], $ficha['administrador']);
        $this->assertSame(['desde' => '12:00', 'hasta' => '14:00'], $ficha['pausa']);
        $this->assertSame(['diseno' => 'reumatologia', 'paleta' => null, 'principal' => '#0B5E40', 'acento' => '#B8995A'], $ficha['receta']);
        $this->assertSame('hello@fstudios.dev', $ficha['super_admin']);
        $this->assertSame([true, false], [$ficha['horario'][4]['abierto'], $ficha['horario'][6]['abierto']]);

        // El doctor ya no puede cambiar nada mientras se crea.
        auth()->logout();
        $this->paso($alta, 'clinica', ['clinica' => 'Otra'])->assertRedirect($alta->enlace());
        // Si el servidor se reinició a medias, se vuelve a entregar la misma.
        $this->assertSame($alta->id, $this->altas()->siguiente()['id']);

        $this->altas()->quedoLista($alta->refresh(), $this->accesos());
        $this->assertSame('lista', $alta->refresh()->estado);
        $this->assertNotNull($s->refresh()->instancia_lista_at);
        $this->assertStringNotContainsString('clave-super', json_encode(\DB::table('altas')->first()));
        $this->assertNull($this->altas()->siguiente());

        Mail::assertSent(AccesosClinica::class, 2);
        Mail::assertSent(AccesosClinica::class, function (AccesosClinica $m) {
            if (! $m->hasTo('carlos@correo.test')) {
                return false;
            }
            $m->assertSeeInHtml('clave-doctora')->assertSeeInHtml('clave-asistente')->assertSeeInText('clave-doctora')
                ->assertDontSeeInHtml('clave-super')->assertDontSeeInText('clave-super')->assertDontSeeInHtml('per administrador');

            return true;
        });
        Mail::assertSent(AccesosClinica::class, function (AccesosClinica $m) {
            if (! $m->hasTo('hello@fstudios.dev')) {
                return false;
            }
            $m->assertSeeInHtml('clave-super')->assertSeeInHtml('hello@fstudios.dev')->assertSeeInText('clave-super');

            return true;
        });

        $this->actingAs($this->jose())->post("/cuentas/instancias/{$alta->id}/accesos")->assertSessionHas('ok');
        Mail::assertSent(AccesosClinica::class, 4);
        $this->travel(8)->days();
        $this->artisan('cuentas:altas-limpiar');
        $this->assertNull($alta->refresh()->accesos);
        $this->get("/cuentas/instancias/{$alta->id}")->assertOk()->assertSee('Abrir clinicaoneillhijos.clinea.app');
    }

    public function test_si_se_detiene_se_avisa_solo_a_jose_y_se_puede_reintentar(): void
    {
        $alta = $this->enviada();
        $this->crear($alta);
        $this->altas()->siguiente();
        $this->altas()->seDetuvo($alta->refresh(), '✗ Falló: Emitir el certificado SSL');

        Mail::assertNotSent(AccesosClinica::class);
        Mail::assertSent(Aviso::class, fn ($m) => str_contains($m->asunto, 'se detuvo'));
        $this->get("/cuentas/instancias/{$alta->id}")->assertOk()->assertSee('Emitir el certificado SSL');
        // José corrige con el enlace; el doctor (sin sesión) no.
        $this->get("/cuentas/configurar/{$alta->token}/clinica")->assertOk();
        auth()->logout();
        $this->get("/cuentas/configurar/{$alta->token}/clinica")->assertRedirect($alta->enlace());

        // Lo creado a medias ya tiene nombre: aunque pida otro, sigue el mismo.
        $this->crear($alta->refresh(), ['subdominio' => 'otro'])->assertSessionHas('ok');
        $this->assertSame(['aprobada', 'clinicaoneillhijos'], [$alta->refresh()->estado, $alta->subdominio]);

        $this->expectException(RuntimeException::class);
        $this->altas()->quedoLista($alta, $this->accesos());
    }

    public function test_anular_cierra_el_enlace_y_libera_el_nombre(): void
    {
        $alta = $this->enviada();
        $this->actingAs($this->jose())->post("/cuentas/instancias/{$alta->id}/anular")->assertRedirect('/cuentas/instancias');
        $this->get($alta->enlace())->assertNotFound();
        $this->assertNull($this->altas()->problemaSubdominio('clinicaoneillhijos'));
        $this->get('/cuentas/instancias')->assertOk()->assertSee('Anulada');
    }

    public function test_la_bienvenida_lleva_el_enlace_del_formulario(): void
    {
        $s = Suscripcion::create(['pais' => 'SV', 'plan' => 'expediente', 'estado' => 'suscrita', 'monto' => 9, 'dia_cobro' => 5, 'suscrita_at' => now(),
            'nombre_contacto' => 'Juan Sol', 'clinica' => 'Clínica Sol', 'email' => 'juan@sol.test', 'whatsapp' => '+503 7000 0000']);
        app(Bienvenidas::class)->enviar($s);

        Mail::assertSent(Bienvenida::class, function (Bienvenida $m) {
            $html = $m->render();
            $enlace = Alta::sole()->enlace();
            $m->assertSeeInText($enlace);

            return str_contains($html, $enlace);
        });
        $s->refresh();
        // Las horas prometidas corren desde que manda sus datos.
        $this->assertNull($s->instanciaPrometidaPara());
        $this->actingAs($this->jose())->get("/cuentas/{$s->id}")->assertOk()->assertSee('falta que llene su formulario');
        // Reenviarla no crea otro formulario ni cambia el enlace.
        app(Bienvenidas::class)->enviar($s, otraVez: true);
        $this->assertSame(1, Alta::count());
    }
}
