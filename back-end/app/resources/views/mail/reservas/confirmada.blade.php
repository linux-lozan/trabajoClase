<x-mail::message>
# Reserva confirmada

Hola {{ $reserva->user->nombre }},

Tu plaza para la siguiente charla se ha reservado correctamente:

<x-mail::panel>
**Charla:** {{ $reserva->charla->titulo }}  
**Fecha:** {{ $reserva->charla->fecha->format('d/m/Y') }}  
**Hora de inicio:** {{ \Carbon\Carbon::parse($reserva->charla->hora_inicio)->format('H:i') }}
</x-mail::panel>

Puedes consultar tus reservas desde tu panel de usuario.

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
