<script setup>
import { ref, computed, nextTick, onMounted, watch } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AvatarUsuario from '@/Components/AvatarUsuario.vue'
import SolicitarServicio from '@/Components/SolicitarServicio.vue'
import { guardarDashboard } from '@/offline/snapshots'

const props = defineProps({
  esPrestador: { type: Boolean, default: false },
  perfil: { type: Object, default: null },
  servicios: { type: Array, default: () => [] },
  categorias: { type: Array, default: () => [] },
  todosLosServicios: { type: Array, default: () => [] },
  notificaciones: { type: Array, default: () => [] },
  // Cliente: tarjetas del panel. Los pedidos completos viven en la pestaña Pedidos.
  pedidosPorAtender: { type: Array, default: () => [] },
  pedidosEnCurso: { type: Array, default: () => [] },
  serviciosContratados: { type: Array, default: () => [] },
  // { porAtender, activos, completados }: el detalle vive en la pestaña Pedidos.
  resumenPedidos: { type: Object, default: () => ({ porAtender: 0, activos: 0, completados: 0 }) },
})

const page = usePage()

// --- Datos disponibles sin conexión (IndexedDB): catálogo y categorías ---
const guardarCopiaLocal = () => {
  if (!navigator.onLine) return
  guardarDashboard({ todosLosServicios: props.todosLosServicios, categorias: props.categorias })
}
onMounted(guardarCopiaLocal)
watch(() => props.todosLosServicios, guardarCopiaLocal)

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
  alerta: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
  flecha: 'M13 7l5 5m0 0l-5 5m5-5H6',
  info: 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
  cuadros: 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10 0a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
  lista: 'M4 6h16M4 12h16M4 18h16',
}

/* ---------- Clases reutilizables ---------- */
const claseInput =
  'block w-full rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm shadow-sm py-2 px-3 placeholder:text-slate-400'
const claseLabel = 'block text-principal font-bold text-xs uppercase tracking-wider mb-1.5'

/* ---------- Ayudas visuales ---------- */
const precioDe = (servicio) => servicio?.precio_base ?? '0.00'

const nombreUsuario = computed(() => {
  const u = page.props.auth?.user
  return (u?.nombre || u?.name || 'Usuario').split(' ')[0]
})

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

const serviciosActivos = computed(() => props.servicios.filter((s) => s.activo).length)

/* ---------- INICIO DEL CLIENTE ---------- */
const servicioASolicitar = ref(null)

const clienteNuevo = computed(() => props.resumenPedidos.activos === 0 && props.resumenPedidos.completados === 0)

const saludoCliente = computed(() => {
  if (props.resumenPedidos.porAtender > 0) return 'Esto es lo que necesita tu atención hoy.'
  if (clienteNuevo.value) return 'Pide tu primer servicio en un momento.'
  return '¿Qué servicio necesitas hoy?'
})

const nombreDe = (usuario, porDefecto) => usuario?.nombre || usuario?.name || porDefecto

// Servicio del catálogo (para "Pedir de nuevo")
const nombrePrestador = (s) =>
  s?.perfil_prestador?.user?.nombre || s?.perfilPrestador?.user?.nombre || 'Prestador verificado'
const fotoPrestador = (s) => s?.perfil_prestador?.user?.foto_url || s?.perfilPrestador?.user?.foto_url || null

// Pedido (para las tarjetas)
const usuarioPrestador = (p) => p.servicio?.perfilPrestador?.user ?? p.servicio?.perfil_prestador?.user ?? null
const nombrePrestadorCompleto = (p) => nombreDe(usuarioPrestador(p), 'Prestador verificado')
const nombrePrestadorCorto = (p) => {
  const n = nombreDe(usuarioPrestador(p), '')
  return n ? n.split(' ')[0] : 'El prestador'
}

const iniciales = (texto) => {
  const partes = String(texto || '?').trim().split(/\s+/)
  return ((partes[0]?.[0] || '') + (partes[1]?.[0] || '')).toUpperCase() || '?'
}

const fecha = (valor) => {
  if (!valor) return ''
  return new Date(valor).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' })
}

// Barra de progreso de 5 tramos (la misma de la pestaña Pedidos).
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

const TONOS = {
  atencion: 'bg-amber-50 text-amber-800 border-amber-200',
  neutro: 'bg-niebla text-principal border-principal/10',
  disputa: 'bg-orange-50 text-orange-800 border-orange-200',
}
const ICONO_TONO = {
  atencion: iconos.alerta,
  neutro: iconos.info,
  disputa: iconos.alerta,
}
const CHIP_TONO = {
  atencion: 'bg-amber-100 text-amber-600',
  neutro: 'bg-white text-principal',
  disputa: 'bg-orange-100 text-orange-600',
}

// Mensaje claro de lo que está pasando con el pedido.
const mensajeDe = (p) => {
  const quien = nombrePrestadorCorto(p)
  if (p.moderacion_estado === 'en_revision') {
    return { texto: 'Tu solicitud está en revisión de seguridad. Se enviará al prestador en cuanto se apruebe.', tono: 'atencion' }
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
    case 'en_disputa':
      return { texto: 'Tu disputa está abierta. Un mediador la revisará y el pago sigue retenido hasta que decida.', tono: 'disputa' }
    case 'completado':
      return { texto: `${quien} terminó el trabajo. Confírmalo si todo quedó bien.`, tono: 'atencion' }
    default:
      return { texto: String(p.estado || '').replace('_', ' '), tono: 'neutro' }
  }
}

// Bloques del panel: lo que le toca al cliente y lo que está en marcha.
const bloquesPedidos = computed(() => [
  { clave: 'atencion', titulo: 'Te toca a ti', pedidos: props.pedidosPorAtender, total: props.resumenPedidos.porAtender },
  { clave: 'curso', titulo: 'En curso', pedidos: props.pedidosEnCurso, total: props.pedidosEnCurso.length },
])

// Servicios que ya contrató y que siguen disponibles en el catálogo.
const recontratar = computed(() =>
  props.serviciosContratados
    .map((id) => props.todosLosServicios.find((s) => s.id === id))
    .filter(Boolean)
)

// Pago del pedido: con la pasarela real el servidor responde con una redirección a Mercado Pago.
const pagarPedido = (pedidoId) => {
  router.post(route('pedidos.pagar', pedidoId), {}, { preserveScroll: true })
}

const confirmarPedido = (pedidoId) => {
  router.patch(route('pedidos.updateEstado', pedidoId), { estado: 'confirmado' }, { preserveScroll: true })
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

        <!-- Resumen de pedidos: el detalle está en la pestaña Pedidos -->
        <Link
          :href="route('pedidos.index')"
          class="flex items-center gap-4 p-5 bg-white rounded-2xl border-2 shadow-md transition-all duration-200 hover:-translate-y-0.5 hover:shadow-xl"
          :class="resumenPedidos.porAtender > 0 ? 'border-acento' : 'border-slate-200/90'"
        >
          <div class="w-12 h-12 shrink-0 rounded-2xl bg-niebla text-principal flex items-center justify-center">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
            </svg>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-base font-extrabold text-principal">
              <template v-if="resumenPedidos.porAtender > 0">
                {{ resumenPedidos.porAtender }} {{ resumenPedidos.porAtender === 1 ? 'pedido por atender' : 'pedidos por atender' }}
              </template>
              <template v-else>No tienes pedidos por atender</template>
            </p>
            <p class="text-xs text-gris-medio mt-0.5">
              {{ resumenPedidos.activos }} en curso · {{ resumenPedidos.completados }} terminados de trabajar
            </p>
          </div>
          <span class="shrink-0 inline-flex items-center gap-1.5 text-sm font-bold text-principal">
            Ver pedidos
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.flecha" />
            </svg>
          </span>
        </Link>

        <section class="space-y-5">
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
              <label for="srv-titulo" :class="claseLabel">Nombre del servicio</label>
              <input
                id="srv-titulo"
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
                <label for="srv-categoria" :class="claseLabel">Categoría</label>
                <select id="srv-categoria" v-model="formServicio.categoria_id" required :class="claseInput">
                  <option value="" disabled>Selecciona una categoría</option>
                  <option v-for="c in categorias" :key="c.id" :value="c.id">{{ c.nombre }}</option>
                </select>
                <span v-if="formServicio.errors.categoria_id" class="block mt-1 text-xs font-semibold text-red-600">{{ formServicio.errors.categoria_id }}</span>
              </div>

              <div>
                <label for="srv-precio" :class="claseLabel">Precio estimado ($)</label>
                <input
                  id="srv-precio"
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
              <label for="srv-descripcion" :class="claseLabel">Descripción detallada</label>
              <textarea
                id="srv-descripcion"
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
           VISTA PARA EL CLIENTE: panel personal
           ===================================================== -->
      <div v-else class="space-y-7">

        <!-- Banner -->
        <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-principal via-principal to-[#1d4a8a] px-6 py-6 sm:px-8 sm:py-7 shadow-xl shadow-principal/20">
          <div class="absolute -top-16 -right-16 w-64 h-64 rounded-full bg-acento/20 blur-2xl"></div>
          <div class="absolute -bottom-24 left-1/3 w-72 h-72 rounded-full bg-white/5"></div>

          <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-1">
              <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight leading-tight">
                Hola, <span class="text-acento">{{ nombreUsuario }}</span>
              </h1>
              <p class="text-sm text-niebla/80">{{ saludoCliente }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
              <div class="bg-white/10 border border-white/15 rounded-2xl px-5 py-2.5 text-center min-w-24">
                <p class="text-2xl font-extrabold text-acento leading-none">{{ resumenPedidos.activos }}</p>
                <p class="text-[11px] text-niebla/80 mt-1 font-semibold">Pedidos activos</p>
              </div>
              <div class="bg-white/10 border border-white/15 rounded-2xl px-5 py-2.5 text-center min-w-24">
                <p class="text-2xl font-extrabold text-acento leading-none">{{ resumenPedidos.completados }}</p>
                <p class="text-[11px] text-niebla/80 mt-1 font-semibold">Completados</p>
              </div>

              <Link
                :href="route('servicios.index')"
                class="inline-flex items-center gap-2 px-5 py-3 bg-acento text-principal text-sm font-bold rounded-xl shadow-md hover:bg-yellow-400 hover:-translate-y-0.5 hover:shadow-lg transition-all duration-200 active:scale-95"
              >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.buscar" />
                </svg>
                Explorar en la zona
              </Link>
            </div>
          </div>
        </section>

        <!-- Te toca a ti / En curso -->
        <template v-for="b in bloquesPedidos" :key="b.clave">
          <section v-if="b.pedidos.length || b.clave === 'curso'" class="space-y-3">
            <div class="flex items-center gap-2.5">
              <h2 class="text-lg font-extrabold text-principal tracking-tight">{{ b.titulo }}</h2>
              <span
                v-if="b.clave === 'atencion'"
                class="min-w-6 h-6 px-2 rounded-full bg-acento text-principal text-xs font-extrabold flex items-center justify-center"
              >
                {{ b.total }}
              </span>
              <Link
                v-if="b.pedidos.length && (b.clave === 'atencion' || !pedidosPorAtender.length)"
                :href="route('pedidos.index')"
                class="ml-auto text-xs font-bold text-principal hover:underline"
              >
                Ver todos mis pedidos
              </Link>
            </div>

            <div v-if="b.pedidos.length" class="grid grid-cols-1 lg:grid-cols-2 gap-4">
              <article
                v-for="p in b.pedidos"
                :key="p.id"
                class="bg-white rounded-2xl border-2 border-l-[6px] shadow-md p-4 sm:p-5 space-y-3.5 transition-all duration-300 hover:shadow-xl hover:-translate-y-0.5"
                :class="b.clave === 'atencion' ? 'border-acento border-l-acento' : 'border-slate-200/90 border-l-[#1d4a8a]'"
              >
                <!-- Encabezado -->
                <div class="flex items-center gap-3">
                  <div class="w-11 h-11 shrink-0 rounded-xl bg-gradient-to-br from-principal to-[#1d4a8a] text-white font-extrabold text-sm flex items-center justify-center shadow-sm ring-4 ring-niebla">
                    {{ iniciales(nombrePrestadorCompleto(p)) }}
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-base font-extrabold text-principal tracking-tight truncate">
                      {{ p.servicio?.titulo || ('Pedido #' + p.id) }}
                    </h3>
                    <p class="text-xs text-gris-medio mt-0.5">
                      Con {{ nombrePrestadorCompleto(p) }}<template v-if="p.created_at"> · {{ fecha(p.created_at) }}</template>
                    </p>
                  </div>
                </div>

                <!-- Progreso -->
                <div v-if="pasoDe(p) > 0" class="space-y-1.5">
                  <div class="flex gap-1.5">
                    <span v-for="i in 5" :key="i" class="flex-1 h-2 rounded-full" :class="claseTramo(pasoDe(p), i - 1)"></span>
                  </div>
                  <p class="text-[11px] font-semibold text-gris-medio">
                    Paso {{ pasoDe(p) }} de 5<template v-if="nombrePaso(p)"> · {{ nombrePaso(p) }}</template>
                  </p>
                </div>

                <!-- Qué está pasando -->
                <template v-for="m in [mensajeDe(p)]" :key="p.id + '-msg'">
                  <div class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl border text-sm font-semibold" :class="TONOS[m.tono]">
                    <span class="w-7 h-7 shrink-0 rounded-full flex items-center justify-center" :class="CHIP_TONO[m.tono]">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="ICONO_TONO[m.tono]" />
                      </svg>
                    </span>
                    <span>{{ m.texto }}</span>
                  </div>
                </template>

                <!-- Acciones -->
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
                    @click="confirmarPedido(p.id)"
                    class="px-5 py-2.5 bg-acento text-principal text-sm font-bold rounded-xl shadow-md hover:bg-yellow-400 hover:-translate-y-0.5 transition-all duration-200 active:scale-95"
                  >
                    Confirmar trabajo
                  </button>
                  <Link
                    :href="route('pedidos.index')"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border-2 text-[13px] font-bold bg-sky-50 text-principal border-sky-200 hover:bg-sky-100 hover:border-sky-300 transition-all duration-200 active:scale-95"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.info" />
                    </svg>
                    Ver detalles
                  </Link>
                </div>
              </article>
            </div>

            <!-- Nada en curso -->
            <div v-else class="bg-white rounded-2xl border-2 border-dashed border-slate-300 py-9 px-6 flex flex-col items-center text-center">
              <div class="w-12 h-12 rounded-2xl bg-niebla text-principal flex items-center justify-center mb-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
                </svg>
              </div>
              <p class="text-sm font-bold text-principal">No tienes pedidos en curso</p>
              <p class="text-xs text-gris-medio mt-1 mb-4">Cuando pidas un servicio, aquí verás cómo avanza.</p>
              <Link
                :href="route('servicios.index')"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-principal hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
              >
                Explorar servicios
              </Link>
            </div>
          </section>
        </template>

        <!-- Volver a contratar -->
        <section v-if="recontratar.length" class="space-y-3">
          <h2 class="text-lg font-extrabold text-principal tracking-tight">Volver a contratar</h2>

          <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <div
              v-for="s in recontratar"
              :key="s.id"
              class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-sm px-4 py-3 flex items-center gap-3"
            >
              <AvatarUsuario :nombre="nombrePrestador(s)" :url="fotoPrestador(s)" clase="w-10 h-10 text-xs" />
              <div class="min-w-0 flex-1">
                <p class="text-sm font-extrabold text-principal truncate">{{ s.titulo }}</p>
                <p class="text-xs text-gris-medio truncate">Con {{ nombrePrestador(s) }}</p>
              </div>
              <span class="shrink-0 text-xs font-extrabold text-principal bg-acento/20 border border-acento/50 px-2.5 py-0.5 rounded-full">
                ${{ precioDe(s) }}
              </span>
              <button
                type="button"
                @click="servicioASolicitar = s"
                class="shrink-0 px-3.5 py-2 text-xs font-bold rounded-xl border-2 bg-sky-50 text-principal border-sky-200 hover:bg-sky-100 hover:border-sky-300 transition-all duration-200 active:scale-95"
              >
                Pedir de nuevo
              </button>
            </div>
          </div>
        </section>

        <!-- Cómo funciona (cliente nuevo) -->
        <section v-else-if="clienteNuevo" class="space-y-3">
          <h2 class="text-lg font-extrabold text-principal tracking-tight">Cómo funciona</h2>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-sm p-4">
              <span class="w-7 h-7 rounded-full bg-principal text-acento text-sm font-extrabold flex items-center justify-center">1</span>
              <p class="text-sm font-extrabold text-principal mt-2">Elige un servicio</p>
              <p class="text-xs text-gris-medio mt-0.5">Busca por categoría o cerca de ti.</p>
            </div>
            <div class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-sm p-4">
              <span class="w-7 h-7 rounded-full bg-principal text-acento text-sm font-extrabold flex items-center justify-center">2</span>
              <p class="text-sm font-extrabold text-principal mt-2">Solicítalo</p>
              <p class="text-xs text-gris-medio mt-0.5">Indica dónde y cuándo lo necesitas.</p>
            </div>
            <div class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-sm p-4">
              <span class="w-7 h-7 rounded-full bg-principal text-acento text-sm font-extrabold flex items-center justify-center">3</span>
              <p class="text-sm font-extrabold text-principal mt-2">Paga y confirma</p>
              <p class="text-xs text-gris-medio mt-0.5">El pago queda retenido hasta que apruebes.</p>
            </div>
          </div>
        </section>
      </div>

      <!-- Ventana para solicitar el servicio elegido -->
      <SolicitarServicio :servicio="servicioASolicitar" @cerrar="servicioASolicitar = null" />
    </div>
  </AuthenticatedLayout>
</template>