<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

class CandidateVerifyEmail extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    protected function verificationUrl($notifiable): string
    {
        return URL::temporarySignedRoute('candidat.verification.verifier', now()->addHours(48), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ]);
    }

    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirmez votre adresse e-mail')
            ->greeting('Bonjour,')
            ->line('Merci d\'avoir créé votre espace candidat. Cliquez sur le bouton ci-dessous pour confirmer votre adresse e-mail.')
            ->action('Confirmer mon adresse', $url)
            ->line('Ce lien est valable 48 heures. Si vous n\'avez pas créé de compte, ignorez ce message.')
            ->salutation('L\'équipe Ressources humaines');
    }
}
