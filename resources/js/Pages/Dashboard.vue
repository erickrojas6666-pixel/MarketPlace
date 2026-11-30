<script setup>
import { ref, computed, nextTick, onMounted, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import EvidenciaPedido from '@/Components/EvidenciaPedido.vue'
import ChatPedido from '@/Components/ChatPedido.vue'
import { usarNoLeidos } from '@/composables/useChat'
import { mostrarAviso } from '@/offline/sync'
import { guardarDashboard } from '@/offline/snapshots'

const props = defineProps({
  esPrestador: { type: Boolean, default: false },
  perfil: { type: Object, default: null },
  servicios: { type: Array, default: () => [] },
  pedidos: { type: Array, default: () => [] },
  categorias: { type: Array, default: () => [] },
  misPedidos: { type: Array, default: () => [] },
  todosLosServicios: { type: Array, default: () => [] },
  notificaciones: { type: Array, default: () => [] },
})

const page = usePage()

// --- Datos disponibles sin conexión (IndexedDB) ---
// Se guarda una copia mínima cada vez que llegan datos nuevos del servidor.
const guardarCopiaLocal = () => {
  if (!navigator.onLine) return
  guardarDashboard({
    esPrestador: props.esPrestador,
    pedidos: props.pedidos,
    misPedidos: props.misPedidos,
    todosLosServicios: props.todosLosServicios,
    categorias: props.categorias,
  })
}
onMounted(guardarCopiaLocal)

// Chat del pedido (RF-22): contador de mensajes sin leer y apertura directa desde el aviso
// push, que lleva a /dashboard?chat=ID.
usarNoLeidos()
const chatInicial = typeof window !== 'undefined'
  ? Number(new URLSearchParams(window.location.search).get('chat')) || null
  : null
watch(() => [props.pedidos, props.misPedidos, props.todosLosServicios], guardarCopiaLocal)

// Única fuente de verdad: lo decide DashboardController (rol + perfil).
const esPrestadorUser = computed(() => props.esPrestador)

const estaVerificado = computed(() => {
  const est = props.perfil?.estado_verificacion?.toLowerCase()
  return est === 'aprobado' || est === 'verificado'
})

/* ---------- Íconos (trazos SVG) ---------- */
const iconos = {
  buscar: 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
  campana: 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9',
  check: 'M5 13l4 4L19 7',
  cerrar: 'M6 18L18 6M6 6l12 12',
  mas: 'M12 4v16m8-8H4',
  pedidos: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
  servicios: 'M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z',
  calendario: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
  pin: 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z',
  alerta: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
  flecha: 'M13 7l5 5m0 0l-5 5m5-5H6',
  info: 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
  cuadros: 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
  lista: 'M4 6h16M4 12h16M4 18h16',
  estrella: 'M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z',
}

/* ---------- Clases reutilizables ---------- */
const claseInput =
  'block w-full rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm shadow-sm py-2 px-3 placeholder:text-slate-400'
const claseLabel = 'block text-principal font-bold text-xs uppercase tracking-wider mb-1.5'

/* ---------- Ayudas visuales ---------- */
const nombreDe = (usuario, porDefecto) => usuario?.nombre || usuario?.name || porDefecto
const precioDe = (servicio) => servicio?.precio_base ?? '0.00'

const nombreUsuario = computed(() => {
  const u = page.props.auth?.user
  return (u?.nombre || u?.name || 'Usuario').split(' ')[0]
})

const iniciales = (texto) => {
  const partes = String(texto || '?').trim().split(/\s+/)
  return ((partes[0]?.[0] || '') + (partes[1]?.[0] || '')).toUpperCase() || '?'
}

const fecha = (valor) => {
  if (!valor) return '—'
  return new Date(valor).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })
}

const etiquetaEstado = (estado) => String(estado || '').replace('_', ' ')

const estiloEstado = (estado) => {
  switch (estado) {
    case 'pendiente':
      return { badge: 'bg-amber-50 text-amber-700 border-amber-200', punto: 'bg-acento' }
    case 'aceptado':
      return { badge: 'bg-sky-50 text-sky-700 border-sky-200', punto: 'bg-sky-500' }
    case 'en_progreso':
      return { badge: 'bg-niebla text-principal border-principal/20', punto: 'bg-principal' }
    case 'completado':
      return { badge: 'bg-green-50 text-green-700 border-green-200', punto: 'bg-green-500' }
    case 'en_disputa':
      return { badge: 'bg-orange-50 text-orange-700 border-orange-200', punto: 'bg-orange-500' }
    case 'rechazado':
    case 'cancelado':
      return { badge: 'bg-red-50 text-red-700 border-red-200', punto: 'bg-red-500' }
    default:
      return { badge: 'bg-slate-100 text-grafito border-slate-300', punto: 'bg-slate-400' }
  }
}

const estiloNotificacion = (estado) => {
  if (['verificado', 'aprobado', 'aceptado', 'completado'].includes(estado)) {
    return { caja: 'bg-green-50 border-green-200 text-green-900', icono: 'bg-green-100 text-green-600', path: iconos.check }
  }
  if (['rechazado', 'cancelado'].includes(estado)) {
    return { caja: 'bg-red-50 border-red-200 text-red-900', icono: 'bg-red-100 text-red-600', path: iconos.cerrar }
  }
  return { caja: 'bg-white border-slate-200/90 text-grafito', icono: 'bg-niebla text-principal', path: iconos.campana }
}

const estiloVerificacion = computed(() => {
  const est = props.perfil?.estado_verificacion?.toLowerCase()
  if (est === 'aprobado' || est === 'verificado') return { badge: 'bg-green-50 text-green-700 border-green-200', punto: 'bg-green-500' }
  if (est === 'rechazado') return { badge: 'bg-red-50 text-red-700 border-red-200', punto: 'bg-red-500' }
  return { badge: 'bg-amber-50 text-amber-700 border-amber-200', punto: 'bg-acento' }
})

/* ---------- Resúmenes para los banners ---------- */
const pedidosActivosCliente = computed(
  () => props.misPedidos.filter((p) => ['pendiente', 'aceptado', 'en_progreso', 'en_disputa'].includes(p.estado)).length
)
const pedidosCompletadosCliente = computed(
  () => props.misPedidos.filter((p) => ['completado', 'confirmado'].includes(p.estado)).length
)
const serviciosActivos = computed(() => props.servicios.filter((s) => s.activo).length)

/* ---------- Comunes: progreso, mensajes y detalles ---------- */
const TONOS = {
  atencion: 'bg-amber-50 text-amber-800 border-amber-200',
  neutro: 'bg-niebla text-principal border-principal/10',
  exito: 'bg-green-50 text-green-800 border-green-200',
  peligro: 'bg-red-50 text-red-700 border-red-200',
  disputa: 'bg-orange-50 text-orange-800 border-orange-200',
}

// Ícono (dentro de un círculo de color) que acompaña al mensaje de cada pedido.
const ICONO_TONO = {
  atencion: iconos.alerta,
  neutro: iconos.info,
  exito: iconos.check,
  peligro: iconos.cerrar,
  disputa: iconos.alerta,
}
const CHIP_TONO = {
  atencion: 'bg-amber-100 text-amber-600',
  neutro: 'bg-white text-principal',
  exito: 'bg-green-100 text-green-600',
  peligro: 'bg-red-100 text-red-600',
  disputa: 'bg-orange-100 text-orange-600',
}

// Barra de progreso de 5 tramos.
const PASOS = { pendiente: 1, aceptado: 2, pagado: 2, en_progreso: 3, en_disputa: 4, completado: 4, confirmado: 5 }
const pasoDe = (p) => PASOS[p.estado] ?? 0

const NOMBRES_PASO = ['Solicitado', 'Aceptado', 'En progreso', 'Completado', 'Confirmado']
const nombrePaso = (p) => {
  if (p.estado === 'en_disputa') return 'En disputa'
  if (p.estado === 'pagado') return 'Pagado'
  return NOMBRES_PASO[pasoDe(p) - 1] || ''
}

const claseTramo = (paso, indice) => {
  if (paso === 5 || indice < paso - 1) return 'bg-principal'
  if (indice === paso - 1) return 'bg-acento'
  return 'bg-slate-200'
}

// Franja de color a la izquierda de la tarjeta según cómo va el pedido.
const bordeIzquierdo = (estado) => {
  if (['rechazado', 'cancelado'].includes(estado)) return 'border-l-red-300'
  if (['completado', 'confirmado'].includes(estado)) return 'border-l-green-500'
  if (estado === 'en_progreso') return 'border-l-[#1d4a8a]'
  return 'border-l-acento'
}

// Datos extra del pedido (botón de detalles).
const detallesAbiertos = ref({})
const alternarDetalles = (id) => {
  detallesAbiertos.value[id] = !detallesAbiertos.value[id]
}

const tieneFotos = (p) => ['en_progreso', 'completado', 'en_disputa', 'confirmado'].includes(p.estado)

/* ---------- MIS PEDIDOS (CLIENTE) ---------- */
const GRUPOS_COMPLETADOS = ['completado', 'confirmado']
const GRUPOS_CANCELADOS = ['rechazado', 'cancelado']

const grupoDe = (estado) => {
  if (GRUPOS_COMPLETADOS.includes(estado)) return 'completados'
  if (GRUPOS_CANCELADOS.includes(estado)) return 'cancelados'
  return 'curso'
}

const FILTROS = [
  { clave: 'todos', texto: 'Todos' },
  { clave: 'curso', texto: 'En curso' },
  { clave: 'completados', texto: 'Completados' },
  { clave: 'cancelados', texto: 'Cancelados' },
]
const filtroEstado = ref('todos')

const conteos = computed(() => ({
  todos: props.misPedidos.length,
  curso: props.misPedidos.filter((p) => grupoDe(p.estado) === 'curso').length,
  completados: props.misPedidos.filter((p) => grupoDe(p.estado) === 'completados').length,
  cancelados: props.misPedidos.filter((p) => grupoDe(p.estado) === 'cancelados').length,
}))

// Lo que le toca hacer al cliente: pagar o confirmar el trabajo.
const necesitaAtencion = (p) => ['aceptado', 'completado'].includes(p.estado)

// Los pedidos que requieren atención van primero.
const pedidosVisibles = computed(() => {
  const lista = props.misPedidos.filter(
    (p) => filtroEstado.value === 'todos' || grupoDe(p.estado) === filtroEstado.value
  )
  return [...lista].sort((a, b) => Number(necesitaAtencion(b)) - Number(necesitaAtencion(a)))
})

const usuarioPrestador = (p) => p.servicio?.perfilPrestador?.user ?? p.servicio?.perfil_prestador?.user ?? null
const nombrePrestadorCompleto = (p) => nombreDe(usuarioPrestador(p), 'Prestador verificado')
const nombrePrestador = (p) => {
  const n = nombreDe(usuarioPrestador(p), '')
  return n ? n.split(' ')[0] : 'El prestador'
}

// Mensaje claro de lo que está pasando con el pedido.
const mensajeDe = (p) => {
  const quien = nombrePrestador(p)
  if (p.disputa) {
    return { texto: textoDisputa(p.disputa, true), tono: disputaAbierta(p.disputa) ? 'disputa' : 'neutro' }
  }
  switch (p.estado) {
    case 'pendiente':
      return { texto: `Tu solicitud fue enviada. ${quien} la revisará pronto.`, tono: 'neutro' }
    case 'aceptado':
      return { texto: `${quien} aceptó tu solicitud. Realiza el pago para continuar.`, tono: 'atencion' }
    case 'pagado':
      return { texto: `Pago recibido. ${quien} empezará el trabajo pronto.`, tono: 'neutro' }
    case 'en_progreso':
      return { texto: `${quien} está trabajando en tu pedido.`, tono: 'neutro' }
    case 'completado':
      return { texto: `${quien} terminó el trabajo. Confírmalo si todo quedó bien.`, tono: 'atencion' }
    case 'confirmado':
      return { texto: 'Trabajo confirmado. ¡Gracias por usar OficiosYa!', tono: 'exito' }
    case 'rechazado':
      return { texto: `${quien} no pudo tomar este pedido.`, tono: 'peligro' }
    case 'cancelado':
      return { texto: 'Cancelaste este pedido.', tono: 'peligro' }
    default:
      return { texto: etiquetaEstado(p.estado), tono: 'neutro' }
  }
}

/* ---------- PEDIDOS RECIBIDOS (PRESTADOR) ---------- */
const pestana = ref('pedidos')

const GRUPO_ATENDER = ['pendiente', 'aceptado', 'pagado', 'en_disputa']

const grupoPrestador = (estado) => {
  if (GRUPO_ATENDER.includes(estado)) return 'atender'
  if (estado === 'en_progreso') return 'curso'
  return 'terminados'
}

const CONTADORES = [
  { clave: 'atender', texto: 'Por atender', clase: 'bg-acento text-principal' },
  { clave: 'curso', texto: 'En curso', clase: 'bg-[#1d4a8a] text-white' },
  { clave: 'terminados', texto: 'Terminados', clase: 'bg-green-600 text-white' },
]

const conteosPrestador = computed(() => ({
  atender: props.pedidos.filter((p) => grupoPrestador(p.estado) === 'atender').length,
  curso: props.pedidos.filter((p) => grupoPrestador(p.estado) === 'curso').length,
  terminados: props.pedidos.filter((p) => grupoPrestador(p.estado) === 'terminados').length,
}))

// Al pulsar un contador se filtra la lista; al pulsarlo otra vez vuelven todos.
const filtroPrestador = ref(null)
const alternarFiltroPrestador = (clave) => {
  filtroPrestador.value = filtroPrestador.value === clave ? null : clave
}

// Lo que hay que atender va primero, luego lo que está en curso y al final lo terminado.
const pedidosPrestadorVisibles = computed(() => {
  const orden = { atender: 0, curso: 1, terminados: 2 }
  const lista = props.pedidos.filter(
    (p) => !filtroPrestador.value || grupoPrestador(p.estado) === filtroPrestador.value
  )
  return [...lista].sort((a, b) => orden[grupoPrestador(a.estado)] - orden[grupoPrestador(b.estado)])
})

const nombreCliente = (p) => nombreDe(p.cliente, 'Cliente')
const nombreClienteCorto = (p) => nombreDe(p.cliente, '').split(' ')[0] || 'El cliente'

// Mensaje claro de lo que está pasando, visto desde el prestador.
const mensajePrestador = (p) => {
  const quien = nombreClienteCorto(p)
  if (p.disputa) {
    return { texto: textoDisputa(p.disputa, false), tono: disputaAbierta(p.disputa) ? 'disputa' : 'neutro' }
  }
  switch (p.estado) {
    case 'pendiente':
      return { texto: `${quien} quiere tu servicio. ¿Lo aceptas?`, tono: 'atencion' }
    case 'aceptado':
      return { texto: 'Aceptaste este pedido. Cuando estés listo, inicia el trabajo.', tono: 'atencion' }
    case 'pagado':
      return { texto: 'Pago recibido. El dinero queda retenido hasta que termines el trabajo.', tono: 'neutro' }
    case 'en_progreso':
      return { texto: 'Trabajo en curso. Cuando termines, márcalo como finalizado.', tono: 'neutro' }
    case 'completado':
      return { texto: `Terminaste el trabajo. Esperando a que ${quien} lo confirme.`, tono: 'exito' }
    case 'confirmado':
      return { texto: 'Trabajo confirmado por el cliente. ¡Buen trabajo!', tono: 'exito' }
    case 'rechazado':
      return { texto: 'Rechazaste este pedido.', tono: 'peligro' }
    case 'cancelado':
      return { texto: `${quien} canceló este pedido.`, tono: 'peligro' }
    default:
      return { texto: etiquetaEstado(p.estado), tono: 'neutro' }
  }
}

/* ---------- MIS SERVICIOS (PRESTADOR) ---------- */
const vistaServicios = ref('cuadros')

const ICONOS_CATEGORIA = {
  plomeria: [
    'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
    'M12 18a3 3 0 0 1-3-3c0-1.5 3-4.5 3-4.5s3 3 3 4.5a3 3 0 0 1-3 3z',
  ],
  electricidad: ['M13 2L3 14h9l-1 8 10-12h-9l1-8z'],
  cerrajeria: [
    'M3 15.5a4.5 4.5 0 1 0 9 0a4.5 4.5 0 1 0-9 0',
    'm10.7 12.3 8.8-8.8a1.5 1.5 0 0 1 2.1 0v0a1.5 1.5 0 0 1 0 2.1l-2.1 2.1 1.5 1.5-1.5 1.5-1.5-1.5-1.5 1.5-2.1-2.1',
  ],
  pintura: [
    'M5 3h12a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z',
    'M19 6h2a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2h-9a2 2 0 0 0-2 2v3',
    'M9 18a1 1 0 0 1 2 0v3a1 1 0 0 1-2 0v-3z',
  ],
  jardineria: [
    'M12 22v-9',
    'M12 13a6 6 0 0 0-6-6H3a6 6 0 0 1 6 6v0a6 6 0 0 0 3 0z',
    'M12 13a6 6 0 0 1 6-6h3a6 6 0 0 0-6 6v0a6 6 0 0 1-3 0z',
  ],
  general: [
    'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z',
  ],
}

const categoriaDe = (s) =>
  s.categoria?.nombre || props.categorias.find((c) => c.id === s.categoria_id)?.nombre || 'General'

// Color e ícono de cada servicio según su categoría (se elige por el nombre).
const estiloCategoria = (nombre) => {
  const clave = String(nombre || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()

  if (clave.includes('electric')) {
    return { banda: 'bg-gradient-to-br from-principal to-[#1d4a8a]', cuadro: 'bg-[#1d4a8a]', iconos: ICONOS_CATEGORIA.electricidad }
  }
  if (clave.includes('jardin')) {
    return { banda: 'bg-gradient-to-br from-green-700 to-green-500', cuadro: 'bg-green-600', iconos: ICONOS_CATEGORIA.jardineria }
  }
  if (clave.includes('plomer')) {
    return { banda: 'bg-gradient-to-br from-sky-700 to-sky-500', cuadro: 'bg-sky-600', iconos: ICONOS_CATEGORIA.plomeria }
  }
  if (clave.includes('cerraj')) {
    return { banda: 'bg-gradient-to-br from-slate-700 to-slate-500', cuadro: 'bg-slate-600', iconos: ICONOS_CATEGORIA.cerrajeria }
  }
  if (clave.includes('pintur')) {
    return { banda: 'bg-gradient-to-br from-orange-600 to-amber-500', cuadro: 'bg-orange-500', iconos: ICONOS_CATEGORIA.pintura }
  }
  return { banda: 'bg-gradient-to-br from-principal to-[#1d4a8a]', cuadro: 'bg-principal', iconos: ICONOS_CATEGORIA.general }
}

// --- RESEÑAS POR PEDIDO ---
const calificacionForm = ref({})
const comentarioForm = ref({})

const enviarResena = (pedidoId) => {
  router.post(
    route('resenas.store'),
    {
      pedido_id: pedidoId,
      calificacion: calificacionForm.value[pedidoId] || 5,
      comentario: comentarioForm.value[pedidoId] || '',
    },
    { preserveScroll: true }
  )
}

// --- DISPUTAS (RF-38) ---
// El módulo lo enciende MARKETPLACE_DISPUTAS; sin él, el cliente solo puede confirmar.
const disputasHabilitadas = computed(() => !!page.props.marketplace?.disputasHabilitadas)

const disputaAbierta = (disputa) => ['abierta', 'en_revision'].includes(disputa?.estado)

// Se describe el desenlace del pedido (siempre cierto); el detalle del dinero lo explica el mediador en sus notas.
const textoDisputa = (disputa, comoCliente) => {
  switch (disputa?.estado) {
    case 'abierta':
      return comoCliente
        ? 'Tu disputa está abierta. Un mediador la revisará y el pago sigue retenido hasta que decida.'
        : 'El cliente abrió una disputa. Aporta tus fotos de evidencia; un mediador revisará ambas versiones.'
    case 'en_revision':
      return 'Un mediador está revisando la evidencia de ambas partes.'
    case 'resuelta_favor_cliente':
      return comoCliente
        ? 'Resuelta a tu favor: el pedido se canceló y el pago se devuelve.'
        : 'Resuelta a favor del cliente: el pedido se canceló.'
    case 'resuelta_favor_prestador':
      return comoCliente
        ? 'Resuelta a favor del prestador: el trabajo quedó confirmado y el pago se liberó.'
        : 'Resuelta a tu favor: el trabajo quedó confirmado y el pago se liberó.'
    default:
      return 'La disputa fue cancelada.'
  }
}

const pedidoADisputar = ref(null)
const formDisputa = useForm({ motivo: '' })
const MIN_MOTIVO = 20

const abrirModalDisputa = (pedido) => {
  pedidoADisputar.value = pedido
  formDisputa.reset()
  formDisputa.clearErrors()
}

const cerrarModalDisputa = () => {
  pedidoADisputar.value = null
  formDisputa.clearErrors()
}

const enviarDisputa = () => {
  // Las fotos y la mediación necesitan conexión: no se encola sin red.
  if (!navigator.onLine) {
    mostrarAviso('error', 'Necesitas conexión para abrir una disputa.')
    return
  }

  formDisputa.post(route('pedidos.disputa.store', pedidoADisputar.value.id), {
    preserveScroll: true,
    onSuccess: () => {
      pedidoADisputar.value = null
      formDisputa.reset()
    },
  })
}

// --- NUEVO SERVICIO (PRESTADOR) ---
const mostrarFormServicio = ref(false)
const formularioServicio = ref(null)
const formServicio = useForm({
  titulo: '',
  categoria_id: '',
  precio: '',
  descripcion: '',
})

const abrirFormServicio = async () => {
  mostrarFormServicio.value = true
  await nextTick()
  formularioServicio.value?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

const cancelarFormServicio = () => {
  mostrarFormServicio.value = false
  formServicio.reset()
  formServicio.clearErrors()
}

const guardarServicio = () => {
  formServicio.post(route('servicios.store'), {
    preserveScroll: true,
    onSuccess: () => {
      formServicio.reset()
      mostrarFormServicio.value = false
    },
  })
}

const toggleServicio = (servicioId) => {
  router.patch(route('servicios.toggle', servicioId), {}, { preserveScroll: true })
}

const cambiarEstadoPedido = (pedidoId, nuevoEstado) => {
  router.patch(
    route('pedidos.updateEstado', pedidoId),
    { estado: nuevoEstado },
    { preserveScroll: true }
  )
}

// Pago del pedido: con la pasarela real el servidor responde con una redirección a Mercado Pago.
const pagarPedido = (pedidoId) => {
  router.post(route('pedidos.pagar', pedidoId), {}, { preserveScroll: true })
}

const marcarNotificacionesLeidas = () => {
  router.post(route('notificaciones.marcarLeidas'), {}, { preserveScroll: true })
}
</script>

<template>
  <Head title="Dashboard" />

  <AuthenticatedLayout>
    <div class="py-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

      <!-- ============ NOTIFICACIONES ============ -->
      <section v-if="notificaciones.length > 0" class="space-y-3">
        <div class="flex items-center justify-between gap-4">
          <div class="flex items-center gap-3">
            <h2 class="text-xs font-bold text-gris-medio uppercase tracking-wider">Notificaciones pendientes</h2>
            <span class="min-w-7 h-7 px-2 rounded-full bg-acento text-principal text-xs font-extrabold flex items-center justify-center shadow-sm">
              {{ notificaciones.length }}
            </span>
          </div>

          <button
            @click="marcarNotificacionesLeidas"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-niebla text-principal text-xs font-bold rounded-xl border-2 border-slate-200 hover:border-principal/40 transition active:scale-95"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.check" />
            </svg>
            Marcar todas como leídas
          </button>
        </div>

        <div
          v-for="n in notificaciones"
          :key="n.id"
          class="p-4 rounded-2xl border-2 shadow-md flex items-start gap-3"
          :class="estiloNotificacion(n?.data?.estado).caja"
        >
          <div
            class="w-10 h-10 shrink-0 rounded-xl flex items-center justify-center"
            :class="estiloNotificacion(n?.data?.estado).icono"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" :d="estiloNotificacion(n?.data?.estado).path" />
            </svg>
          </div>
          <div class="min-w-0">
            <p class="font-extrabold text-sm tracking-tight">{{ n?.data?.titulo || 'Notificación del sistema' }}</p>
            <p class="text-sm mt-0.5 opacity-90">{{ n?.data?.mensaje }}</p>
          </div>
        </div>
      </section>

      <!-- =====================================================
           VISTA PARA EL PRESTADOR
           ===================================================== -->
      <div v-if="esPrestadorUser" class="space-y-6">

        <!-- Banner -->
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-principal via-principal to-[#1d4a8a] px-6 py-6 sm:px-8 sm:py-7 shadow-xl shadow-principal/20">
          <div class="absolute -top-16 -right-16 w-64 h-64 rounded-full bg-acento/20 blur-2xl"></div>
          <div class="absolute -bottom-24 left-1/3 w-72 h-72 rounded-full bg-white/5"></div>

          <div class="relative z-10 space-y-3">
            <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight leading-tight">
              Hola, <span class="text-acento">{{ nombreUsuario }}</span>
            </h1>

            <Link
              v-if="perfil?.estado_verificacion"
              :href="route('prestador.verificacion.show')"
              class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-[11px] font-bold uppercase tracking-wider border hover:brightness-110 transition"
              :class="estiloVerificacion.badge"
              title="Ver o completar mi verificación de identidad"
            >
              <span class="w-1.5 h-1.5 rounded-full" :class="estiloVerificacion.punto"></span>
              Perfil {{ perfil.estado_verificacion }}
              <template v-if="perfil.estado_verificacion !== 'verificado'"> · completar →</template>
            </Link>
          </div>
        </section>

        <!-- Aviso de perfil sin verificar -->
        <div
          v-if="!estaVerificado"
          class="p-4 rounded-2xl bg-amber-50 border-2 border-amber-200 text-amber-800 flex items-start gap-3"
        >
          <div class="w-10 h-10 shrink-0 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.alerta" />
            </svg>
          </div>
          <div>
            <p class="font-extrabold text-sm">Tu perfil aún no está verificado</p>
            <p class="text-sm mt-0.5">Podrás publicar servicios cuando un administrador lo apruebe.</p>
          </div>
        </div>

        <!-- Pestañas -->
        <div class="grid grid-cols-2 gap-3" role="tablist">
          <button
            type="button"
            role="tab"
            :aria-selected="pestana === 'pedidos'"
            @click="pestana = 'pedidos'"
            class="inline-flex items-center justify-center gap-2.5 py-3 rounded-xl border-2 text-sm font-bold transition-all duration-200 active:scale-95"
            :class="pestana === 'pedidos'
              ? 'bg-principal text-white border-principal shadow-md'
              : 'bg-white text-principal border-slate-200 hover:border-principal/40 hover:bg-niebla/60'"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
            </svg>
            Pedidos
            <span
              v-if="conteosPrestador.atender > 0"
              class="min-w-5 h-5 px-1.5 rounded-full bg-acento text-principal text-[11px] font-extrabold flex items-center justify-center"
            >
              {{ conteosPrestador.atender }}
            </span>
          </button>

          <button
            type="button"
            role="tab"
            :aria-selected="pestana === 'servicios'"
            @click="pestana = 'servicios'"
            class="inline-flex items-center justify-center gap-2.5 py-3 rounded-xl border-2 text-sm font-bold transition-all duration-200 active:scale-95"
            :class="pestana === 'servicios'
              ? 'bg-principal text-white border-principal shadow-md'
              : 'bg-white text-principal border-slate-200 hover:border-principal/40 hover:bg-niebla/60'"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.servicios" />
            </svg>
            Mis servicios
          </button>
        </div>

        <!-- ============ PESTAÑA: PEDIDOS ============ -->
        <section v-if="pestana === 'pedidos'" class="space-y-5">
          <div>
            <h2 class="text-2xl font-extrabold text-principal tracking-tight">Pedidos recibidos</h2>
            <p class="text-sm text-gris-medio mt-0.5">Solicitudes de tus clientes</p>
          </div>

          <!-- Sin pedidos -->
          <div
            v-if="!pedidos.length"
            class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-14 px-6 flex flex-col items-center text-center"
          >
            <div class="w-14 h-14 rounded-2xl bg-niebla text-principal flex items-center justify-center mb-3">
              <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
              </svg>
            </div>
            <p class="text-sm font-bold text-principal">Aún no tienes pedidos</p>
            <p class="text-xs text-gris-medio mt-1">Cuando un cliente solicite tu servicio, lo verás aquí.</p>
          </div>

          <template v-else>
            <!-- Contadores grandes: también filtran la lista -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <button
                v-for="c in CONTADORES"
                :key="c.clave"
                type="button"
                :aria-pressed="filtroPrestador === c.clave"
                @click="alternarFiltroPrestador(c.clave)"
                class="flex items-center gap-4 text-left px-5 py-4 rounded-2xl border-[3px] transition-all duration-200 active:scale-95"
                :class="[
                  c.clase,
                  filtroPrestador === c.clave
                    ? 'border-principal ring-4 ring-principal/15 shadow-lg'
                    : 'border-transparent shadow-md hover:-translate-y-0.5',
                ]"
              >
                <span class="text-3xl font-extrabold leading-none">{{ conteosPrestador[c.clave] }}</span>
                <span class="text-sm font-bold">{{ c.texto }}</span>
              </button>
            </div>

            <!-- Sin pedidos en este filtro -->
            <div
              v-if="!pedidosPrestadorVisibles.length"
              class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-10 px-6 text-center"
            >
              <p class="text-sm font-bold text-principal">No hay pedidos en esta categoría</p>
              <p class="text-xs text-gris-medio mt-1">Pulsa de nuevo el contador para ver todos.</p>
            </div>

            <!-- Tarjetas de pedidos -->
            <div v-else class="space-y-5">
              <article
                v-for="p in pedidosPrestadorVisibles"
                :key="p.id"
                class="bg-white rounded-2xl border-2 border-l-[6px] shadow-md p-5 sm:p-6 space-y-4 transition-all duration-300 hover:shadow-xl hover:-translate-y-0.5"
                :class="[grupoPrestador(p.estado) === 'atender' ? 'border-acento' : 'border-slate-200/90', bordeIzquierdo(p.estado)]"
              >
                <!-- Encabezado -->
                <div class="flex items-center gap-4">
                  <div
                    class="w-12 h-12 shrink-0 rounded-2xl text-white font-extrabold text-sm flex items-center justify-center shadow-sm ring-4 ring-niebla"
                    :class="GRUPOS_CANCELADOS.includes(p.estado) ? 'bg-slate-300' : 'bg-gradient-to-br from-principal to-[#1d4a8a]'"
                  >
                    {{ iniciales(nombreCliente(p)) }}
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-base sm:text-lg font-extrabold text-principal tracking-tight truncate">
                      {{ p.servicio?.titulo || ('Servicio #' + p.servicio_id) }}
                    </h3>
                    <p class="text-xs sm:text-sm text-gris-medio mt-0.5">
                      Cliente: {{ nombreCliente(p) }}<template v-if="p.created_at"> · {{ fecha(p.created_at) }}</template>
                    </p>
                  </div>
                  <span
                    class="ml-auto shrink-0 hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider border"
                    :class="estiloEstado(p.estado).badge"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="estiloEstado(p.estado).punto"></span>
                    {{ etiquetaEstado(p.estado) }}
                  </span>
                </div>

                <!-- Dirección y precio -->
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    v-if="p.direccion_servicio"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-principal bg-niebla/70 border border-principal/10 px-3 py-1 rounded-full"
                  >
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pin" />
                    </svg>
                    {{ p.direccion_servicio }}
                  </span>
                  <span class="inline-flex items-center text-sm font-extrabold text-principal bg-acento/20 border border-acento/50 px-3 py-1 rounded-full">
                    ${{ precioDe(p.servicio) }}
                  </span>
                </div>

                <!-- Progreso -->
                <div v-if="pasoDe(p) > 0" class="space-y-1.5">
                  <div class="flex gap-1.5">
                    <span
                      v-for="i in 5"
                      :key="i"
                      class="flex-1 h-2 rounded-full"
                      :class="claseTramo(pasoDe(p), i - 1)"
                    ></span>
                  </div>
                  <p class="text-[11px] font-semibold text-gris-medio">
                    Paso {{ pasoDe(p) }} de 5<template v-if="nombrePaso(p)"> · {{ nombrePaso(p) }}</template>
                  </p>
                </div>

                <!-- Qué está pasando -->
                <template v-for="m in [mensajePrestador(p)]" :key="p.id + '-msg'">
                  <div class="flex items-center gap-3 px-4 py-3 rounded-xl border text-sm font-semibold" :class="TONOS[m.tono]">
                    <span class="w-8 h-8 shrink-0 rounded-full flex items-center justify-center" :class="CHIP_TONO[m.tono]">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="ICONO_TONO[m.tono]" />
                      </svg>
                    </span>
                    <span>{{ m.texto }}</span>
                  </div>
                </template>
                <p v-if="p.disputa && disputaAbierta(p.disputa)" class="px-1 -mt-2 text-xs italic text-gris-medio">
                  Motivo del cliente: “{{ p.disputa.motivo }}”
                </p>
                <p v-else-if="p.disputa?.resolucion_notas" class="px-1 -mt-2 text-xs italic text-gris-medio">
                  Mediador: “{{ p.disputa.resolucion_notas }}”
                </p>

                <!-- Acciones: lo que te toca + Detalles + Fotos a la izquierda; Mensajes a la derecha -->
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                  <button
                    v-if="p.estado === 'pendiente'"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'aceptado')"
                    class="px-6 py-2.5 bg-green-600 hover:bg-green-700 text-white text-sm font-bold rounded-xl shadow-md hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Aceptar
                  </button>
                  <button
                    v-if="p.estado === 'pendiente'"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'rechazado')"
                    class="px-6 py-2.5 bg-white hover:bg-red-50 text-red-600 text-sm font-bold rounded-xl border-2 border-red-200 hover:border-red-300 transition active:scale-95"
                  >
                    Rechazar
                  </button>
                  <button
                    v-if="p.estado === 'aceptado'"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'en_progreso')"
                    class="px-6 py-2.5 bg-principal hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-md hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Iniciar trabajo
                  </button>
                  <button
                    v-if="p.estado === 'en_progreso'"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'completado')"
                    class="px-6 py-2.5 bg-acento hover:bg-yellow-400 text-principal text-sm font-bold rounded-xl shadow-md hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Finalizar trabajo
                  </button>

                  <!-- Detalles -->
                  <button
                    type="button"
                    @click="alternarDetalles(p.id)"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border-2 text-[13px] font-bold transition-all duration-200 active:scale-95"
                    :class="detallesAbiertos[p.id]
                      ? 'bg-principal text-white border-principal shadow-md'
                      : 'bg-sky-50 text-principal border-sky-200 hover:bg-sky-100 hover:border-sky-300 hover:-translate-y-0.5'"
                    :aria-expanded="!!detallesAbiertos[p.id]"
                    aria-label="Detalles del pedido"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.info" />
                    </svg>
                    Detalles
                  </button>

                  <!-- Fotos del trabajo -->
                  <div v-if="tieneFotos(p)" class="acc-fotos">
                    <EvidenciaPedido :pedido-id="p.id" etiqueta="Fotos" />
                  </div>

                  <!-- Mensajes: lo más visible, a la derecha -->
                  <div class="ml-auto acc-chat">
                    <ChatPedido
                      :pedido-id="p.id"
                      :contraparte="p.cliente?.nombre"
                      :abrir-inicial="chatInicial === p.id"
                    />
                  </div>
                </div>

                <!-- Detalles del pedido -->
                <dl v-if="detallesAbiertos[p.id]" class="pt-4 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Servicio</dt>
                    <dd class="font-semibold text-principal">{{ p.servicio?.titulo || ('Servicio #' + p.servicio_id) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Precio</dt>
                    <dd class="font-semibold text-principal">${{ precioDe(p.servicio) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Cliente</dt>
                    <dd class="font-semibold text-principal">{{ nombreCliente(p) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Dirección del servicio</dt>
                    <dd class="font-semibold text-principal">{{ p.direccion_servicio || '—' }}</dd>
                  </div>
                  <div v-if="p.fecha_deseada">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Fecha preferida</dt>
                    <dd class="font-semibold text-principal">{{ fecha(p.fecha_deseada) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Estado</dt>
                    <dd>
                      <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider border"
                        :class="estiloEstado(p.estado).badge"
                      >
                        <span class="w-1.5 h-1.5 rounded-full" :class="estiloEstado(p.estado).punto"></span>
                        {{ etiquetaEstado(p.estado) }}
                      </span>
                    </dd>
                  </div>
                </dl>
              </article>
            </div>
          </template>
        </section>

        <!-- ============ PESTAÑA: MIS SERVICIOS ============ -->
        <section v-else class="space-y-5">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-2xl font-extrabold text-principal tracking-tight">Mis servicios</h2>
              <p class="text-sm text-gris-medio mt-0.5">
                {{ serviciosActivos }} de {{ servicios.length }} visibles en el catálogo
              </p>
            </div>

            <!-- Vista: cuadros o lista -->
            <div class="inline-flex bg-white border-2 border-slate-200 rounded-xl p-1 gap-1" role="group" aria-label="Tipo de vista">
              <button
                type="button"
                @click="vistaServicios = 'cuadros'"
                class="w-10 h-9 inline-flex items-center justify-center rounded-lg transition active:scale-95"
                :class="vistaServicios === 'cuadros' ? 'bg-principal text-white' : 'text-principal hover:bg-niebla'"
                title="Ver en cuadros"
                aria-label="Ver en cuadros"
                :aria-pressed="vistaServicios === 'cuadros'"
              >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.cuadros" />
                </svg>
              </button>
              <button
                type="button"
                @click="vistaServicios = 'lista'"
                class="w-10 h-9 inline-flex items-center justify-center rounded-lg transition active:scale-95"
                :class="vistaServicios === 'lista' ? 'bg-principal text-white' : 'text-principal hover:bg-niebla'"
                title="Ver en lista"
                aria-label="Ver en lista"
                :aria-pressed="vistaServicios === 'lista'"
              >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.lista" />
                </svg>
              </button>
            </div>
          </div>

          <!-- Formulario de nuevo servicio -->
          <form
            v-if="mostrarFormServicio"
            ref="formularioServicio"
            @submit.prevent="guardarServicio"
            class="p-6 bg-white rounded-2xl border-2 border-acento shadow-md space-y-4"
          >
            <h3 class="text-lg font-extrabold text-principal tracking-tight">Nuevo servicio</h3>

            <div>
              <label :class="claseLabel">Nombre del servicio</label>
              <input
                v-model="formServicio.titulo"
                type="text"
                required
                maxlength="255"
                placeholder="Ej: Reparación de fugas y cañerías"
                :class="claseInput"
              />
              <span v-if="formServicio.errors.titulo" class="block mt-1 text-xs font-semibold text-red-600">{{ formServicio.errors.titulo }}</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label :class="claseLabel">Categoría</label>
                <select v-model="formServicio.categoria_id" required :class="claseInput">
                  <option value="" disabled>Selecciona una categoría</option>
                  <option v-for="c in categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
                </select>
                <span v-if="formServicio.errors.categoria_id" class="block mt-1 text-xs font-semibold text-red-600">{{ formServicio.errors.categoria_id }}</span>
              </div>

              <div>
                <label :class="claseLabel">Precio estimado ($)</label>
                <input
                  v-model="formServicio.precio"
                  type="number"
                  step="0.01"
                  min="0"
                  placeholder="0.00"
                  :class="claseInput"
                />
                <span v-if="formServicio.errors.precio" class="block mt-1 text-xs font-semibold text-red-600">{{ formServicio.errors.precio }}</span>
              </div>
            </div>

            <div>
              <label :class="claseLabel">Descripción detallada</label>
              <textarea
                v-model="formServicio.descripcion"
                rows="3"
                required
                placeholder="Describe lo que incluye..."
                :class="claseInput"
              ></textarea>
              <span v-if="formServicio.errors.descripcion" class="block mt-1 text-xs font-semibold text-red-600">{{ formServicio.errors.descripcion }}</span>
            </div>

            <div class="flex justify-end gap-3">
              <button
                type="button"
                @click="cancelarFormServicio"
                class="px-5 py-2.5 bg-white hover:bg-slate-50 text-grafito text-sm font-bold rounded-xl border-2 border-slate-200 transition active:scale-95"
              >
                Cancelar
              </button>
              <button
                type="submit"
                :disabled="formServicio.processing"
                class="px-6 py-2.5 bg-principal text-white text-sm font-bold rounded-xl shadow-md hover:bg-slate-800 transition-all duration-200 active:scale-95"
                :class="{ 'opacity-50 cursor-not-allowed': formServicio.processing }"
              >
                Guardar y publicar
              </button>
            </div>
          </form>

          <!-- Sin servicios (y sin poder publicar todavía) -->
          <div
            v-if="!servicios.length && !estaVerificado"
            class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-14 px-6 flex flex-col items-center text-center"
          >
            <div class="w-14 h-14 rounded-2xl bg-niebla text-principal flex items-center justify-center mb-3">
              <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.servicios" />
              </svg>
            </div>
            <p class="text-sm font-bold text-principal">Aún no has publicado servicios</p>
            <p class="text-xs text-gris-medio mt-1">Podrás publicar cuando un administrador apruebe tu perfil.</p>
          </div>

          <!-- Vista en cuadros -->
          <div v-else-if="vistaServicios === 'cuadros'" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <article
              v-for="s in servicios"
              :key="s.id"
              class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-md overflow-hidden flex flex-col"
            >
              <div class="h-20 px-5 flex items-center justify-between text-white" :class="estiloCategoria(categoriaDe(s)).banda">
                <span class="text-xs font-bold uppercase tracking-wider">{{ categoriaDe(s) }}</span>
                <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true">
                  <path
                    v-for="(d, i) in estiloCategoria(categoriaDe(s)).iconos"
                    :key="i"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    :d="d"
                  />
                </svg>
              </div>

              <div class="p-5 flex flex-col flex-1">
                <div class="flex items-start justify-between gap-3">
                  <h3 class="text-base font-extrabold text-principal tracking-tight">{{ s.titulo }}</h3>
                  <span class="shrink-0 text-sm font-extrabold text-principal bg-acento px-3.5 py-1 rounded-full">
                    ${{ precioDe(s) }}
                  </span>
                </div>

                <p class="text-sm text-gris-medio leading-relaxed mt-2 mb-4 line-clamp-3">{{ s.descripcion }}</p>

                <div class="mt-auto pt-4 border-t border-slate-200 flex items-center justify-between gap-3">
                  <span class="text-sm font-bold" :class="s.activo ? 'text-green-700' : 'text-gris-medio'">
                    {{ s.activo ? 'Visible en el catálogo' : 'Oculto' }}
                  </span>
                  <button
                    type="button"
                    role="switch"
                    :aria-checked="!!s.activo"
                    :aria-label="s.activo ? 'Ocultar del catálogo' : 'Mostrar en el catálogo'"
                    @click="toggleServicio(s.id)"
                    class="relative shrink-0 w-14 h-8 rounded-full transition-colors duration-200 focus:outline-none focus-visible:ring-4 focus-visible:ring-principal/30"
                    :class="s.activo ? 'bg-green-600' : 'bg-slate-300'"
                  >
                    <span
                      class="absolute top-1 left-1 w-6 h-6 rounded-full bg-white shadow transition-transform duration-200"
                      :class="s.activo ? 'translate-x-6' : 'translate-x-0'"
                    ></span>
                  </button>
                </div>
              </div>
            </article>

            <!-- Publicar servicio -->
            <button
              v-if="estaVerificado"
              type="button"
              @click="abrirFormServicio"
              class="min-h-[13rem] rounded-2xl border-2 border-dashed border-acento hover:bg-acento/10 flex flex-col items-center justify-center gap-1.5 transition active:scale-95"
            >
              <svg class="w-8 h-8 text-yellow-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.mas" />
              </svg>
              <span class="text-base font-extrabold text-principal">Publicar servicio</span>
              <span class="text-xs text-gris-medio">Aparecerá en el catálogo</span>
            </button>
          </div>

          <!-- Vista en lista -->
          <div v-else class="space-y-3">
            <div
              v-for="s in servicios"
              :key="s.id"
              class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-sm px-4 py-3 flex items-center gap-4"
            >
              <div class="w-12 h-12 shrink-0 rounded-xl text-white flex items-center justify-center" :class="estiloCategoria(categoriaDe(s)).cuadro">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                  <path
                    v-for="(d, i) in estiloCategoria(categoriaDe(s)).iconos"
                    :key="i"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    :d="d"
                  />
                </svg>
              </div>

              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2 flex-wrap">
                  <h3 class="text-sm sm:text-base font-extrabold text-principal tracking-tight">{{ s.titulo }}</h3>
                  <span class="text-xs font-extrabold text-principal bg-acento px-2.5 py-0.5 rounded-full">${{ precioDe(s) }}</span>
                </div>
                <p class="text-xs text-gris-medio mt-0.5 truncate">{{ categoriaDe(s) }} · {{ s.descripcion }}</p>
              </div>

              <div class="flex items-center gap-3 shrink-0">
                <span class="hidden sm:inline text-sm font-bold" :class="s.activo ? 'text-green-700' : 'text-gris-medio'">
                  {{ s.activo ? 'Visible en el catálogo' : 'Oculto' }}
                </span>
                <button
                  type="button"
                  role="switch"
                  :aria-checked="!!s.activo"
                  :aria-label="s.activo ? 'Ocultar del catálogo' : 'Mostrar en el catálogo'"
                  @click="toggleServicio(s.id)"
                  class="relative shrink-0 w-14 h-8 rounded-full transition-colors duration-200 focus:outline-none focus-visible:ring-4 focus-visible:ring-principal/30"
                  :class="s.activo ? 'bg-green-600' : 'bg-slate-300'"
                >
                  <span
                    class="absolute top-1 left-1 w-6 h-6 rounded-full bg-white shadow transition-transform duration-200"
                    :class="s.activo ? 'translate-x-6' : 'translate-x-0'"
                  ></span>
                </button>
              </div>
            </div>

            <!-- Publicar servicio -->
            <button
              v-if="estaVerificado"
              type="button"
              @click="abrirFormServicio"
              class="w-full py-4 rounded-2xl border-2 border-dashed border-acento hover:bg-acento/10 flex items-center justify-center gap-2 transition active:scale-95"
            >
              <svg class="w-5 h-5 text-yellow-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.mas" />
              </svg>
              <span class="text-sm font-extrabold text-principal">Publicar servicio</span>
            </button>
          </div>
        </section>
      </div>

      <!-- =====================================================
           VISTA PARA EL CLIENTE
           ===================================================== -->
      <div v-else class="space-y-6">

        <!-- Banner (delgado): saludo, contadores y acceso al catálogo -->
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-principal via-principal to-[#1d4a8a] px-6 py-6 sm:px-8 sm:py-7 shadow-xl shadow-principal/20">
          <div class="absolute -top-16 -right-16 w-64 h-64 rounded-full bg-acento/20 blur-2xl"></div>
          <div class="absolute -bottom-24 left-1/3 w-72 h-72 rounded-full bg-white/5"></div>

          <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-1">
              <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight leading-tight">
                Hola, <span class="text-acento">{{ nombreUsuario }}</span>
              </h1>
              <p class="text-sm text-niebla/80">¿Qué servicio necesitas hoy?</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
              <div class="bg-white/10 border border-white/15 rounded-2xl px-5 py-2.5 text-center min-w-24">
                <p class="text-2xl font-extrabold text-acento leading-none">{{ pedidosActivosCliente }}</p>
                <p class="text-[11px] text-niebla/80 mt-1 font-semibold">Pedidos activos</p>
              </div>
              <div class="bg-white/10 border border-white/15 rounded-2xl px-5 py-2.5 text-center min-w-24">
                <p class="text-2xl font-extrabold text-acento leading-none">{{ pedidosCompletadosCliente }}</p>
                <p class="text-[11px] text-niebla/80 mt-1 font-semibold">Completados</p>
              </div>

              <Link
                :href="route('servicios.index')"
                class="inline-flex items-center gap-2 px-5 py-3 bg-acento text-principal text-sm font-bold rounded-xl shadow-md hover:bg-yellow-400 hover:-translate-y-0.5 hover:shadow-lg transition-all duration-200 active:scale-95"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.buscar" />
                </svg>
                Explorar servicios
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.flecha" />
                </svg>
              </Link>
            </div>
          </div>
        </section>

        <!-- Mis pedidos -->
        <section class="space-y-4">
          <div class="flex items-center justify-between gap-4">
            <div>
              <h2 class="text-2xl font-extrabold text-principal tracking-tight">Mis pedidos</h2>
              <p class="text-sm text-gris-medio mt-0.5">Sigue el estado de tus solicitudes</p>
            </div>
          </div>

          <!-- Sin pedidos -->
          <div
            v-if="!misPedidos.length"
            class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-14 px-6 flex flex-col items-center text-center"
          >
            <div class="w-14 h-14 rounded-2xl bg-niebla text-principal flex items-center justify-center mb-3">
              <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
              </svg>
            </div>
            <p class="text-sm font-bold text-principal">Aún no has solicitado servicios</p>
            <p class="text-xs text-gris-medio mt-1 mb-4">Explora el catálogo y pide tu primer servicio.</p>
            <Link
              :href="route('servicios.index')"
              class="inline-flex items-center gap-2 px-5 py-2.5 bg-principal hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
            >
              Explorar servicios
            </Link>
          </div>

          <template v-else>
            <!-- Filtros por estado -->
            <div class="flex flex-nowrap sm:flex-wrap gap-2 overflow-x-auto sm:overflow-visible -mx-1 px-1 pb-1">
              <button
                v-for="f in FILTROS"
                :key="f.clave"
                type="button"
                @click="filtroEstado = f.clave"
                class="shrink-0 px-4 py-2 rounded-full border-2 text-xs sm:text-sm font-bold transition-all duration-200 active:scale-95"
                :class="filtroEstado === f.clave
                  ? 'bg-principal text-white border-principal shadow-md'
                  : 'bg-white text-principal border-slate-200 hover:border-principal/40 hover:bg-niebla/60'"
              >
                {{ f.texto }} · {{ conteos[f.clave] }}
              </button>
            </div>

            <!-- Sin pedidos en este filtro -->
            <div
              v-if="!pedidosVisibles.length"
              class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-10 px-6 text-center"
            >
              <p class="text-sm font-bold text-principal">No hay pedidos en esta categoría</p>
            </div>

            <!-- Tarjetas de pedidos -->
            <div v-else class="space-y-4">
              <article
                v-for="p in pedidosVisibles"
                :key="p.id"
                class="bg-white rounded-2xl border-2 border-l-[6px] shadow-md p-5 space-y-4 transition-all duration-300 hover:shadow-xl hover:-translate-y-0.5"
                :class="[necesitaAtencion(p) ? 'border-acento' : 'border-slate-200/90', bordeIzquierdo(p.estado)]"
              >
                <!-- Encabezado -->
                <div class="flex items-center gap-3">
                  <div
                    class="w-11 h-11 shrink-0 rounded-xl text-white font-extrabold text-sm flex items-center justify-center shadow-sm ring-4 ring-niebla"
                    :class="GRUPOS_CANCELADOS.includes(p.estado) ? 'bg-slate-300' : 'bg-gradient-to-br from-principal to-[#1d4a8a]'"
                  >
                    {{ iniciales(nombrePrestadorCompleto(p)) }}
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-base sm:text-lg font-extrabold text-principal tracking-tight truncate">
                      {{ p.servicio?.titulo || ('Pedido #' + p.id) }}
                    </h3>
                    <p class="text-xs text-gris-medio mt-0.5 flex items-center gap-1.5 flex-wrap">
                      <span>Con {{ nombrePrestadorCompleto(p) }}</span>
                      <span v-if="p.created_at" class="flex items-center gap-1">
                        ·
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.calendario" />
                        </svg>
                        {{ fecha(p.created_at) }}
                      </span>
                    </p>
                  </div>
                  <span
                    class="ml-auto shrink-0 hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider border"
                    :class="estiloEstado(p.estado).badge"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="estiloEstado(p.estado).punto"></span>
                    {{ etiquetaEstado(p.estado) }}
                  </span>
                </div>

                <!-- Progreso -->
                <div v-if="pasoDe(p) > 0" class="space-y-1.5">
                  <div class="flex gap-1.5">
                    <span
                      v-for="i in 5"
                      :key="i"
                      class="flex-1 h-2 rounded-full"
                      :class="claseTramo(pasoDe(p), i - 1)"
                    ></span>
                  </div>
                  <p class="text-[11px] font-semibold text-gris-medio">
                    Paso {{ pasoDe(p) }} de 5<template v-if="nombrePaso(p)"> · {{ nombrePaso(p) }}</template>
                  </p>
                </div>

                <!-- Qué está pasando -->
                <template v-for="m in [mensajeDe(p)]" :key="p.id + '-msg'">
                  <div class="flex items-center gap-3 px-4 py-3 rounded-xl border text-sm font-semibold" :class="TONOS[m.tono]">
                    <span class="w-8 h-8 shrink-0 rounded-full flex items-center justify-center" :class="CHIP_TONO[m.tono]">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="ICONO_TONO[m.tono]" />
                      </svg>
                    </span>
                    <span>{{ m.texto }}</span>
                  </div>
                </template>
                <p v-if="p.disputa?.resolucion_notas" class="px-1 -mt-2 text-xs italic text-gris-medio">
                  Mediador: “{{ p.disputa.resolucion_notas }}”
                </p>

                <!-- Acciones: lo que te toca + Detalles + Fotos a la izquierda; Mensajes a la derecha -->
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                  <button
                    v-if="p.estado === 'aceptado'"
                    type="button"
                    @click="pagarPedido(p.id)"
                    class="px-5 py-2.5 bg-acento text-principal text-sm font-bold rounded-xl shadow-md hover:bg-yellow-400 hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Pagar
                  </button>
                  <button
                    v-if="p.estado === 'completado'"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'confirmado')"
                    class="px-5 py-2.5 bg-acento text-principal text-sm font-bold rounded-xl shadow-md hover:bg-yellow-400 hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Confirmar trabajo
                  </button>
                  <button
                    v-if="p.estado === 'completado' && disputasHabilitadas && !p.disputa"
                    type="button"
                    @click="abrirModalDisputa(p)"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2.5 bg-white hover:bg-orange-50 text-orange-700 text-xs font-bold rounded-xl border-2 border-orange-200 hover:border-orange-300 transition active:scale-95"
                  >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.alerta" />
                    </svg>
                    Reportar un problema
                  </button>
                  <button
                    v-if="p.estado === 'pendiente'"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'cancelado')"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-white hover:bg-red-50 text-red-600 text-xs font-bold rounded-xl border-2 border-red-200 hover:border-red-300 transition active:scale-95"
                  >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.cerrar" />
                    </svg>
                    Cancelar pedido
                  </button>
                  <Link
                    v-if="p.estado === 'rechazado'"
                    :href="route('servicios.index')"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-white hover:bg-niebla text-principal text-xs font-bold rounded-xl border-2 border-slate-200 hover:border-principal/40 transition active:scale-95"
                  >
                    Buscar otro servicio
                  </Link>

                  <!-- Detalles -->
                  <button
                    type="button"
                    @click="alternarDetalles(p.id)"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border-2 text-[13px] font-bold transition-all duration-200 active:scale-95"
                    :class="detallesAbiertos[p.id]
                      ? 'bg-principal text-white border-principal shadow-md'
                      : 'bg-sky-50 text-principal border-sky-200 hover:bg-sky-100 hover:border-sky-300 hover:-translate-y-0.5'"
                    :aria-expanded="!!detallesAbiertos[p.id]"
                    aria-label="Detalles del pedido"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.info" />
                    </svg>
                    Detalles
                  </button>

                  <!-- Fotos del trabajo -->
                  <div v-if="tieneFotos(p)" class="acc-fotos">
                    <EvidenciaPedido :pedido-id="p.id" etiqueta="Fotos" />
                  </div>

                  <!-- Mensajes: lo más visible, a la derecha -->
                  <div class="ml-auto acc-chat">
                    <ChatPedido
                      :pedido-id="p.id"
                      :contraparte="p.servicio?.perfilPrestador?.user?.nombre"
                      :abrir-inicial="chatInicial === p.id"
                    />
                  </div>
                </div>

                <!-- Detalles del pedido -->
                <dl v-if="detallesAbiertos[p.id]" class="pt-4 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Pedido</dt>
                    <dd class="font-semibold text-principal">#{{ p.id }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Prestador</dt>
                    <dd class="font-semibold text-principal">{{ nombrePrestadorCompleto(p) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Dirección del servicio</dt>
                    <dd class="font-semibold text-principal">{{ p.direccion_servicio || '—' }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Precio estimado</dt>
                    <dd class="font-semibold text-principal">${{ precioDe(p.servicio) }}</dd>
                  </div>
                  <div v-if="p.fecha_deseada">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Fecha preferida</dt>
                    <dd class="font-semibold text-principal">{{ fecha(p.fecha_deseada) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Estado</dt>
                    <dd>
                      <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider border"
                        :class="estiloEstado(p.estado).badge"
                      >
                        <span class="w-1.5 h-1.5 rounded-full" :class="estiloEstado(p.estado).punto"></span>
                        {{ etiquetaEstado(p.estado) }}
                      </span>
                    </dd>
                  </div>
                </dl>

                <!-- Reseña: el backend solo acepta calificar pedidos confirmados -->
                <div v-if="p.estado === 'confirmado'" class="pt-4 border-t border-slate-200">
                  <div v-if="p.resena" class="space-y-1">
                    <div class="flex items-center gap-2">
                      <span class="text-xs font-bold text-principal uppercase tracking-wider">Tu reseña</span>
                      <div class="flex">
                        <svg
                          v-for="n in 5"
                          :key="n"
                          class="w-4 h-4"
                          :class="n <= (p.resena.calificacion || 5) ? 'text-acento' : 'text-slate-300'"
                          viewBox="0 0 20 20"
                          fill="currentColor"
                        >
                          <path :d="iconos.estrella" />
                        </svg>
                      </div>
                    </div>
                    <p v-if="p.resena.comentario" class="text-xs text-gris-medio italic">"{{ p.resena.comentario }}"</p>
                  </div>

                  <form v-else @submit.prevent="enviarResena(p.id)" class="space-y-3">
                    <div class="flex items-center gap-3">
                      <label class="text-xs font-bold text-principal uppercase tracking-wider">Calificar servicio</label>
                      <div class="flex gap-0.5">
                        <button
                          v-for="n in 5"
                          :key="n"
                          type="button"
                          @click="calificacionForm[p.id] = n"
                          class="transition-transform duration-150 hover:scale-125 focus:outline-none"
                          :title="n + (n === 1 ? ' estrella' : ' estrellas')"
                        >
                          <svg
                            class="w-6 h-6"
                            :class="n <= (calificacionForm[p.id] || 5) ? 'text-acento' : 'text-slate-300'"
                            viewBox="0 0 20 20"
                            fill="currentColor"
                          >
                            <path :d="iconos.estrella" />
                          </svg>
                        </button>
                      </div>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2">
                      <input
                        v-model="comentarioForm[p.id]"
                        type="text"
                        maxlength="1000"
                        placeholder="Escribe una opinión sobre el trabajo realizado (opcional)..."
                        :class="claseInput"
                      />
                      <button
                        type="submit"
                        class="shrink-0 px-5 py-2 bg-principal hover:bg-slate-800 text-white text-xs font-bold rounded-xl shadow-md transition active:scale-95"
                      >
                        Enviar calificación
                      </button>
                    </div>
                  </form>
                </div>
              </article>
            </div>
          </template>
        </section>
      </div>

      <!-- =====================================================
           MODAL PARA REPORTAR UN PROBLEMA (DISPUTA, RF-38)
           ===================================================== -->
      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="pedidoADisputar && !esPrestadorUser"
          class="fixed inset-0 bg-principal/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
          role="dialog"
          aria-modal="true"
          @click.self="cerrarModalDisputa"
        >
          <div class="bg-white rounded-3xl border-2 border-slate-200/90 max-w-md w-full p-7 space-y-5 shadow-2xl">
            <div class="flex items-start gap-3">
              <div class="w-12 h-12 shrink-0 rounded-2xl bg-orange-100 border border-orange-200 text-orange-600 flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.alerta" />
                </svg>
              </div>
              <div class="min-w-0">
                <h3 class="text-lg font-extrabold text-principal tracking-tight">Reportar un problema</h3>
                <p class="text-sm text-gris-medio truncate">{{ pedidoADisputar.servicio?.titulo || ('Pedido #' + pedidoADisputar.id) }}</p>
              </div>
            </div>

            <p class="text-xs text-grafito leading-relaxed">
              Tu pago seguirá retenido y un mediador revisará las fotos de ambas partes.
              Si tienes fotos del problema, súbelas desde el botón Fotos del pedido antes o después de enviar.
            </p>

            <form @submit.prevent="enviarDisputa" class="space-y-4">
              <div>
                <label for="motivo-disputa" :class="claseLabel">¿Qué pasó?</label>
                <textarea
                  id="motivo-disputa"
                  v-model="formDisputa.motivo"
                  rows="5"
                  required
                  maxlength="1500"
                  placeholder="Describe el problema con el trabajo (mínimo 20 caracteres)."
                  :class="claseInput"
                ></textarea>
                <div class="mt-1 flex items-center justify-between gap-2">
                  <span class="text-xs font-semibold text-red-600">
                    {{ formDisputa.errors.motivo || formDisputa.errors.pedido_id }}
                  </span>
                  <span class="text-[11px] text-gris-medio">{{ formDisputa.motivo.trim().length }}/1500</span>
                </div>
              </div>

              <div class="flex gap-3 pt-2">
                <button
                  type="button"
                  @click="cerrarModalDisputa"
                  class="flex-1 py-2.5 bg-white hover:bg-slate-50 text-grafito text-sm font-bold rounded-xl border-2 border-slate-200 transition active:scale-95"
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  :disabled="formDisputa.processing || formDisputa.motivo.trim().length < MIN_MOTIVO"
                  class="flex-1 py-2.5 bg-orange-600 hover:bg-orange-700 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
                  :class="{ 'opacity-50 cursor-not-allowed': formDisputa.processing || formDisputa.motivo.trim().length < MIN_MOTIVO }"
                >
                  Abrir disputa
                </button>
              </div>
            </form>
          </div>
        </div>
      </Transition>

    </div>
  </AuthenticatedLayout>
</template>

<style>
/*
 * Botones de Fotos y Mensajes de cada pedido.
 * Los componentes (EvidenciaPedido y ChatPedido) traen su propio botón con estilo básico;
 * aquí se les da más color y presencia sin tocar su código.
 */
.acc-fotos > button,
.acc-chat > button {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.625rem 1rem;
  border-width: 2px;
  border-radius: 0.75rem;
  font-size: 0.8125rem;
  font-weight: 700;
  transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease, border-color 0.2s ease;
}

.acc-fotos > button svg,
.acc-chat > button svg {
  width: 1.125rem;
  height: 1.125rem;
}

/* Fotos: dorado suave */
.acc-fotos > button {
  background-color: #fffbeb;
  border-color: #fde68a;
  color: #92400e;
}

.acc-fotos > button:hover {
  background-color: #fef3c7;
  border-color: #fcd34d;
  transform: translateY(-2px);
  box-shadow: 0 6px 12px -4px rgba(180, 120, 0, 0.35);
}

/* Mensajes: azul marino sólido con el ícono dorado */
.acc-chat > button {
  background-color: #14305d;
  border-color: #14305d;
  color: #ffffff;
  box-shadow: 0 4px 10px -2px rgba(20, 48, 93, 0.35);
}

.acc-chat > button svg {
  color: #edb10c;
}

.acc-chat > button:hover {
  background-color: #1d4a8a;
  border-color: #1d4a8a;
  transform: translateY(-2px);
  box-shadow: 0 8px 14px -4px rgba(20, 48, 93, 0.45);
}

.acc-fotos > button:active,
.acc-chat > button:active {
  transform: scale(0.95);
}
</style>