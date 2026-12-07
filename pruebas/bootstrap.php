<?php
/**
 * Arnés de pruebas independiente del framework.
 *
 * El proyecto entregado no trae vendor/, config/ ni migraciones, así que Laravel no puede
 * arrancar. Este archivo define dobles MÍNIMOS (config(), Request, Cache, DB, Pedido, User)
 * y después carga los archivos REALES de app/ que contienen lógica de negocio. Lo que se
 * prueba es el código del proyecto; lo único simulado es el framework que lo rodea.
 *
 * El doble de App\Models\Pedido se GENERA a partir de app/Models/Pedido.php (constantes y
 * métodos enRevision/ocultoParaPrestador copiados tal cual), para que no se desincronice.
 */

namespace {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');

    define('RAIZ', dirname(__DIR__));

    // Cobertura (solo si xdebug está en modo coverage).
    $GLOBALS['__cobertura'] = false;
    if (function_exists('xdebug_start_code_coverage') && in_array('coverage', xdebug_info('mode') ?: [], true)) {
        xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK);
        $GLOBALS['__cobertura'] = true;
    }
}

// ---------------------------------------------------------------------------------------
// Helpers globales de Laravel que usa el código real
// ---------------------------------------------------------------------------------------
namespace {

    $GLOBALS['__cfg'] = [];

    /** config('a.b') o config(['a.b' => v]). Almacén plano: el código real pide claves exactas. */
    function config($clave = null, $defecto = null)
    {
        if (is_array($clave)) {
            foreach ($clave as $k => $v) {
                $GLOBALS['__cfg'][$k] = $v;
            }
            return null;
        }
        return array_key_exists($clave, $GLOBALS['__cfg']) ? $GLOBALS['__cfg'][$clave] : $defecto;
    }

    function config_reset(): void
    {
        $GLOBALS['__cfg'] = [
            'marketplace.cotizaciones_habilitadas' => false,
            'marketplace.escrow_habilitado'        => false,
            'marketplace.disputas_habilitadas'     => false,
            'marketplace.comision_porcentaje'      => 12.0,
            'marketplace.moderacion.habilitada'    => true,
            'marketplace.moderacion.categorias'    => [],
            'services.mercadopago.webhook_secret'  => null,
        ];
    }

    function blank($valor): bool
    {
        if ($valor === null) return true;
        if (is_string($valor)) return trim($valor) === '';
        if (is_numeric($valor) || is_bool($valor)) return false;
        if ($valor instanceof Countable) return count($valor) === 0;
        return empty($valor);
    }

    function filled($valor): bool
    {
        return ! blank($valor);
    }

    function now()
    {
        return new class {
            public function addHours($h) { return $this; }
            public function addDays($d)  { return $this; }
        };
    }

    config_reset();
}

// ---------------------------------------------------------------------------------------
// Dobles del framework
// ---------------------------------------------------------------------------------------
namespace Illuminate\Http {

    class Request
    {
        public function __construct(
            public array $cabeceras = [],
            public array $consulta = [],
            public array $cuerpo = [],
            public $usuario = null,
        ) {}

        public function header($clave, $defecto = null)
        {
            foreach ($this->cabeceras as $k => $v) {
                if (strcasecmp((string) $k, (string) $clave) === 0) {
                    return $v;
                }
            }
            return $defecto;
        }

        public function query($clave = null, $defecto = null)
        {
            return $this->consulta[$clave] ?? $defecto;
        }

        /** Soporta notación con punto ("data.id"), como Laravel. */
        public function input($clave = null, $defecto = null)
        {
            $actual = $this->cuerpo;
            foreach (explode('.', (string) $clave) as $parte) {
                if (! is_array($actual) || ! array_key_exists($parte, $actual)) {
                    return $defecto;
                }
                $actual = $actual[$parte];
            }
            return $actual;
        }

        public function user()
        {
            return $this->usuario;
        }
    }
}

namespace Illuminate\Support\Facades {

    class Cache
    {
        public static array $almacen = [];
        public static int $bloqueos = 0;

        public static function reset(): void
        {
            self::$almacen = [];
            self::$bloqueos = 0;
        }

        public static function lock($nombre, $segundos = 0)
        {
            return new class {
                public function block($espera, $callback)
                {
                    \Illuminate\Support\Facades\Cache::$bloqueos++;
                    return $callback();
                }
            };
        }

        public static function get($clave, $defecto = null)
        {
            return self::$almacen[$clave] ?? $defecto;
        }

        public static function put($clave, $valor, $ttl = null)
        {
            self::$almacen[$clave] = $valor;
            return true;
        }
    }

    class DB
    {
        public static function transaction(callable $cb)
        {
            return $cb();
        }
    }
}

namespace App\Support {

    /** Doble de Auditoria: registra las llamadas para poder verificarlas. */
    class Auditoria
    {
        public static array $registros = [];

        public static function registrar(...$args): void
        {
            self::$registros[] = $args;
        }
    }
}

namespace App\Models {

    // --- Doble de Pedido generado desde el archivo real -------------------------------
    $origen = file_get_contents(RAIZ.'/app/Models/Pedido.php');

    if (! preg_match('/(public const PENDIENTE.*?)(?=\n\s*protected \$table)/s', $origen, $m1)) {
        throw new \RuntimeException('No se pudieron extraer las constantes de Pedido.php');
    }
    preg_match_all('/public function (?:enRevision|ocultoParaPrestador)\(\): bool\s*\{.*?\n    \}/s', $origen, $m2);

    $codigo = 'namespace App\\Models; class Pedido {
        '.$m1[1].'
        public $id; public $cliente_id; public $servicio_id; public $estado;
        public $moderacion_estado = null; public $servicio = null;
        public static array $bd = [];          // id => estado (simula la tabla)
        public static array $actualizaciones = [];
        '.implode("\n", $m2[0]).'
        public function loadMissing($r) { return $this; }
        public function update(array $a) { $this->estado = $a["estado"]; self::$bd[$this->id] = $a["estado"]; self::$actualizaciones[] = $a; return true; }
        public static function whereKey($id) {
            return new class($id) {
                public function __construct(private $id) {}
                public function lockForUpdate() { return $this; }
                public function value($col) { return Pedido::$bd[$this->id] ?? null; }
            };
        }
    }';
    eval($codigo);

    class User
    {
        public function __construct(
            public int $id,
            public array $roles = [],
            public $baneado_en = null,
        ) {}

        public function hasAnyRole(array $roles): bool
        {
            return (bool) array_intersect($roles, $this->roles);
        }

        public function hasRole($rol): bool
        {
            return in_array($rol, (array) $this->roles, true);
        }
    }
}

// ---------------------------------------------------------------------------------------
// Carga del código REAL del proyecto
// ---------------------------------------------------------------------------------------
namespace {

    foreach ([
        'app/Support/Pedidos/TransicionesPedido.php',
        'app/Support/Moderacion/FiltroContenido.php',
        'app/Support/Moderacion/ModeracionPedidos.php',
        'app/Support/Idempotencia.php',
        'app/Actions/Pagos/LiberarPago.php',
        'app/Services/MercadoPagoService.php',
        'app/Policies/PedidoPolicy.php',
        'app/Support/Chat/AccesoChat.php',
        'app/Actions/Pedidos/CambiarEstadoPedido.php',
    ] as $archivo) {
        require_once RAIZ.'/'.$archivo;
    }

    /** Pedido de prueba: servicio->perfilPrestador->user_id identifica al prestador. */
    function mk_pedido(string $estado, int $clienteId = 10, int $prestadorUserId = 20, ?string $moderacion = null, int $id = 1): \App\Models\Pedido
    {
        $p = new \App\Models\Pedido();
        $p->id = $id;
        $p->estado = $estado;
        $p->cliente_id = $clienteId;
        $p->moderacion_estado = $moderacion;
        $p->servicio = (object) ['perfilPrestador' => (object) ['user_id' => $prestadorUserId]];
        \App\Models\Pedido::$bd[$id] = $estado;
        return $p;
    }

    function mk_user(int $id, array $roles = []): \App\Models\User
    {
        return new \App\Models\User($id, $roles);
    }
}
