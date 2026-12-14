<?php

namespace Tests\Feature;

use App\Mail\ReservaConfirmadaMail;
use App\Models\Charla;
use App\Models\NotificacionEmail;
use App\Models\Reserva;
use App\Models\Role;
use App\Models\Sala;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReservaEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('roles', fn (Blueprint $table) => $table->increments('id_rol'));
        Schema::create('usuarios', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->unsignedInteger('id_rol');
            $table->string('nombre');
            $table->string('apellidos');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->boolean('activo')->default(true);
        });
        Schema::create('salas', fn (Blueprint $table) => $table->increments('id_sala'));
        Schema::create('charlas', function (Blueprint $table) {
            $table->increments('id_charla');
            $table->unsignedInteger('id_organizador');
            $table->unsignedInteger('id_sala');
            $table->string('titulo');
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->unsignedInteger('aforo_maximo');
            $table->string('estado')->default('publicada');
        });
        Schema::create('reservas', function (Blueprint $table) {
            $table->increments('id_reserva');
            $table->unsignedInteger('id_usuario');
            $table->unsignedInteger('id_charla');
            $table->dateTime('fecha_reserva')->nullable();
            $table->string('estado')->default('pendiente');
            $table->string('observaciones')->nullable();
        });
        Schema::create('notificaciones_email', function (Blueprint $table) {
            $table->increments('id_email');
            $table->unsignedInteger('id_reserva');
            $table->string('destinatario');
            $table->string('tipo');
            $table->dateTime('fecha_envio')->nullable();
            $table->string('estado_envio');
            $table->text('error')->nullable();
        });
    }

    public function test_creating_a_reservation_sends_and_records_a_confirmation_email(): void
    {
        Mail::fake();
        $role = Role::create([]);
        $user = User::create(['id_rol' => $role->id_rol, 'nombre' => 'Ada', 'apellidos' => 'Lovelace', 'email' => 'ada@example.test', 'password_hash' => 'hash']);
        $sala = Sala::create([]);
        $charla = Charla::create(['id_organizador' => $user->id_usuario, 'id_sala' => $sala->id_sala, 'titulo' => 'Laravel', 'fecha' => '2026-12-20', 'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'aforo_maximo' => 20]);

        $this->postJson('/api/reservas', ['id_usuario' => $user->id_usuario, 'id_charla' => $charla->id_charla])
            ->assertCreated();

        Mail::assertSent(ReservaConfirmadaMail::class, fn (ReservaConfirmadaMail $mail) => $mail->hasTo($user->email));
        $this->assertDatabaseHas('notificaciones_email', ['destinatario' => $user->email, 'estado_envio' => 'enviado']);
    }
}
