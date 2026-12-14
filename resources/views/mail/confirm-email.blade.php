<x-mail::message>
# Olá, {{ $name }}!

Falta só um passo para começar a sua primeira fase no ZeraFase: confirme que este e-mail é seu.

<x-mail::button :url="$url">
Confirmar e-mail
</x-mail::button>

<x-mail::panel>
**Depois de confirmar:** procure a sua turma no ZeraFase e peça para entrar. Quando o professor aprovar, as atividades da turma aparecem para você, valendo XP e SenaCoins.
</x-mail::panel>

O link vale por {{ $minutes }} minutos. Se ele expirar, entre no ZeraFase e peça um novo.

Se você não criou uma conta, ignore este e-mail.

Até a próxima fase,<br>
Equipe ZeraFase

<x-slot:subcopy>
Se o botão não funcionar, copie e cole este endereço no navegador:<br>
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
