<?php

namespace App\Services\Tienda;

use App\Actions\Tienda\GestionarCarrito;
use App\Enums\EstadoCarrito;
use App\Models\Carrito;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Identifica el carrito de la solicitud.
 *
 * - Usuario autenticado: su carrito `activo` (a lo sumo uno). Si además trae la cookie de un carrito de invitado
 *   activo, se fusiona en el suyo y la cookie se elimina (fusión al iniciar sesión).
 * - Invitado: el `uuid` de la cookie `pagos.carrito.cookie`. La cookie viaja cifrada y firmada por el middleware
 *   `EncryptCookies`, por lo que no se puede adivinar ni alterar el carrito de otra persona.
 */
class ResolutorCarrito
{
    public function __construct(private readonly GestionarCarrito $carritos) {}

    public function actual(Request $request, bool $crear = false): ?Carrito
    {
        /** @var User|null $usuario */
        $usuario = $request->user();
        $invitado = $this->carritoInvitado($request);

        if ($usuario !== null) {
            $carrito = $this->carritos->carritoDeUsuario($usuario, $crear || $invitado !== null);

            if ($invitado !== null && $carrito !== null) {
                $this->carritos->fusionar($invitado, $carrito);
                Cookie::queue(Cookie::forget($this->nombreCookie()));
            }

            return $carrito;
        }

        if ($invitado !== null || ! $crear) {
            return $invitado;
        }

        $carrito = Carrito::query()->forceCreate([
            'uuid' => (string) Str::uuid(),
            'estado' => EstadoCarrito::Activo,
            'ultima_actividad_en' => CarbonImmutable::now(),
        ]);

        $dias = config('pagos.carrito.dias_vigencia_invitado');
        Cookie::queue($this->nombreCookie(), $carrito->uuid, (is_int($dias) ? $dias : 30) * 24 * 60, secure: $request->isSecure(), httpOnly: true, sameSite: 'lax');

        return $carrito;
    }

    private function carritoInvitado(Request $request): ?Carrito
    {
        $uuid = $request->cookie($this->nombreCookie());

        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return null;
        }

        return Carrito::query()
            ->where('uuid', $uuid)
            ->whereNull('usuario_id')
            ->where('estado', EstadoCarrito::Activo)
            ->first();
    }

    private function nombreCookie(): string
    {
        $nombre = config('pagos.carrito.cookie');

        return is_string($nombre) ? $nombre : 'krea_carrito';
    }
}
