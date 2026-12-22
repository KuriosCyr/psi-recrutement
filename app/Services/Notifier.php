<?php

namespace App\Services;

use App\Mail\TemplateMail;
use Illuminate\Support\Facades\Mail;

/** Envoi (en file d'attente) des e-mails à gabarit. */
class Notifier
{
    /** @param array{path: string, name: string}|null $file */
    public static function send(?string $to, string $templateKey, array $data = [], ?array $file = null): bool
    {
        if ($to === null || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        Mail::to($to)->queue(new TemplateMail($templateKey, $data, $file));

        return true;
    }
}
