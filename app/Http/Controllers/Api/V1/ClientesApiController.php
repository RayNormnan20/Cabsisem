<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ClienteResource;
use App\Models\Clientes;
use App\Models\LogActividad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * CRUD de clientes para la app movil.
 *
 * Replica el comportamiento del recurso web (ClientesResource): mismas reglas
 * de validacion, mismas validaciones de permiso (Spatie) y la misma regla de
 * eliminacion (no se puede borrar un cliente con creditos asignados).
 */
class ClientesApiController extends Controller
{
    /**
     * Registra un cliente nuevo en la ruta indicada.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('Crear Clientes'), 403, 'No tiene permiso para crear clientes.');

        $data = $request->validate($this->reglas());

        $idRuta = (int) $data['id_ruta'];
        $this->autorizarRuta($request, $idRuta);

        $cliente = new Clientes();
        $cliente->fill($this->datos($data));
        $cliente->id_ruta = $idRuta;
        $cliente->id_usuario_creador = $user->id;
        if (! empty($data['foto1_base64'])) {
            $cliente->foto1_path = $this->guardarFotoBase64($data['foto1_base64']);
        }
        if (! empty($data['foto2_base64'])) {
            $cliente->foto2_path = $this->guardarFotoBase64($data['foto2_base64']);
        }
        $cliente->save();

        LogActividad::registrar(
            'Clientes',
            'Registró un nuevo cliente',
            [
                'cliente_id' => $cliente->id_cliente,
                'documento' => $cliente->numero_documento,
                'nombre_completo' => $cliente->nombre . ' ' . $cliente->apellido,
                'negocio' => $cliente->nombre_negocio ?? 'Sin negocio',
            ],
            $user->id
        );

        return response()->json([
            'status' => 'success',
            'data' => new ClienteResource($cliente),
        ], 201);
    }

    /**
     * Actualiza los datos de un cliente existente.
     */
    public function update(Request $request, int $idCliente)
    {
        $user = $request->user();
        abort_unless($user->can('Actualizar Clientes'), 403, 'No tiene permiso para actualizar clientes.');

        $cliente = Clientes::findOrFail($idCliente);
        $this->autorizarRuta($request, (int) $cliente->id_ruta);

        $data = $request->validate($this->reglas(false));

        $cliente->fill($this->datos($data));
        if (! empty($data['foto1_base64'])) {
            $cliente->foto1_path = $this->reemplazarFoto($cliente->foto1_path, $data['foto1_base64']);
        }
        if (! empty($data['foto2_base64'])) {
            $cliente->foto2_path = $this->reemplazarFoto($cliente->foto2_path, $data['foto2_base64']);
        }
        $cliente->save();

        LogActividad::registrar(
            'Clientes',
            'Actualizó los datos del cliente: ' . $cliente->nombre . ' ' . $cliente->apellido,
            [
                'cliente_id' => $cliente->id_cliente,
                'documento' => $cliente->numero_documento,
                'nombre_completo' => $cliente->nombre . ' ' . $cliente->apellido,
                'cambios_realizados' => $cliente->getChanges(),
            ],
            $user->id
        );

        return response()->json([
            'status' => 'success',
            'data' => new ClienteResource($cliente),
        ]);
    }

    /**
     * Elimina un cliente respetando la regla del web: no se puede borrar si
     * tiene creditos asignados (de cualquier estado, no solo activos).
     */
    public function destroy(Request $request, int $idCliente)
    {
        $user = $request->user();
        abort_unless($user->can('Eliminar Clientes'), 403, 'No tiene permiso para eliminar clientes.');

        $cliente = Clientes::findOrFail($idCliente);
        $this->autorizarRuta($request, (int) $cliente->id_ruta);

        if ($cliente->creditos()->count() > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "No se puede eliminar el cliente {$cliente->nombre_completo} porque tiene créditos asignados.",
            ], 422);
        }

        LogActividad::registrar(
            'Clientes',
            'Eliminó al cliente: ' . $cliente->nombre . ' ' . $cliente->apellido,
            [
                'cliente_id' => $cliente->id_cliente,
                'documento' => $cliente->numero_documento,
                'nombre_completo' => $cliente->nombre . ' ' . $cliente->apellido,
                'datos_eliminados' => $cliente->toArray(),
            ],
            $user->id
        );

        $cliente->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Cliente eliminado exitosamente',
        ]);
    }

    /**
     * Reglas de validacion (mismas del formulario web).
     *
     * @return array<string, mixed>
     */
    private function reglas(bool $crear = true): array
    {
        return [
            'id_ruta' => $crear ? ['required', 'integer'] : ['sometimes', 'integer'],
            'id_tipo_documento' => ['required', 'integer', 'exists:tipo_documentos,id_tipo_documento'],
            'numero_documento' => ['required', 'string', 'max:20'],
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            'celular' => ['nullable', 'string', 'max:20'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'direccion' => ['required', 'string', 'max:255'],
            'direccion2' => ['nullable', 'string', 'max:255'],
            'ciudad' => ['nullable', 'string', 'max:100'],
            'nombre_negocio' => ['nullable', 'string', 'max:100'],
            'activo' => ['nullable', 'boolean'],
            'foto1_base64' => ['nullable', 'string'],
            'foto2_base64' => ['nullable', 'string'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function datos(array $data): array
    {
        return [
            'id_tipo_documento' => $data['id_tipo_documento'],
            'numero_documento' => $data['numero_documento'],
            'nombre' => $data['nombre'],
            'apellido' => $data['apellido'],
            'celular' => $data['celular'] ?? null,
            'telefono' => $data['telefono'] ?? null,
            'direccion' => $data['direccion'],
            'direccion2' => $data['direccion2'] ?? null,
            'ciudad' => $data['ciudad'] ?? null,
            'nombre_negocio' => $data['nombre_negocio'] ?? null,
            'activo' => $data['activo'] ?? true,
        ];
    }

    private function autorizarRuta(Request $request, int $idRuta): void
    {
        $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();

        abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
    }

    /**
     * Guarda la foto enviada en base64 y devuelve su ruta relativa.
     */
    private function guardarFotoBase64(string $base64): ?string
    {
        $extension = 'jpg';

        if (preg_match('/^data:image\/([a-zA-Z0-9]+);base64,/', $base64, $coincidencias)) {
            $extension = strtolower($coincidencias[1]) === 'jpeg' ? 'jpg' : strtolower($coincidencias[1]);
            $base64 = substr($base64, strlen($coincidencias[0]));
        }

        $binario = base64_decode($base64, true);

        if ($binario === false) {
            return null;
        }

        $ruta = 'clientes/fotos/' . uniqid('cliente_', true) . '.' . $extension;

        Storage::disk('public')->put($ruta, $binario);

        return $ruta;
    }

    /**
     * Reemplaza una foto existente guardando la nueva (y borrando la anterior).
     */
    private function reemplazarFoto(?string $anterior, string $base64): ?string
    {
        $nueva = $this->guardarFotoBase64($base64);

        if ($nueva && $anterior && Storage::disk('public')->exists($anterior)) {
            Storage::disk('public')->delete($anterior);
        }

        return $nueva ?? $anterior;
    }
}
