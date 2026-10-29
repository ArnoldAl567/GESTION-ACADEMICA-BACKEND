<?php

namespace App\Servicios;

use App\Models\Guardian;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CuentaApoderadoServicio
{
    // Se ejecuta dentro de la misma transacción que guarda al apoderado.
    public function sincronizar(Guardian $apoderado, array $datos): int
    {
        $id = $apoderado->user_id ?? $datos['user_id'] ?? null;
        $correo = mb_strtolower(trim($datos['email']));
        if (User::whereRaw('LOWER(email) = ?', [$correo])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw ValidationException::withMessages(['email' => 'Este correo ya pertenece a otra cuenta de acceso.']);
        }
        $usuario = $id ? User::lockForUpdate()->findOrFail($id) : new User;
        if ($id && $usuario->accessScope() !== 'padre') {
            throw ValidationException::withMessages(['email' => 'La cuenta vinculada debe tener perfil de apoderado.']);
        }
        if (! $id) {
            if (empty($datos['password'])) {
                throw ValidationException::withMessages(['password' => 'Ingresa una contraseña para crear la cuenta de acceso.']);
            }
            $usuario->role = 'padre';
            $usuario->password = $datos['password'];
            $usuario->active = true;
        }
        $usuario->name = $datos['name'];
        $usuario->email = $correo;
        $usuario->save();

        return $usuario->id;
    }
}
