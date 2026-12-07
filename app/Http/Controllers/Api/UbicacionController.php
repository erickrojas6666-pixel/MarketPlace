<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class UbicacionController extends Controller
{
    /**
     * Proxy de geocodificación hacia Nominatim (OpenStreetMap).
     *
     * Nominatim limita el uso (~1 petición/seg) y bloquea abusos, por eso:
     * la ruta lleva throttle, la respuesta se cachea un día y hay timeout.
     */
    public function buscarUbicacion(Request $request): JsonResponse
    {
        $request->validate([
            'direccion' => 'required|string|min:3|max:255',
        ]);

        $direccion = trim($request->input('direccion'));
        $clave     = 'nominatim:'.md5(mb_strtolower($direccion));

        try {
            // Si la consulta falla se lanza excepción: Cache::remember NO guarda errores.
            $resultados = Cache::remember($clave, now()->addDay(), function () use ($direccion) {
                $response = Http::withHeaders([
                    'User-Agent' => 'OficiosYaApp/1.0 (contacto@oficiosya.com)', // Requerido por Nominatim
                ])
                    ->timeout(5)
                    ->retry(1, 200, throw: false)
                    ->get('https://nominatim.openstreetmap.org/search', [
                        'q'               => $direccion,
                        'format'          => 'json',
                        'addressdetails'  => 1,
                        'limit'           => 5,
                        'accept-language' => 'es',
                    ]);

                if ($response->failed()) {
                    throw new RuntimeException('Nominatim respondió '.$response->status());
                }

                return $response->json();
            });
        } catch (Throwable $e) {
            Log::warning('Geocodificación: Nominatim no disponible.', ['error' => $e->getMessage()]);

            return response()->json([
                'error' => 'No se pudo consultar el servicio de ubicación.',
            ], 502);
        }

        return response()->json($resultados);
    }

    /**
     * Geocodificación inversa: convierte las coordenadas del botón "Usar mi ubicación actual"
     * en una dirección con texto para la solicitud de un servicio.
     *
     * Privacidad: la app promete que la ubicación de la persona no se guarda en el servidor.
     * Por eso aquí NO hay caché, las coordenadas llegan por POST (no quedan en la URL) y el registro
     * de errores guarda solo el tipo de error (el mensaje de una excepción de conexión puede traer
     * la dirección completa de la consulta, con las coordenadas).
     */
    public function ubicacionInversa(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'OficiosYaApp/1.0 (contacto@oficiosya.com)', // Requerido por Nominatim
            ])
                ->timeout(5)
                ->retry(1, 200, throw: false)
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'lat'             => $datos['lat'],
                    'lon'             => $datos['lng'],
                    'format'          => 'jsonv2',
                    'addressdetails'  => 1,
                    'zoom'            => 18,
                    'accept-language' => 'es',
                ]);

            if ($response->failed()) {
                throw new RuntimeException('Nominatim respondió '.$response->status());
            }

            $lugar = $response->json();
        } catch (Throwable $e) {
            Log::warning('Geocodificación inversa: Nominatim no disponible.', ['clase' => $e::class]);

            return response()->json([
                'error' => 'No se pudo consultar el servicio de ubicación.',
            ], 502);
        }

        // Nominatim responde con un campo "error" cuando no hay nada en ese punto.
        if (! is_array($lugar) || isset($lugar['error'])) {
            return response()->json(['error' => 'No encontramos una dirección para esa ubicación.'], 404);
        }

        $direccion = self::armarDireccion($lugar['address'] ?? [], (string) ($lugar['display_name'] ?? ''));

        if ($direccion === '') {
            return response()->json(['error' => 'No encontramos una dirección para esa ubicación.'], 404);
        }

        return response()->json(['direccion' => $direccion]);
    }

    /**
     * Arma la dirección en el orden en que se escribe en México:
     * "Calle y número, colonia, ciudad, estado, C.P.". Máximo 255 caracteres (el límite del pedido).
     */
    private static function armarDireccion(array $a, string $respaldo): string
    {
        $calle = trim(($a['road'] ?? $a['pedestrian'] ?? $a['footway'] ?? '').' '.($a['house_number'] ?? ''));
        $colonia = $a['neighbourhood'] ?? $a['suburb'] ?? $a['quarter'] ?? null;
        $ciudad = $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? $a['county'] ?? null;
        $cp = isset($a['postcode']) ? 'C.P. '.$a['postcode'] : null;

        $partes = array_filter([
            $calle !== '' ? $calle : null,
            $colonia,
            $ciudad,
            $a['state'] ?? null,
            $cp,
        ]);

        $texto = implode(', ', array_unique($partes));

        if ($texto === '') {
            $texto = trim($respaldo);
        }

        return mb_substr($texto, 0, 255);
    }
}