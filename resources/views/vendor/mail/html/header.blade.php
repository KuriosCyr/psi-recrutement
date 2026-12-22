@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/logo-fond-blanc.png') }}" width="72" height="72" alt="PSI Bénin" style="display: block; margin: 0 auto 8px;">
{!! $slot !!}
</a>
</td>
</tr>
