<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RutaResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Inicio de sesion para la app movil. Devuelve un token Sanctum de larga
     * duracion que el dispositivo guarda para poder trabajar sin conexion.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::where('email', $data['login'])
            ->orWhere('celular', $data['login'])
            ->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['Las credenciales no son correctas.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['El usuario esta inactivo.'],
            ]);
        }

        $token = $user->createToken($data['device_name'] ?? 'app-movil')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'token' => $token,
            'user' => new UserResource($user),
            'rutas' => RutaResource::collection($user->rutas()->get()),
        ]);
    }

    /**
     * Verifica si un celular o correo existe (paso 1 del login calculadora).
     */
    public function checkLogin(Request $request)
    {
        $data = $request->validate(['login' => ['required', 'string']]);

        $existe = User::where('email', $data['login'])
            ->orWhere('celular', $data['login'])
            ->exists();

        return response()->json(['status' => 'success', 'exists' => $existe]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'user' => new UserResource($user),
            'rutas' => RutaResource::collection($user->rutas()->get()),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['status' => 'success', 'message' => 'Sesion cerrada.']);
    }
}
