<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aperçu ou envoi d'essai d'un modèle avec des données fictives. Envoyé sans file d'attente, pour voir tout de suite une erreur SMTP. */
class TemplatePreview extends Mailable
{
    public function __construct(public string $previewSubject, public string $previewBody) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Essai] '.trim(preg_replace('/\s+/', ' ', $this->previewSubject)));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.gabarit', with: ['body' => $this->previewBody]);
    }
}
