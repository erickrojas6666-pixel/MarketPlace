# Moderación: baneo de cuentas y filtro de pedidos peligrosos

## Baneo de cuentas
- **Admin → Usuarios y Roles**: botón *Banear* (pide un motivo de al menos 10 caracteres) y *Reactivar*.
  Hay buscador y filtro «Solo cuentas baneadas».
- Efecto inmediato: no inicia sesión (web ni API), la sesión abierta se cierra en la siguiente petición,
  los tokens de la API se revocan y sus servicios salen del catálogo (no se contrata ni se ve su escaparate).
  Es reversible: reactivar lo devuelve todo.
- Reglas: nadie se banea a sí mismo; solo un superadmin banea a un admin; siempre queda un admin activo.
- Todo queda en `log_auditoria` (`usuario.baneado`, `usuario.reactivado`).
- Pedidos que ya estaban en marcha **no se tocan** (hay dinero y otra persona de por medio): resuélvelos con mediación.

## Filtro de pedidos
El texto que escribe el cliente (dirección y comentarios) se compara con las frases de
`config/marketplace.php → moderacion.categorias` (sin importar mayúsculas, acentos, signos, letras
separadas «d r o g a s» ni sustituciones como «c0caina»).

| Nivel | Qué pasa |
|---|---|
| `bloqueo` | La solicitud se rechaza con un mensaje genérico y queda en `log_auditoria` (`pedido.bloqueado_filtro`: quién, cuándo, categoría y servicio; **no** el texto). |
| `revision` | El pedido se crea pero queda **retenido**: el prestador no lo ve, no recibe aviso, no puede responderlo ni chatear. Aparece en **Admin → Moderación → Por revisar**. |

En *Por revisar*: **Aprobar** (desde ese momento el prestador lo ve y se le avisa) o **Rechazar**
(el pedido se cancela, el prestador nunca lo ve; opcionalmente se banea al cliente en el mismo paso).
En *Intentos bloqueados* ves quién insiste y puedes banearlo.

Ajustes: `MODERACION_HABILITADA=false` apaga el filtro. Las listas son un punto de partida: lo ambiguo va a
`revision` (no a `bloqueo`) para no frenar a clientes legítimos (p. ej. «pistola de calafateo», «motas de polvo»).
Un filtro de palabras no sustituye la revisión humana ni los reportes de los usuarios.
