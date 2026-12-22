<?php

namespace App\Mail;

use App\Support\EmailTemplates;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mail construit à partir d'un gabarit modifiable par l'administrateur. Toujours mis en file d'attente. */
class TemplateMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, scalar|null>  $data  Variables du gabarit
     * @param  array{path: string, name: string}|null  $file  Pièce jointe sur le disque privé
     */
    public function __construct(public string $templateKey, public array $data = [], public ?array $file = null) {}

    public function envelope(): Envelope
    {
        $subject = EmailTemplates::find($this->templateKey)->render($this->data)['subject'];

        return new Envelope(subject: trim(preg_replace('/\s+/', ' ', $subject)));
    }

    public function content(): Content
    {
        // Les valeurs viennent en partie des candidats : on les neutralise avant le rendu Markdown.
        $safe = array_map(fn ($v) => e((string) $v), $this->data);

        return new Content(markdown: 'mail.gabarit', with: [
            'body' => EmailTemplates::find($this->templateKey)->render($safe)['body'],
        ]);
    }

    public function attachments(): array
    {
        return $this->file ? [Attachment::fromStorageDisk('local', $this->file['path'])->as($this->file['name'])] : [];
    }
}
