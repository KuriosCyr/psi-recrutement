<x-mail::message>
{!! $body !!}

<x-mail::subcopy>
{{ config('app.name') }} — Ce message est envoyé automatiquement, merci de ne pas y répondre.
</x-mail::subcopy>
</x-mail::message>
