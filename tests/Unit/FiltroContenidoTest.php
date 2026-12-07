<?php

namespace Tests\Unit;

use App\Support\Moderacion\FiltroContenido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Filtro de solicitudes peligrosas: lógica pura, sin base de datos. */
class FiltroContenidoTest extends TestCase
{
    private const CATEGORIAS = [
        'drogas' => ['bloqueo' => ['cocaina', 'droga'], 'revision' => ['marihuana']],
        'armas'  => ['bloqueo' => ['armas de fuego'], 'revision' => ['arma']],
        'fuera'  => ['bloqueo' => [], 'revision' => ['pagar por fuera']],
    ];

    public static function casos(): array
    {
        return [
            'texto normal'               => ['Se tapó el drenaje de la cocina, calle 5 de Mayo', FiltroContenido::LIMPIO],
            'alarma no es arma'          => ['Suena la alarma de humo', FiltroContenido::LIMPIO],
            'vacío'                      => ['', FiltroContenido::LIMPIO],
            'bloqueo directo'            => ['Venta de cocaína', FiltroContenido::BLOQUEO],
            'mayúsculas y acentos'       => ['COCAÍNA', FiltroContenido::BLOQUEO],
            'con puntos'                 => ['d.r.o.g.a.s', FiltroContenido::BLOQUEO],
            'con espacios'               => ['d r o g a s', FiltroContenido::BLOQUEO],
            'con números por letras'     => ['c0ca1na', FiltroContenido::BLOQUEO],
            'plural'                     => ['quiero armas de fuego', FiltroContenido::BLOQUEO],
            'letras sueltas tras "y"'    => ['vendo y c o c a i n a', FiltroContenido::BLOQUEO],
            'letras sueltas y número'    => ['c o c a i n a 2', FiltroContenido::BLOQUEO],
            'letras sueltas tras "a"'    => ['compro a c o c a i n a', FiltroContenido::BLOQUEO],
            'acento descompuesto (NFD)'  => ["coca"."i\u{0301}"."na", FiltroContenido::BLOQUEO],
            'ancho cero'                 => ["coca\u{200B}ina", FiltroContenido::BLOQUEO],
            'ñ descompuesta no rompe'    => ["Reparar can\u{0303}eri\u{0301}a", FiltroContenido::LIMPIO],
            'revisión'                   => ['hay marihuana en la casa', FiltroContenido::REVISION],
            'fuera de la plataforma'     => ['mejor pagar por fuera', FiltroContenido::REVISION],
        ];
    }

    #[DataProvider('casos')]
    public function test_clasifica_el_texto(string $texto, string $esperado): void
    {
        $this->assertSame($esperado, FiltroContenido::evaluar([$texto], self::CATEGORIAS)['nivel']);
    }

    public function test_lo_grave_gana_sobre_lo_dudoso_y_devuelve_las_categorias(): void
    {
        $r = FiltroContenido::evaluar(['hay marihuana y venta de cocaina'], self::CATEGORIAS);

        $this->assertSame(FiltroContenido::BLOQUEO, $r['nivel']);
        $this->assertSame(['drogas'], $r['categorias']);
    }

    public function test_revisa_todos_los_campos_y_acepta_nulos(): void
    {
        $r = FiltroContenido::evaluar(['Calle 1', null, 'pagar por fuera'], self::CATEGORIAS);

        $this->assertSame(FiltroContenido::REVISION, $r['nivel']);
        $this->assertSame(['fuera'], $r['categorias']);
    }

    public function test_sin_categorias_todo_es_limpio(): void
    {
        $this->assertSame(FiltroContenido::LIMPIO, FiltroContenido::evaluar(['cocaina'], [])['nivel']);
    }
}
