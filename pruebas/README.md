# Pruebas de caja blanca y caja negra — OficiosYa

Ejecución (desde la raíz del proyecto; requiere PHP 8.3 y, opcionalmente, xdebug para cobertura):

    XDEBUG_MODE=coverage php pruebas/ejecutar.php

Salida: consola + `pruebas/resultados/resultados.json` y `cobertura.json`.

## Qué es real y qué está simulado
- REAL: los archivos de `app/` (TransicionesPedido, CambiarEstadoPedido, PedidoPolicy, AccesoChat,
  Idempotencia, LiberarPago::desglose, MercadoPagoService::firmaValida, FiltroContenido, ModeracionPedidos).
- SIMULADO (`bootstrap.php`): config(), Request, Cache, DB, Auditoria, User y Pedido. El doble de Pedido se
  genera leyendo `app/Models/Pedido.php` (constantes y métodos enRevision/ocultoParaPrestador).
- Un caso que FALLA es un defecto detectado (la severidad va en el resultado), no un error del arnés.
- Las categorías del filtro de contenido son de ejemplo: `config/marketplace.php` no venía en el zip.
- No se ejecuta la suite PHPUnit del proyecto (falta vendor/, config/ y migraciones).
