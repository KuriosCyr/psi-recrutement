<x-mail::message>
{{-- Un simple retour à la ligne saisi par l'administrateur reste un retour à la ligne (signature, adresse). --}}
{!! preg_replace('/(?<=\S)\r?\n(?=\S)/', "  \n", $body) !!}

<x-mail::subcopy>
{{ config('app.name') }} — Ce message est envoyé automatiquement, merci de ne pas y répondre.
</x-mail::subcopy>
</x-mail::message>
