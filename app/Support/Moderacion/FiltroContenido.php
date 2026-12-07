<?php

namespace App\Support\Moderacion;

/**
 * Filtro de texto para detectar solicitudes que podrían ser peligrosas o ilegales.
 *
 * Es lógica pura (sin base de datos ni configuración global): recibe los textos y las categorías.
 *
 * Qué hace para que no se evada con trucos simples:
 *  - ignora mayúsculas, acentos y signos ("D.R.O.G.A", "dRoGa", "narcótico");
 *  - lee letras separadas ("d r o g a s"), incluso pegadas a un conector o a un número
 *    ("vendo y c o c a i n a", "c o c a i n a 2"), y sustituciones típicas ("c0caina", "m4r1hu4n4");
 *  - normaliza Unicode: acentos descompuestos (NFD) y caracteres invisibles de ancho cero
 *    ("coca\u{200B}ina") no evaden la búsqueda.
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
        $texto = strtr(mb_strtolower(self::limpiarUnicode($texto), 'UTF-8'), self::ACENTOS);

        if ($sustituirNumeros) {
            $texto = strtr($texto, self::SUSTITUCIONES);
        }

        $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '';

        return trim($texto);
    }

    /**
     * Unifica la representación Unicode antes de comparar:
     *  - descompone (NFKD) y quita las marcas combinantes: "i" + U+0301 y "í" acaban igual, y
     *    las letras de ancho completo ("ｃｏｃａ") pasan a ASCII;
     *  - elimina caracteres de formato invisibles (ancho cero U+200B/U+200D, guion suave U+00AD,
     *    marcas de dirección…) y controles, que de otro modo partirían la palabra en dos.
     * Los saltos de línea y tabuladores se conservan: siguen separando palabras.
     */
    private static function limpiarUnicode(string $texto): string
    {
        if (class_exists(\Normalizer::class)) {
            $texto = \Normalizer::normalize($texto, \Normalizer::FORM_KD) ?: $texto;
        }

        return preg_replace('/[\p{Mn}\p{Cf}]+|(?![\t\n\r])\p{Cc}/u', '', $texto) ?? $texto;
    }

    /** @return list<string> */
    private static function variantes(string $texto): array
    {
        $variantes = [];

        // La segunda base lee "c0ca1na" como "cocaina".
        foreach ([self::normalizar($texto), self::normalizar($texto, true)] as $base) {
            $variantes[] = $base;

            // "d r o g a s" → "drogas". Si la tanda de letras sueltas viene pegada a un conector
            // ("vendo y c o c a i n a") o a un número ("c o c a i n a 2"), también se prueba sin
            // las 1-2 fichas de cada extremo.
            for ($inicio = 0; $inicio <= 2; $inicio++) {
                for ($fin = 0; $fin <= 2; $fin++) {
                    $variantes[] = self::unirLetrasSueltas($base, $inicio, $fin);
                }
            }
        }

        return array_values(array_unique($variantes));
    }

    /**
     * Une cada tanda de 3 o más caracteres sueltos ("c o c a i n a" → "cocaina"), dejando
     * sin unir las $descartarInicio / $descartarFin fichas de los extremos.
     */
    private static function unirLetrasSueltas(string $base, int $descartarInicio, int $descartarFin): string
    {
        $unido = preg_replace_callback(
            '/(?<![a-z0-9])(?:[a-z0-9] ){2,}[a-z0-9](?![a-z0-9])/',
            function (array $m) use ($descartarInicio, $descartarFin) {
                $fichas = explode(' ', $m[0]);
                $medio  = array_slice($fichas, $descartarInicio, count($fichas) - $descartarInicio - $descartarFin);

                if (count($medio) < 3) {
                    return $m[0];
                }

                return implode(' ', array_slice($fichas, 0, $descartarInicio))
                    .' '.implode('', $medio).' '
                    .implode(' ', $descartarFin > 0 ? array_slice($fichas, -$descartarFin) : []);
            },
            $base
        ) ?? $base;

        return trim(preg_replace('/ +/', ' ', $unido) ?? $unido);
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
