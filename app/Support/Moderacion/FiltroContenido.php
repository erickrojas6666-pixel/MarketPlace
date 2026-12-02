<?php

namespace App\Support\Moderacion;

/**
 * Filtro de texto para detectar solicitudes que podrían ser peligrosas o ilegales.
 *
 * Es lógica pura (sin base de datos ni configuración global): recibe los textos y las categorías.
 *
 * Qué hace para que no se evada con trucos simples:
 *  - ignora mayúsculas, acentos y signos ("D.R.O.G.A", "dRoGa", "narcótico");
 *  - lee letras separadas ("d r o g a s") y sustituciones típicas ("c0caina", "m4r1hu4n4").
 *
 * Qué NO hace: entender el contexto. Por eso lo ambiguo no se bloquea, se manda a revisión humana.
 */
final class FiltroContenido
{
    public const LIMPIO   = 'limpio';
    public const REVISION = 'revision';
    public const BLOQUEO  = 'bloqueo';

    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n',
    ];

    private const SUSTITUCIONES = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't',
        '@' => 'a', '$' => 's', '!' => 'i',
    ];

    /**
     * @param  iterable<string|null>  $textos  los campos que escribió el cliente
     * @param  array<string, array{etiqueta?: string, bloqueo?: list<string>, revision?: list<string>}>  $categorias
     * @return array{nivel: string, categorias: list<string>}  categorías del nivel más grave encontrado
     */
    public static function evaluar(iterable $textos, array $categorias): array
    {
        $unido = [];
        foreach ($textos as $texto) {
            if (is_string($texto) && trim($texto) !== '') {
                $unido[] = $texto;
            }
        }

        if ($unido === [] || $categorias === []) {
            return ['nivel' => self::LIMPIO, 'categorias' => []];
        }

        $variantes = self::variantes(implode(' . ', $unido));

        $bloqueo  = [];
        $revision = [];

        foreach ($categorias as $clave => $definicion) {
            if (self::contieneAlguna($variantes, $definicion['bloqueo'] ?? [])) {
                $bloqueo[] = (string) $clave;
            }
            if (self::contieneAlguna($variantes, $definicion['revision'] ?? [])) {
                $revision[] = (string) $clave;
            }
        }

        if ($bloqueo !== []) {
            return ['nivel' => self::BLOQUEO, 'categorias' => $bloqueo];
        }

        if ($revision !== []) {
            return ['nivel' => self::REVISION, 'categorias' => $revision];
        }

        return ['nivel' => self::LIMPIO, 'categorias' => []];
    }

    /** Minúsculas, sin acentos y solo letras, números y espacios simples. */
    public static function normalizar(string $texto, bool $sustituirNumeros = false): string
    {
        $texto = strtr(mb_strtolower($texto, 'UTF-8'), self::ACENTOS);

        if ($sustituirNumeros) {
            $texto = strtr($texto, self::SUSTITUCIONES);
        }

        $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '';

        return trim($texto);
    }

    /** @return list<string> */
    private static function variantes(string $texto): array
    {
        $base = self::normalizar($texto);

        // "d r o g a s" → "drogas": se unen las letras sueltas que quedaron separadas.
        $unidas = preg_replace_callback(
            '/(?<![a-z0-9])(?:[a-z0-9] ){2,}[a-z0-9](?![a-z0-9])/',
            fn (array $m) => str_replace(' ', '', $m[0]),
            $base
        ) ?? $base;

        return array_values(array_unique([
            $base,
            $unidas,
            self::normalizar($texto, true), // "c0ca1na" → "cocaina"
        ]));
    }

    /**
     * @param  list<string>  $variantes
     * @param  list<string>  $frases
     */
    private static function contieneAlguna(array $variantes, array $frases): bool
    {
        foreach ($frases as $frase) {
            $frase = self::normalizar($frase);

            if ($frase === '') {
                continue;
            }

            // Palabra completa (no dispara con "alarma" por "arma"), con plural simple.
            $patron = '/(?<![a-z0-9])'.preg_quote($frase, '/').'(?:s|es)?(?![a-z0-9])/';

            foreach ($variantes as $variante) {
                if (preg_match($patron, $variante) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
