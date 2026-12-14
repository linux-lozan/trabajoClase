<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Models\Charla;
use App\Models\NotificacionEmail;
use App\Mail\ReservaConfirmadaMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class ReservaController extends Controller
{
    public function index()
    {
        return Reserva::query()->with(['user', 'charla'])->get();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_usuario' => ['required', 'integer', Rule::exists('usuarios', 'id_usuario')],
            'id_charla' => ['required', 'integer', Rule::exists('charlas', 'id_charla')],
            'fecha_reserva' => ['nullable', 'date'],
            'estado' => ['sometimes', Rule::in(['pendiente', 'confirmada', 'cancelada'])],
            'observaciones' => ['nullable', 'string', 'max:255'],
        ]);

        // Verificar si el usuario ya tiene una reserva activa para esta charla
        $existingReservation = Reserva::where('id_usuario', $validated['id_usuario'])
            ->where('id_charla', $validated['id_charla'])
            ->whereIn('estado', ['pendiente', 'confirmada'])
            ->first();

        if ($existingReservation) {
            return response()->json(
                ['message' => 'Ya tienes una reserva activa para esta charla.'],
                409
            );
        }

        // Verificar el aforo de la charla
        $charla = Charla::findOrFail($validated['id_charla']);
        $reservasActuales = Reserva::where('id_charla', $charla->id_charla)
            ->whereIn('estado', ['pendiente', 'confirmada'])
            ->count();

        if ($reservasActuales >= $charla->aforo_maximo) {
            return response()->json(
                ['message' => 'No se pudo completar la reserva. El aforo de la charla está completo.'],
                409
            );
        }

        $reserva = Reserva::create($validated);
        $reserva->load(['user', 'charla']);

        $emailStatus = $this->sendConfirmationEmail($reserva);

        return response()->json([
            'reserva' => $reserva,
            'email_status' => $emailStatus,
        ], 201);
    }

    public function show(Reserva $reserva)
    {
        return $reserva->load(['user', 'charla']);
    }

    public function update(Request $request, Reserva $reserva)
    {
        $validated = $request->validate([
            'id_usuario' => ['sometimes', 'integer', Rule::exists('usuarios', 'id_usuario')],
            'id_charla' => ['sometimes', 'integer', Rule::exists('charlas', 'id_charla')],
            'fecha_reserva' => ['nullable', 'date'],
            'estado' => ['sometimes', Rule::in(['pendiente', 'confirmada', 'cancelada'])],
            'observaciones' => ['nullable', 'string', 'max:255'],
        ]);

        $reserva->fill($validated);
        $reserva->save();

        return $reserva;
    }

    public function destroy(Reserva $reserva)
    {
        $reserva->delete();

        return response()->noContent();
    }

    public function resetAforo(Request $request)
    {
        if (! in_array($request->user()->role?->nombre, ['administrador', 'organizador'], true)) {
            return response()->json(['message' => 'No tienes permiso para reiniciar los aforos.'], 403);
        }

        $reservasCanceladas = Reserva::whereIn('estado', ['pendiente', 'confirmada'])
            ->update(['estado' => 'cancelada']);

        return response()->json(['reservas_canceladas' => $reservasCanceladas]);
    }

    /**
     * Obtener las reservas del usuario actual
     */
    public function getUserReservations($userId)
    {
        return Reserva::where('id_usuario', $userId)
            ->whereIn('estado', ['pendiente', 'confirmada'])
            ->with(['charla'])
            ->get();
    }

    /**
     * Contar reservas activas para una charla
     */
    public function getReservationCountForCharla($charlaId)
    {
        $count = Reserva::where('id_charla', $charlaId)
            ->whereIn('estado', ['pendiente', 'confirmada'])
            ->count();

        return response()->json(['count' => $count]);
    }

    /**
     * Envía la confirmación sin deshacer una reserva que ya se ha creado.
     * El resultado queda registrado para poder comprobarlo desde el panel.
     * Retorna un array con el estado del envío y mensaje descriptivo.
     */
    private function sendConfirmationEmail(Reserva $reserva): array
    {
        try {
            Mail::to($reserva->user->email)->send(new ReservaConfirmadaMail($reserva));

            NotificacionEmail::create([
                'id_reserva' => $reserva->id_reserva,
                'destinatario' => $reserva->user->email,
                'tipo' => 'confirmacion',
                'fecha_envio' => now(),
                'estado_envio' => 'enviado',
            ]);

            return [
                'estado' => 'enviado',
                'mensaje' => 'Correo de confirmación enviado correctamente.',
            ];
        } catch (\Throwable $exception) {
            NotificacionEmail::create([
                'id_reserva' => $reserva->id_reserva,
                'destinatario' => $reserva->user->email,
                'tipo' => 'confirmacion',
                'fecha_envio' => now(),
                'estado_envio' => 'error',
                'error' => $exception->getMessage(),
            ]);

            report($exception);

            return [
                'estado' => 'error',
                'mensaje' => 'No se pudo enviar el correo de confirmación. La reserva se ha guardado correctamente.',
            ];
        }
    }
}
