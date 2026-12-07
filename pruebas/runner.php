<?php

final class Fallo extends Exception {}

final class T
{
    public static array $resultados = [];
    public static string $tipo = '';
    public static string $grupo = '';

    public static function grupo(string $tipo, string $grupo): void
    {
        self::$tipo = $tipo;
        self::$grupo = $grupo;
    }

    /**
     * @param string $sev  severidad si el caso falla (un fallo = defecto detectado en el código probado)
     */
    public static function caso(string $id, string $descripcion, callable $fn, string $sev = 'Media'): void
    {
        config_reset();
        \Illuminate\Support\Facades\Cache::reset();
        \App\Models\Pedido::$bd = [];
        \App\Models\Pedido::$actualizaciones = [];
        \App\Support\Auditoria::$registros = [];

        $ok = true;
        $msg = '';
        try {
            $fn();
        } catch (Fallo $e) {
            $ok = false;
            $msg = $e->getMessage();
        } catch (Throwable $e) {
            $ok = false;
            $msg = get_class($e).': '.$e->getMessage();
        }

        self::$resultados[] = [
            'tipo'  => self::$tipo,
            'grupo' => self::$grupo,
            'id'    => $id,
            'desc'  => $descripcion,
            'ok'    => $ok,
            'msg'   => $msg,
            'sev'   => $ok ? '' : $sev,
        ];
    }
}

function ok(bool $cond, string $msg = 'la condición es falsa'): void
{
    if (! $cond) {
        throw new Fallo($msg);
    }
}

function igual($esperado, $obtenido, string $msg = ''): void
{
    if ($esperado !== $obtenido) {
        throw new Fallo(($msg !== '' ? $msg.' — ' : '').'esperado '.json_encode($esperado, JSON_UNESCAPED_UNICODE)
            .' / obtenido '.json_encode($obtenido, JSON_UNESCAPED_UNICODE));
    }
}

function iguales_conjunto(array $esperado, array $obtenido, string $msg = ''): void
{
    sort($esperado);
    sort($obtenido);
    igual(array_values($esperado), array_values($obtenido), $msg);
}
