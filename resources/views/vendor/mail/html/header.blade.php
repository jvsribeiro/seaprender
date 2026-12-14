@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/logo.png') }}" class="logo" width="190" height="48" alt="{{ trim($slot) }}">
</a>
</td>
</tr>
