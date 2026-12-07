<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AvatarUsuario from '@/Components/AvatarUsuario.vue'
import EvidenciaPedido from '@/Components/EvidenciaPedido.vue'
import ChatPedido from '@/Components/ChatPedido.vue'
import { usarNoLeidos } from '@/composables/useChat'
import { mostrarAviso } from '@/offline/sync'
import { guardarPedidos } from '@/offline/snapshots'

const props = defineProps({
  esPrestador: { type: Boolean, default: false },
  // Prestador: pedidos recibidos. Cliente: pedidos solicitados. Cada uno trae `acciones`.
  pedidos: { type: Array, default: () => [] },
})

const page = usePage()

// --- Datos disponibles sin conexión (IndexedDB) ---
const guardarCopiaLocal = () => {
  if (!navigator.onLine) return
  guardarPedidos({ esPrestador: props.esPrestador, pedidos: props.pedidos })
}
onMounted(guardarCopiaLocal)
watch(() => props.pedidos, guardarCopiaLocal)

// Chat del pedido (RF-22): contador de mensajes sin leer y apertura directa desde el aviso
// push, que lleva a /dashboard?chat=ID (el servidor lo redirige aquí con ?chat=ID).
usarNoLeidos()
const chatInicial = typeof window !== 'undefined'
  ? Number(new URLSearchParams(window.location.search).get('chat')) || null
  : null

const esPrestadorUser = computed(() => props.esPrestador)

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
  todos: props.pedidos.length,
  curso: props.pedidos.filter((p) => grupoDe(p.estado) === 'curso').length,
  completados: props.pedidos.filter((p) => grupoDe(p.estado) === 'completados').length,
  cancelados: props.pedidos.filter((p) => grupoDe(p.estado) === 'cancelados').length,
}))

// Lo que le toca hacer al cliente: pagar o confirmar el trabajo.
const necesitaAtencion = (p) => ['aceptado', 'completado'].includes(p.estado)

// Los pedidos que requieren atención van primero.
const pedidosVisibles = computed(() => {
  const lista = props.pedidos.filter(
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
  if (p.moderacion_estado === 'en_revision') {
    return { texto: 'Tu solicitud está en revisión de seguridad. Se enviará al prestador en cuanto se apruebe.', tono: 'atencion' }
  }
  if (p.moderacion_estado === 'rechazado') {
    return { texto: 'Tu solicitud no cumple las normas de OficiosYa y fue cancelada.', tono: 'peligro' }
  }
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
// Cada pedido trae `acciones`: a qué estados puede moverlo ESTE usuario (lo decide el servidor).
const puede = (p, estado) => (p.acciones || []).includes(estado)

// Por atender = te toca actuar. En espera = depende de otra persona (pago, confirmación, mediador).
const grupoPrestador = (p) => {
  if (['rechazado', 'cancelado', 'confirmado'].includes(p.estado)) return 'terminados'
  if (p.estado === 'en_progreso') return 'curso'
  if (p.estado === 'pendiente') return 'atender'
  if (['aceptado', 'pagado'].includes(p.estado) && puede(p, 'en_progreso')) return 'atender'
  return 'espera'
}

const GRUPOS_PRESTADOR = [
  { clave: 'atender', texto: 'Por atender', ayuda: 'Te toca responder o iniciar', punto: 'bg-acento' },
  { clave: 'curso', texto: 'En curso', ayuda: 'Trabajo en marcha', punto: 'bg-[#1d4a8a]' },
  { clave: 'espera', texto: 'En espera', ayuda: 'Depende del cliente o del mediador', punto: 'bg-sky-400' },
  { clave: 'terminados', texto: 'Terminados', ayuda: 'Confirmados, rechazados o cancelados', punto: 'bg-green-500' },
]

const conteosPrestador = computed(() => {
  const c = { atender: 0, curso: 0, espera: 0, terminados: 0 }
  props.pedidos.forEach((p) => (c[grupoPrestador(p)] += 1))
  return { ...c, todos: props.pedidos.length }
})

const pestanaInicial = () => {
  const c = conteosPrestador.value
  if (c.atender > 0) return 'atender'
  if (c.curso > 0) return 'curso'
  if (c.espera > 0) return 'espera'
  return 'todos'
}
const pestanaPrestador = ref(pestanaInicial())
const busquedaPrestador = ref('')
const ordenPrestador = ref('recientes')

const sinTildes = (t) => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const pedidosPrestadorFiltrados = computed(() => {
  const texto = sinTildes(busquedaPrestador.value).trim()

  const lista = props.pedidos.filter((p) => {
    if (pestanaPrestador.value !== 'todos' && grupoPrestador(p) !== pestanaPrestador.value) return false
    if (!texto) return true
    return sinTildes(`${p.id} ${p.servicio?.titulo ?? ''} ${p.cliente?.nombre ?? ''} ${p.direccion_servicio ?? ''}`).includes(texto)
  })

  const tiempo = (v) => (v ? new Date(v).getTime() : 0)
  const orden = {
    recientes: (a, b) => tiempo(b.created_at) - tiempo(a.created_at),
    antiguos: (a, b) => tiempo(a.created_at) - tiempo(b.created_at),
    programada: (a, b) => (tiempo(a.fecha_programada) || Infinity) - (tiempo(b.fecha_programada) || Infinity),
  }[ordenPrestador.value]

  return [...lista].sort(orden)
})

// En "Todos" se agrupa con encabezados; en el resto es una sola lista.
const seccionesPrestador = computed(() => {
  if (pestanaPrestador.value !== 'todos') {
    return [{ clave: pestanaPrestador.value, titulo: null, items: pedidosPrestadorFiltrados.value }]
  }
  return GRUPOS_PRESTADOR.map((g) => ({
    clave: g.clave,
    titulo: g,
    items: pedidosPrestadorFiltrados.value.filter((p) => grupoPrestador(p) === g.clave),
  })).filter((s) => s.items.length)
})

const hace = (valor) => {
  if (!valor) return ''
  const min = Math.max(1, Math.round((Date.now() - new Date(valor).getTime()) / 60000))
  if (min < 60) return `hace ${min} min`
  const h = Math.round(min / 60)
  if (h < 24) return `hace ${h} h`
  const d = Math.round(h / 24)
  return `hace ${d} ${d === 1 ? 'día' : 'días'}`
}

// Una solicitud sin responder más de 24 h se resalta: el cliente está esperando.
const esperaMucho = (p) => p.estado === 'pendiente' && Date.now() - new Date(p.created_at).getTime() >= 24 * 36e5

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

</script>

<template>
  <Head title="Pedidos" />

  <AuthenticatedLayout>
    <div class="py-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

      <!-- =====================================================
           PRESTADOR: pedidos recibidos
           ===================================================== -->
      <div v-if="esPrestadorUser" class="space-y-5">
        <div>
          <h1 class="text-2xl font-extrabold text-principal tracking-tight">Pedidos recibidos</h1>
          <p class="text-sm text-gris-medio mt-0.5">Lo que te toca hacer aparece primero.</p>
        </div>

        <div
          v-if="!pedidos.length"
          class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-14 px-6 flex flex-col items-center text-center"
        >
          <div class="w-14 h-14 rounded-2xl bg-niebla text-principal flex items-center justify-center mb-3">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
            </svg>
          </div>
          <p class="text-sm font-bold text-principal">Aún no tienes pedidos</p>
          <p class="text-xs text-gris-medio mt-1">Cuando un cliente solicite tu servicio, lo verás aquí.</p>
        </div>

        <template v-else>
          <!-- Pestañas por situación -->
          <div class="flex flex-nowrap sm:flex-wrap gap-2 overflow-x-auto sm:overflow-visible -mx-1 px-1 pb-1" role="tablist" aria-label="Situación del pedido">
            <button
              v-for="g in GRUPOS_PRESTADOR"
              :key="g.clave"
              type="button"
              role="tab"
              :aria-selected="pestanaPrestador === g.clave"
              :title="g.ayuda"
              @click="pestanaPrestador = g.clave"
              class="shrink-0 inline-flex items-center gap-2 px-4 py-2.5 rounded-full border-2 text-sm font-bold transition-all duration-200 active:scale-95"
              :class="pestanaPrestador === g.clave
                ? 'bg-principal text-white border-principal shadow-md'
                : 'bg-white text-principal border-slate-200 hover:border-principal/40 hover:bg-niebla/60'"
            >
              <span class="w-2 h-2 rounded-full" :class="g.punto"></span>
              {{ g.texto }}
              <span
                class="min-w-5 h-5 px-1.5 rounded-full text-[11px] font-extrabold flex items-center justify-center"
                :class="pestanaPrestador === g.clave ? 'bg-white/20 text-white' : (g.clave === 'atender' && conteosPrestador.atender > 0 ? 'bg-acento text-principal' : 'bg-niebla text-principal')"
              >
                {{ conteosPrestador[g.clave] }}
              </span>
            </button>
            <button
              type="button"
              role="tab"
              :aria-selected="pestanaPrestador === 'todos'"
              @click="pestanaPrestador = 'todos'"
              class="shrink-0 inline-flex items-center gap-2 px-4 py-2.5 rounded-full border-2 text-sm font-bold transition-all duration-200 active:scale-95"
              :class="pestanaPrestador === 'todos'
                ? 'bg-principal text-white border-principal shadow-md'
                : 'bg-white text-principal border-slate-200 hover:border-principal/40 hover:bg-niebla/60'"
            >
              Todos · {{ conteosPrestador.todos }}
            </button>
          </div>

          <!-- Buscar y ordenar -->
          <div class="flex flex-col sm:flex-row gap-3">
            <div class="flex-1">
              <label for="buscar-pedidos" class="sr-only">Buscar pedidos</label>
              <input
                id="buscar-pedidos"
                v-model="busquedaPrestador"
                type="search"
                placeholder="Buscar por cliente, servicio, dirección o número..."
                class="block w-full rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm shadow-sm py-2.5 px-4 placeholder:text-slate-400"
              />
            </div>
            <div class="sm:w-56">
              <label for="orden-pedidos" class="sr-only">Ordenar pedidos</label>
              <select
                id="orden-pedidos"
                v-model="ordenPrestador"
                class="block w-full rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm shadow-sm py-2.5 px-3"
              >
                <option value="recientes">Más recientes primero</option>
                <option value="antiguos">Más antiguos primero</option>
                <option value="programada">Por fecha programada</option>
              </select>
            </div>
          </div>

          <div
            v-if="!pedidosPrestadorFiltrados.length"
            class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-10 px-6 text-center"
          >
            <p class="text-sm font-bold text-principal">No hay pedidos con estos filtros</p>
            <p class="text-xs text-gris-medio mt-1">Cambia de pestaña o borra la búsqueda.</p>
          </div>

          <div v-else class="space-y-8">
            <section v-for="sec in seccionesPrestador" :key="sec.clave" class="space-y-3">
              <h2 v-if="sec.titulo" class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-gris-medio">
                <span class="w-2 h-2 rounded-full" :class="sec.titulo.punto"></span>
                {{ sec.titulo.texto }} · {{ sec.items.length }}
              </h2>

              <article
                v-for="p in sec.items"
                :key="p.id"
                class="bg-white rounded-2xl border-2 border-l-[6px] shadow-md p-4 sm:p-5 space-y-3.5 transition-all duration-300 hover:shadow-xl"
                :class="[grupoPrestador(p) === 'atender' ? 'border-acento' : 'border-slate-200/90', bordeIzquierdo(p.estado)]"
              >
                <!-- Encabezado -->
                <div class="flex items-start gap-3">
                  <AvatarUsuario :nombre="nombreCliente(p)" :url="p.cliente?.foto_url" clase="w-11 h-11 text-sm" />
                  <div class="min-w-0 flex-1">
                    <h3 class="text-base sm:text-lg font-extrabold text-principal tracking-tight truncate">
                      {{ p.servicio?.titulo || ('Servicio #' + p.servicio_id) }}
                    </h3>
                    <p class="text-xs sm:text-sm text-gris-medio mt-0.5">
                      {{ nombreCliente(p) }} · #{{ p.id }}<template v-if="p.created_at"> · {{ hace(p.created_at) }}</template>
                    </p>
                  </div>
                  <div class="shrink-0 flex flex-col items-end gap-1.5">
                    <span class="text-sm font-extrabold text-principal bg-acento/20 border border-acento/50 px-3 py-0.5 rounded-full">
                      ${{ precioDe(p.servicio) }}
                    </span>
                    <span
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wider border"
                      :class="estiloEstado(p.estado).badge"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="estiloEstado(p.estado).punto"></span>
                      {{ etiquetaEstado(p.estado) }}
                    </span>
                  </div>
                </div>

                <!-- Dónde y cuándo -->
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    v-if="p.direccion_servicio"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-principal bg-niebla/70 border border-principal/10 px-3 py-1 rounded-full max-w-full"
                  >
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pin" />
                    </svg>
                    <span class="truncate">{{ p.direccion_servicio }}</span>
                  </span>
                  <span
                    v-if="p.fecha_programada"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-principal bg-niebla/70 border border-principal/10 px-3 py-1 rounded-full"
                  >
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.calendario" />
                    </svg>
                    {{ fecha(p.fecha_programada) }}
                  </span>
                  <span
                    v-if="esperaMucho(p)"
                    class="inline-flex items-center text-xs font-bold text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-full"
                  >
                    Sin responder {{ hace(p.created_at).replace('hace ', '') }}
                  </span>
                </div>

                <!-- Comentarios o descripción del lugar -->
                <div v-if="p.comentarios" class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
                  <p class="text-[11px] font-bold uppercase tracking-wider text-gris-medio mb-1">Comentarios del cliente</p>
                  <p class="text-sm text-grafito whitespace-pre-line line-clamp-3">{{ p.comentarios }}</p>
                </div>

                <!-- Progreso -->
                <div v-if="pasoDe(p) > 0" class="space-y-1.5">
                  <div class="flex gap-1.5">
                    <span v-for="i in 5" :key="i" class="flex-1 h-1.5 rounded-full" :class="claseTramo(pasoDe(p), i - 1)"></span>
                  </div>
                  <p class="text-[11px] font-semibold text-gris-medio">
                    Paso {{ pasoDe(p) }} de 5<template v-if="nombrePaso(p)"> · {{ nombrePaso(p) }}</template>
                  </p>
                </div>

                <!-- Qué está pasando -->
                <template v-for="m in [mensajePrestador(p)]" :key="p.id + '-msg'">
                  <div class="flex items-center gap-3 px-4 py-2.5 rounded-xl border text-sm font-semibold" :class="TONOS[m.tono]">
                    <span class="w-7 h-7 shrink-0 rounded-full flex items-center justify-center" :class="CHIP_TONO[m.tono]">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="ICONO_TONO[m.tono]" />
                      </svg>
                    </span>
                    <span>{{ m.texto }}</span>
                  </div>
                </template>
                <p v-if="p.disputa && disputaAbierta(p.disputa)" class="px-1 text-xs italic text-gris-medio">
                  Motivo del cliente: “{{ p.disputa.motivo }}”
                </p>
                <p v-else-if="p.disputa?.resolucion_notas" class="px-1 text-xs italic text-gris-medio">
                  Mediador: “{{ p.disputa.resolucion_notas }}”
                </p>

                <!-- Acciones: lo que permite el flujo + Detalles + Fotos; Mensajes a la derecha -->
                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                  <button
                    v-if="puede(p, 'aceptado')"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'aceptado')"
                    class="px-6 py-2.5 bg-green-600 hover:bg-green-700 text-white text-sm font-bold rounded-xl shadow-md hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Aceptar
                  </button>
                  <button
                    v-if="puede(p, 'rechazado')"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'rechazado')"
                    class="px-6 py-2.5 bg-white hover:bg-red-50 text-red-600 text-sm font-bold rounded-xl border-2 border-red-200 hover:border-red-300 transition active:scale-95"
                  >
                    Rechazar
                  </button>
                  <button
                    v-if="puede(p, 'en_progreso')"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'en_progreso')"
                    class="px-6 py-2.5 bg-principal hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-md hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Iniciar trabajo
                  </button>
                  <button
                    v-if="puede(p, 'completado')"
                    type="button"
                    @click="cambiarEstadoPedido(p.id, 'completado')"
                    class="px-6 py-2.5 bg-acento hover:bg-yellow-400 text-principal text-sm font-bold rounded-xl shadow-md hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Finalizar trabajo
                  </button>

                  <button
                    type="button"
                    @click="alternarDetalles(p.id)"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border-2 text-[13px] font-bold transition-all duration-200 active:scale-95"
                    :class="detallesAbiertos[p.id]
                      ? 'bg-principal text-white border-principal shadow-md'
                      : 'bg-sky-50 text-principal border-sky-200 hover:bg-sky-100 hover:border-sky-300'"
                    :aria-expanded="!!detallesAbiertos[p.id]"
                    aria-label="Detalles del pedido"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.info" />
                    </svg>
                    Detalles
                  </button>

                  <div v-if="tieneFotos(p)" class="acc-fotos">
                    <EvidenciaPedido :pedido-id="p.id" etiqueta="Fotos" />
                  </div>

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
                  <div v-if="p.fecha_programada">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Fecha programada</dt>
                    <dd class="font-semibold text-principal">{{ fecha(p.fecha_programada) }}</dd>
                  </div>
                  <div>
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Solicitado</dt>
                    <dd class="font-semibold text-principal">{{ fecha(p.created_at) }}</dd>
                  </div>
                  <div v-if="p.comentarios" class="sm:col-span-2">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Comentarios del cliente</dt>
                    <dd class="font-semibold text-principal whitespace-pre-line">{{ p.comentarios }}</dd>
                  </div>
                </dl>
              </article>
            </section>
          </div>
        </template>
      </div>

      <div v-else class="space-y-6">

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
            v-if="!pedidos.length"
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
                  <div v-if="p.moderacion_estado !== 'en_revision'" class="ml-auto acc-chat">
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
                  <div v-if="p.fecha_programada">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Fecha programada</dt>
                    <dd class="font-semibold text-principal">{{ fecha(p.fecha_programada) }}</dd>
                  </div>
                  <div v-if="p.comentarios" class="sm:col-span-2">
                    <dt class="text-[11px] font-bold uppercase tracking-wider text-gris-medio">Tus comentarios</dt>
                    <dd class="font-semibold text-principal whitespace-pre-line">{{ p.comentarios }}</dd>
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