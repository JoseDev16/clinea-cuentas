<?php

namespace App\Mail;

use App\Models\Alta;
use App\Services\Bienvenidas;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * La clínica quedó creada: dirección y usuarios con su contraseña. La copia
 * interna (para FSTUDIOS) lleva además el súper administrador.
 */
class AccesosClinica extends Mailable
{
    use Queueable;

    /** @param array{nombre: string, correo: string} $administrador */
    public function __construct(public Alta $alta, public array $administrador, public bool $interno = false) {}

    /** @return list<array<string, string>> */
    public function accesos(): array
    {
        return array_values(array_filter($this->alta->accesos ?? [], fn ($a) => $this->interno || $a['tipo'] !== 'super_admin'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), config('clinea.marca')),
            replyTo: [new Address(config('clinea.correo_soporte'), 'Equipo de '.config('clinea.marca'))],
            subject: $this->interno
                ? 'Clinea: lista '.$this->alta->dominio().' — accesos y súper administrador'
                : $this->alta->nombre().' ya está lista en '.config('clinea.marca').': tus accesos',
        );
    }

    public function content(): Content
    {
        $whatsapp = (string) config('clinea.whatsapp_soporte');

        return new Content(
            view: 'mail.accesos',
            text: 'mail.accesos-texto',
            with: [
                'accesos' => $this->accesos(),
                'url' => 'https://'.$this->alta->dominio(),
                'marca' => config('clinea.marca'),
                'whatsappUrl' => 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Hola, soy de '.$this->alta->nombre().'. Acabo de recibir mis accesos de Clinea.'),
                'whatsappVisible' => Bienvenidas::telefonoVisible($whatsapp),
                'correo' => config('clinea.correo_soporte'),
                'direccion' => config('clinea.direccion_fstudios'),
            ],
        );
    }
}
