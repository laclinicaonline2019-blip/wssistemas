<?php

namespace App\Modules\Platform\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Boas-vindas da contratação online (e aviso de nova clínica para a plataforma). */
class SignupWelcomeMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $clinicName,
        public readonly string $personName,
        public readonly string $planName,
        public readonly ?string $trialEndsOn,
        public readonly bool $forPlatform = false,
    ) {}

    public function envelope(): Envelope
    {
        $brand = config('wsfacilitsaude.brand.name');

        return new Envelope(subject: $this->forPlatform
            ? "{$brand}: nova clínica cadastrada — {$this->clinicName}"
            : "Bem-vindo ao {$brand}!");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.signup-welcome');
    }
}
