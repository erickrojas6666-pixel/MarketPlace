<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import axios from 'axios'
import { accionesPendientes, alSincronizar, encolar, mostrarAviso } from '@/offline/sync'
import { chatAbierto, noLeidos, quitarNoLeidos, refrescarNoLeidos } from '@/composables/useChat'

/**
 * Chat de un pedido (RF-22). Solo texto, solo cliente y prestador.
 *
 * - Recibir: por Web Push. Cada mensaje nuevo dispara un push; el Service Worker avisa a esta
 *   ventana y aquí se pide solo "lo posterior al último id". No se consulta al servidor cada pocos
 *   segundos. Como red de seguridad (push caído, sin permiso o sin soporte) se consulta con poca
 *   frecuencia: cada 60 s con push y entre 8 y 30 s sin él (más espaciado si la charla está quieta).
 *   Oculta o sin red, se pausa y se retoma al volver.
 * - Enviar: si hay red va directo; si no (o si la respuesta se pierde) pasa a la cola offline
 *   con la MISMA Idempotency-Key, así el servidor nunca duplica el mensaje (PWA-06).
 * - Privacidad: los mensajes no se guardan en el dispositivo. Solo la cola de envío, que se
 *   borra al cerrar sesión (ver offline/sync.js).
 *
 * Diseño: en computadora es un panel fijo a la derecha (la página se recorre a la izquierda);
 * en celular ocupa toda la pantalla. Solo cambió el aspecto, no la lógica.
 */
const props = defineProps({
  pedidoId: { type: Number, required: true },
  contraparte: { type: String, default: '' },
  abrirInicial: { type: Boolean, default: false },
})

const TIPO_COLA = 'chat.mensaje'
const RED_DE_SEGURIDAD_MS = 60000 // con push: solo por si un aviso no llega
const SIN_PUSH_MIN_MS = 8000 // sin push: arranca aquí…
const SIN_PUSH_MAX_MS = 30000 // …y se espacia hasta aquí si no hay mensajes nuevos

const abierto = ref(false)
const cargado = ref(false)
const cargando = ref(false)
const error = ref('')
const mensajes = ref([])
const leidosHasta = ref(null)
const puedeEscribir = ref(true)
const pushActivo = ref(false) // el servidor puede enviar push Y este dispositivo está suscrito
const maximo = ref(1000)
const texto = ref('')
const enviando = ref([]) // { uuid, contenido }: en camino ahora mismo
const enCola = ref([]) // acciones de la cola offline de ESTE pedido
const sinRed = ref(typeof navigator !== 'undefined' ? !navigator.onLine : false)
const lista = ref(null)
const campo = ref(null)

// --- Solo diseño ---
const emojisAbiertos = ref(false)
const avion = ref(false) // anima el avión al enviar
const lejos = ref(false) // el usuario subió: se muestra la flecha para bajar
const animados = reactive(new Set()) // ids de mensajes recibidos que entran con animación

const EMOJIS = [
  '😀', '😄', '😁', '😂', '🤣', '😊', '😍', '😘',
  '😉', '😎', '🤔', '😅', '😢', '😭', '😮', '😡',
  '👍', '👎', '👌', '🙏', '👏', '🙌', '🤝', '💪',
  '🔧', '🔨', '💡', '⚡', '🚿', '🔑', '🏠', '🛠️',
  '📍', '📷', '⏰', '📅', '✅', '❌', '❤️', '🎉',
]

const I = {
  atras: 'M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18',
  cerrar: 'M6 18L18 6M6 6l12 12',
  avion: 'M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5',
  carita:
    'M15.182 15.182a4.5 4.5 0 01-6.364 0M21 12a9 9 0 11-18 0 9 9 0 0118 0zM9.75 9.75c0 .414-.168.75-.375.75S9 10.164 9 9.75 9.168 9 9.375 9s.375.336.375.75zm-.375 0h.008v.015h-.008V9.75zm5.625 0c0 .414-.168.75-.375.75s-.375-.336-.375-.75.168-.75.375-.75.375.336.375.75zm-.375 0h.008v.015h-.008V9.75z',
  check: 'M4.5 12.75l6 6 9-13.5',
  dobleCheck: 'M1.5 12.5l4.5 4.5L15 7M8.5 14.5l2.5 2.5L21.5 7',
  reloj: 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
  abajo: 'M19.5 8.25l-7.5 7.5-7.5-7.5',
  mensaje: 'M8 10h8M8 14h5m-9 6l2.6-3H18a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v14z',
}

const sinLeer = computed(() => noLeidos[props.pedidoId] ?? 0)
const ultimoId = computed(() => (mensajes.value.length ? mensajes.value[mensajes.value.length - 1].id : 0))
const restantes = computed(() => maximo.value - texto.value.length)

const inicialesContraparte = computed(() => {
  const partes = String(props.contraparte || '?').trim().split(/\s+/)
  return ((partes[0]?.[0] || '') + (partes[1]?.[0] || '')).toUpperCase() || '?'
})

/** Mensajes que aún no confirmó el servidor, en el orden en que se escribieron. */
const pendientes = computed(() => [
  ...enCola.value.map((a) => ({ clave: a.uuid, contenido: a.datos?.contenido ?? '', enCola: true })),
  ...enviando.value.map((e) => ({ clave: e.uuid, contenido: e.contenido, enCola: false })),
])

// Aviso suave (no bloquea): evitar pasar teléfonos o correos antes de tiempo.
const pareceContacto = computed(() => /(\+?\d[\d\s().-]{7,}\d)|([\w.+-]+@[\w-]+\.[\w.-]+)/.test(texto.value))

const hora = (iso) => {
  if (!iso) return ''
  return new Date(iso).toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' })
}

const etiquetaDia = (iso) => {
  const f = new Date(iso)
  const hoy = new Date()
  const ayer = new Date()
  ayer.setDate(hoy.getDate() - 1)
  if (f.toDateString() === hoy.toDateString()) return 'Hoy'
  if (f.toDateString() === ayer.toDateString()) return 'Ayer'
  return f.toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' })
}

/** Mensajes con un separador de día (Hoy, Ayer, fecha) cada vez que cambia el día. */
const conversacion = computed(() => {
  const salida = []
  let ultimo = ''
  for (const m of mensajes.value) {
    const dia = m.created_at ? new Date(m.created_at).toDateString() : ''
    if (dia && dia !== ultimo) {
      salida.push({ tipo: 'dia', clave: 'd-' + dia, texto: etiquetaDia(m.created_at) })
      ultimo = dia
    }
    salida.push({ tipo: 'msg', clave: 'm-' + m.id, m })
  }
  return salida
})

const visto = (m) => m.mio && (m.leido || (leidosHasta.value !== null && m.id <= leidosHasta.value))

// --- Scroll ----------------------------------------------------------------------

const estaAlFinal = () => {
  const el = lista.value
  return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 80
}

const irAlFinal = async () => {
  await nextTick()
  if (lista.value) lista.value.scrollTop = lista.value.scrollHeight
}

const alDesplazar = () => {
  lejos.value = !estaAlFinal()
}

const bajar = () => {
  lista.value?.scrollTo({ top: lista.value.scrollHeight, behavior: 'smooth' })
}

// --- Escribir (solo diseño) ---------------------------------------------------------

const ajustarAltura = () => {
  const el = campo.value
  if (!el) return
  el.style.height = 'auto'
  el.style.height = Math.min(el.scrollHeight, 96) + 'px'
}

watch(texto, () => nextTick(ajustarAltura))

const insertarEmoji = (emoji) => {
  if (texto.value.length + emoji.length > maximo.value) return
  const el = campo.value
  if (el && typeof el.selectionStart === 'number') {
    const ini = el.selectionStart
    const fin = el.selectionEnd
    texto.value = texto.value.slice(0, ini) + emoji + texto.value.slice(fin)
    nextTick(() => {
      el.selectionStart = el.selectionEnd = ini + emoji.length
    })
  } else {
    texto.value += emoji
  }
}

let temporizadorVuelo = null
const volar = () => {
  avion.value = true
  clearTimeout(temporizadorVuelo)
  temporizadorVuelo = setTimeout(() => (avion.value = false), 450)
}

// --- Página: en computadora se recorre para dejar sitio al panel -------------------------

const marcarPagina = (abre) => {
  const cuenta = Math.max(0, Number(document.body.dataset.cpAbiertos || 0) + (abre ? 1 : -1))
  document.body.dataset.cpAbiertos = String(cuenta)
  document.body.classList.toggle('cp-abierto', cuenta > 0)
}

watch(abierto, marcarPagina)

// Si se abre el chat de otro pedido, este se cierra: solo hay un panel a la vez.
watch(chatAbierto, (id) => {
  if (abierto.value && id != null && id !== props.pedidoId) cerrar()
})

const alTeclear = (e) => {
  if (e.key !== 'Escape' || !abierto.value) return
  if (emojisAbiertos.value) {
    emojisAbiertos.value = false
    return
  }
  cerrar()
}

// --- Carga y consultas ---------------------------------------------------------------

const agregar = (nuevos) => {
  const ya = new Set(mensajes.value.map((m) => m.id))
  const reales = nuevos.filter((m) => !ya.has(m.id))
  if (!reales.length) return false
  if (cargado.value) reales.forEach((m) => { if (!m.mio) animados.add(m.id) })
  mensajes.value = [...mensajes.value, ...reales]
  return true
}

const marcarLeidos = async () => {
  try {
    await axios.post(route('mensajes.leidos', props.pedidoId), {}, { timeout: 8000 })
    quitarNoLeidos(props.pedidoId)
  } catch {
    /* se reintenta cuando llegue el siguiente mensaje */
  }
}

/** ¿Este dispositivo tiene permiso y una suscripción push vigente? */
const dispositivoConPush = async () => {
  try {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || Notification.permission !== 'granted') {
      return false
    }
    const registro = await navigator.serviceWorker.ready
    return !!(await registro.pushManager.getSubscription())
  } catch {
    return false
  }
}

const cargar = async () => {
  const params = cargado.value ? { despues: ultimoId.value } : {}
  const { data } = await axios.get(route('mensajes.index', props.pedidoId), { params, timeout: 10000 })
  const alFinal = estaAlFinal()

  puedeEscribir.value = data.puede_escribir
  maximo.value = data.maximo
  leidosHasta.value = data.leidos_hasta
  pushActivo.value = data.push && (await dispositivoConPush())

  let hayNuevos
  if (!cargado.value) {
    mensajes.value = data.mensajes
    cargado.value = true
    hayNuevos = true
  } else {
    hayNuevos = agregar(data.mensajes)
  }

  if (hayNuevos && alFinal) irAlFinal()
  if (data.mensajes.some((m) => !m.mio && !m.leido)) marcarLeidos()

  return data.mensajes.length > 0
}

let temporizador = null
let aviso = null
let activo = false
let fallos = 0
let quietos = 0 // consultas seguidas sin mensajes nuevos
let montado = true

const espera = () => {
  // Si falla la red o el servidor: retroceso 8, 16, 32, 60 s.
  if (fallos > 0) return Math.min(60000, SIN_PUSH_MIN_MS * 2 ** Math.min(fallos, 3))
  if (pushActivo.value) return RED_DE_SEGURIDAD_MS
  return Math.min(SIN_PUSH_MAX_MS, SIN_PUSH_MIN_MS + quietos * 4000)
}

const programar = () => {
  clearTimeout(temporizador)
  if (activo) temporizador = setTimeout(sondear, espera())
}

async function sondear() {
  if (!activo) return

  // Pestaña oculta o sin red: no se gasta batería ni datos; se retoma al volver.
  if (document.visibilityState === 'hidden' || !navigator.onLine) {
    programar()
    return
  }

  try {
    const hubo = await cargar()
    quietos = hubo ? 0 : quietos + 1
    fallos = 0
    error.value = ''
  } catch (e) {
    fallos += 1
    if (e.response?.status === 404 || e.response?.status === 403) detener() // ya no es parte del pedido
  }

  programar()
}

const alVolverAVer = () => {
  if (activo && document.visibilityState === 'visible') {
    clearTimeout(temporizador)
    sondear()
  }
}

// El Service Worker avisa de un mensaje nuevo (llegó un push): se consulta ahora mismo.
const alAvisoDelSW = (evento) => {
  const datos = evento.data
  if (datos?.tipo !== 'chat:nuevo' || datos.pedidoId !== props.pedidoId || !activo) return

  fallos = 0
  quietos = 0
  clearTimeout(aviso)
  aviso = setTimeout(() => {
    clearTimeout(temporizador)
    sondear()
  }, 250) // varios avisos seguidos se agrupan en una consulta
}

const cambioDeRed = () => {
  sinRed.value = !navigator.onLine
  if (!sinRed.value) alVolverAVer()
}

function detener() {
  activo = false
  clearTimeout(temporizador)
  clearTimeout(aviso)
  document.removeEventListener('visibilitychange', alVolverAVer)
  if (chatAbierto.value === props.pedidoId) chatAbierto.value = null
}

const cargarPendientes = async () => {
  const url = route('mensajes.store', props.pedidoId)
  enCola.value = (await accionesPendientes(TIPO_COLA)).filter((a) => a.url === url)
}

// --- Abrir y cerrar ---------------------------------------------------------------

const abrir = async () => {
  abierto.value = true
  error.value = ''
  cargado.value = false
  mensajes.value = []
  cargando.value = true
  emojisAbiertos.value = false
  lejos.value = false
  animados.clear()

  await cargarPendientes()

  try {
    await cargar()
    await irAlFinal()
  } catch (e) {
    error.value = e.response
      ? 'No pudimos cargar la conversación.'
      : 'Sin conexión: no podemos mostrar la conversación, pero lo que escribas se enviará al volver la red.'
  } finally {
    cargando.value = false
  }

  // En computadora el cursor queda listo para escribir; en celular no, para no abrir el teclado solo.
  await nextTick()
  if (window.matchMedia('(min-width: 1024px)').matches) campo.value?.focus()

  fallos = 0
  quietos = 0
  activo = true
  chatAbierto.value = props.pedidoId
  document.addEventListener('visibilitychange', alVolverAVer)
  programar()
}

const cerrar = () => {
  abierto.value = false
  emojisAbiertos.value = false
  detener()
  refrescarNoLeidos()
}

// --- Enviar ---------------------------------------------------------------------

const nuevoUuid = () =>
  typeof crypto !== 'undefined' && crypto.randomUUID
    ? crypto.randomUUID()
    : `${Date.now()}-${Math.random().toString(16).slice(2)}-${Math.random().toString(16).slice(2)}`

const dejarEnCola = async (uuid, url, contenido) => {
  const guardado = await encolar({
    tipo: TIPO_COLA,
    url,
    metodo: 'post',
    datos: { contenido },
    descripcion: 'Mensaje del chat',
    uuid,
  })

  if (!guardado) {
    texto.value = texto.value || contenido
    error.value = 'No pudimos guardar tu mensaje. Inicia sesión de nuevo e inténtalo otra vez.'
    return
  }

  await cargarPendientes()
  mostrarAviso('info', 'Sin conexión: tu mensaje se enviará cuando vuelva la red.')
  irAlFinal()
}

const enviar = async () => {
  const contenido = texto.value.trim()
  if (!contenido || contenido.length > maximo.value || !puedeEscribir.value) return

  volar()
  emojisAbiertos.value = false
  texto.value = ''
  error.value = ''

  const uuid = nuevoUuid()
  const url = route('mensajes.store', props.pedidoId)

  if (!navigator.onLine) {
    await dejarEnCola(uuid, url, contenido)
    return
  }

  enviando.value.push({ uuid, contenido })
  irAlFinal()

  try {
    const { data } = await axios.post(url, { contenido }, {
      timeout: 10000,
      headers: { 'Idempotency-Key': uuid, Accept: 'application/json' },
    })
    agregar([data.mensaje])
  } catch (e) {
    if (!e.response) {
      // Sin red, o la respuesta se perdió: se reintenta con la misma clave y no se duplica.
      await dejarEnCola(uuid, url, contenido)
    } else {
      if (!texto.value) texto.value = contenido // no se pierde lo escrito
      error.value = e.response.data?.errors?.contenido?.[0] || e.response.data?.message || 'No pudimos enviar el mensaje.'
      if (e.response.status === 403) puedeEscribir.value = false
    }
  } finally {
    enviando.value = enviando.value.filter((m) => m.uuid !== uuid)
    irAlFinal()
  }
}

// --- Ciclo de vida ----------------------------------------------------------------

onMounted(() => {
  window.addEventListener('online', cambioDeRed)
  window.addEventListener('offline', cambioDeRed)
  window.addEventListener('keydown', alTeclear)
  navigator.serviceWorker?.addEventListener('message', alAvisoDelSW)

  // Cuando la cola envía algo, se actualiza la conversación (si está abierta) y los pendientes.
  alSincronizar(async () => {
    if (!montado) return
    await cargarPendientes()
    if (activo) sondear()
  })

  cargarPendientes()
  if (props.abrirInicial) abrir()
})

onBeforeUnmount(() => {
  montado = false
  detener()
  clearTimeout(temporizadorVuelo)
  if (abierto.value) marcarPagina(false)
  window.removeEventListener('online', cambioDeRed)
  window.removeEventListener('offline', cambioDeRed)
  window.removeEventListener('keydown', alTeclear)
  navigator.serviceWorker?.removeEventListener('message', alAvisoDelSW)
})
</script>

<template>
  <button
    type="button"
    @click="abrir"
    class="relative inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border-2 border-principal/20 bg-white text-principal hover:bg-niebla transition active:scale-95"
    :aria-label="sinLeer > 0 ? `Mensajes del pedido ${pedidoId}, ${sinLeer} sin leer` : `Mensajes del pedido ${pedidoId}`"
  >
    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" :d="I.mensaje" />
    </svg>
    Mensajes
    <span
      v-if="sinLeer > 0"
      class="min-w-[1.25rem] h-5 px-1.5 rounded-full bg-red-600 text-white text-[10px] font-extrabold flex items-center justify-center"
    >
      {{ sinLeer > 99 ? '99+' : sinLeer }}
    </span>
  </button>

  <Teleport to="body">
    <Transition
      enter-active-class="transition-transform duration-300 ease-out"
      enter-from-class="translate-x-full"
      enter-to-class="translate-x-0"
      leave-active-class="transition-transform duration-200 ease-in"
      leave-from-class="translate-x-0"
      leave-to-class="translate-x-full"
    >
      <section
        v-if="abierto"
        class="fixed inset-0 lg:left-auto lg:w-[400px] z-[60] flex flex-col bg-white lg:border-l-2 lg:border-slate-200 lg:shadow-2xl"
        role="complementary"
        :aria-label="`Conversación del pedido ${pedidoId}`"
      >
        <!-- Encabezado -->
        <header
          class="flex items-center gap-3 px-3 pb-3 bg-principal text-white shrink-0"
          style="padding-top: max(0.75rem, env(safe-area-inset-top))"
        >
          <button
            type="button"
            @click="cerrar"
            class="lg:hidden p-1.5 -ml-1 rounded-full hover:bg-white/10 active:scale-90 transition"
            aria-label="Volver a mis pedidos"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="I.atras" />
            </svg>
          </button>

          <div class="w-10 h-10 shrink-0 rounded-full bg-acento text-principal font-extrabold text-sm flex items-center justify-center">
            {{ inicialesContraparte }}
          </div>

          <div class="min-w-0 flex-1">
            <h2 class="text-sm font-extrabold truncate leading-tight">{{ contraparte || 'Conversación' }}</h2>
            <p class="text-[11px] text-white/70">Pedido #{{ pedidoId }}</p>
          </div>

          <button
            type="button"
            @click="cerrar"
            class="hidden lg:flex p-2 rounded-full hover:bg-white/10 active:scale-90 transition"
            aria-label="Cerrar conversación"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" :d="I.cerrar" />
            </svg>
          </button>
        </header>

        <p v-if="sinRed" class="px-4 py-2 text-xs font-semibold bg-amber-50 text-amber-900 border-b border-amber-200 shrink-0" role="status">
          Sin conexión. Lo que escribas se enviará cuando vuelva la red.
        </p>
        <p v-else-if="cargado && !pushActivo" class="px-4 py-1.5 text-[11px] text-gris-medio bg-white border-b border-slate-200 shrink-0">
          Los mensajes nuevos pueden tardar unos segundos. Activa las notificaciones para recibirlos al instante.
        </p>

        <!-- Mensajes -->
        <div class="relative flex-1 min-h-0 flex flex-col bg-niebla/60">
          <div
            ref="lista"
            @scroll.passive="alDesplazar"
            class="flex-1 overflow-y-auto px-3 py-3 space-y-1.5"
            role="log"
            aria-live="polite"
            aria-label="Mensajes"
          >
            <p v-if="cargando" class="text-center text-xs text-gris-medio py-6">Cargando conversación…</p>

            <p v-else-if="!mensajes.length && !pendientes.length && !error" class="text-center text-xs text-gris-medio py-10 px-6">
              Todavía no hay mensajes. Escribe el primero para coordinar el servicio.
            </p>

            <template v-for="it in conversacion" :key="it.clave">
              <div v-if="it.tipo === 'dia'" class="flex justify-center py-1.5">
                <span class="text-[11px] font-semibold text-gris-medio bg-white border border-slate-200 rounded-full px-3 py-0.5 shadow-sm">
                  {{ it.texto }}
                </span>
              </div>

              <div v-else class="flex" :class="it.m.mio ? 'justify-end' : 'justify-start'">
                <div
                  class="max-w-[82%] rounded-2xl px-3 pt-1.5 pb-1 text-sm shadow-sm"
                  :class="[
                    it.m.mio
                      ? 'bg-principal text-white rounded-br-[4px] cp-der'
                      : 'bg-white text-grafito rounded-bl-[4px] cp-izq',
                    animados.has(it.m.id) ? 'cp-burbuja' : '',
                  ]"
                >
                  <p class="whitespace-pre-wrap break-words">{{ it.m.contenido }}</p>
                  <p class="mt-0.5 flex items-center justify-end gap-1 text-[10px]" :class="it.m.mio ? 'text-white/70' : 'text-gris-medio'">
                    {{ hora(it.m.created_at) }}
                    <template v-if="it.m.mio">
                      <svg
                        v-if="visto(it.m)"
                        class="w-4 h-4 text-sky-300"
                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        viewBox="0 0 24 24" aria-hidden="true"
                      >
                        <path :d="I.dobleCheck" />
                      </svg>
                      <svg
                        v-else
                        class="w-3.5 h-3.5"
                        fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                        viewBox="0 0 24 24" aria-hidden="true"
                      >
                        <path :d="I.check" />
                      </svg>
                      <span class="sr-only">{{ visto(it.m) ? 'Visto' : 'Enviado' }}</span>
                    </template>
                  </p>
                </div>
              </div>
            </template>

            <!-- Aún sin confirmar por el servidor -->
            <div v-for="p in pendientes" :key="p.clave" class="flex justify-end">
              <div class="max-w-[82%] rounded-2xl rounded-br-[4px] px-3 pt-1.5 pb-1 text-sm bg-principal/60 text-white cp-burbuja cp-der">
                <p class="whitespace-pre-wrap break-words">{{ p.contenido }}</p>
                <p class="mt-0.5 flex items-center justify-end gap-1 text-[10px] text-white/80">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="I.reloj" />
                  </svg>
                  {{ p.enCola ? 'Pendiente de enviar (sin conexión)' : 'Enviando…' }}
                </p>
              </div>
            </div>
          </div>

          <!-- Bajar al último mensaje -->
          <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 translate-y-2"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0 translate-y-2"
          >
            <button
              v-if="lejos"
              type="button"
              @click="bajar"
              class="absolute bottom-3 right-3 w-10 h-10 rounded-full bg-white border-2 border-slate-200 shadow-lg text-principal flex items-center justify-center hover:bg-niebla active:scale-90 transition"
              aria-label="Ir al último mensaje"
            >
              <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" :d="I.abajo" />
              </svg>
            </button>
          </Transition>
        </div>

        <!-- Escribir -->
        <div
          class="relative shrink-0 border-t border-slate-200 bg-white px-3 pt-2"
          style="padding-bottom: max(0.5rem, env(safe-area-inset-bottom))"
        >
          <p v-if="error" class="mb-1.5 text-xs font-semibold text-red-600" role="alert">{{ error }}</p>

          <p v-if="!puedeEscribir" class="text-xs text-gris-medio text-center py-2">
            Esta conversación está cerrada: el pedido ya terminó. Puedes releer lo que se dijeron.
          </p>

          <template v-else>
            <p v-if="pareceContacto" class="mb-1.5 text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5">
              Por tu seguridad, mantén la conversación y el pago dentro de OficiosYa. Evita compartir teléfonos o correos.
            </p>

            <p
              v-if="restantes < 100"
              class="mb-1 text-[11px] text-right"
              :class="restantes < 50 ? 'text-red-600 font-bold' : 'text-gris-medio'"
            >
              {{ restantes }} caracteres restantes
            </p>

            <!-- Emojis -->
            <div
              v-if="emojisAbiertos"
              class="cp-emojis absolute left-3 bottom-full mb-2 w-[19rem] max-w-[calc(100%-1.5rem)] grid grid-cols-8 gap-0.5 p-2 bg-white border-2 border-slate-200 rounded-2xl shadow-xl z-10"
            >
              <button
                v-for="e in EMOJIS"
                :key="e"
                type="button"
                @click="insertarEmoji(e)"
                class="text-xl leading-none p-1.5 rounded-lg hover:bg-niebla active:scale-90 transition"
              >
                {{ e }}
              </button>
            </div>

            <div class="flex items-end gap-2">
              <div class="flex-1 flex items-end gap-1 bg-slate-100 rounded-3xl px-2 py-1 focus-within:ring-2 focus-within:ring-principal/30">
                <button
                  type="button"
                  @click="emojisAbiertos = !emojisAbiertos"
                  class="shrink-0 w-9 h-9 rounded-full flex items-center justify-center text-gris-medio hover:text-principal hover:bg-white/70 active:scale-90 transition"
                  :class="emojisAbiertos ? 'text-principal bg-white' : ''"
                  :aria-expanded="emojisAbiertos"
                  aria-label="Emojis"
                >
                  <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="I.carita" />
                  </svg>
                </button>

                <label for="texto-chat" class="sr-only">Escribe un mensaje</label>
                <textarea
                  id="texto-chat"
                  ref="campo"
                  v-model="texto"
                  rows="1"
                  :maxlength="maximo"
                  class="flex-1 min-w-0 resize-none bg-transparent border-0 shadow-none focus:ring-0 focus:outline-none text-sm py-2 px-1 max-h-24 placeholder:text-slate-400"
                  placeholder="Escribe un mensaje"
                  @keydown.enter.exact.prevent="enviar"
                ></textarea>
              </div>

              <button
                type="button"
                :disabled="!texto.trim()"
                @click="enviar"
                class="shrink-0 w-11 h-11 rounded-full text-white flex items-center justify-center transition-all duration-200 disabled:cursor-not-allowed"
                :class="texto.trim() ? 'bg-principal hover:bg-slate-800 active:scale-90 shadow-md' : 'bg-slate-300'"
                aria-label="Enviar mensaje"
              >
                <svg
                  class="w-5 h-5"
                  :class="avion ? 'cp-vuelo' : ''"
                  fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                  viewBox="0 0 24 24" aria-hidden="true"
                >
                  <path :d="I.avion" />
                </svg>
              </button>
            </div>
          </template>
        </div>
      </section>
    </Transition>
  </Teleport>
</template>

<style>
/*
 * Chat como panel fijo. En computadora la página se recorre a la izquierda para dejarle sitio;
 * en celular el chat ocupa toda la pantalla y se bloquea el desplazamiento de la página.
 */
body {
  transition: padding-right 0.3s ease;
}

@media (min-width: 1024px) {
  body.cp-abierto {
    padding-right: 400px;
  }
}

@media (max-width: 1023px) {
  body.cp-abierto {
    overflow: hidden;
  }
}

.cp-der {
  transform-origin: bottom right;
}

.cp-izq {
  transform-origin: bottom left;
}

@keyframes cp-burbuja {
  from {
    opacity: 0;
    transform: translateY(10px) scale(0.92);
  }
  to {
    opacity: 1;
    transform: none;
  }
}

.cp-burbuja {
  animation: cp-burbuja 0.26s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
}

@keyframes cp-vuelo {
  0% {
    transform: translate(0, 0);
  }
  49% {
    transform: translate(1.25rem, -1.25rem);
    opacity: 0;
  }
  50% {
    transform: translate(-1.25rem, 1.25rem);
    opacity: 0;
  }
  100% {
    transform: translate(0, 0);
    opacity: 1;
  }
}

.cp-vuelo {
  animation: cp-vuelo 0.45s ease;
}

@keyframes cp-subir {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
  to {
    opacity: 1;
    transform: none;
  }
}

.cp-emojis {
  animation: cp-subir 0.18s ease;
}

@media (prefers-reduced-motion: reduce) {
  .cp-burbuja,
  .cp-vuelo,
  .cp-emojis {
    animation: none;
  }
}
</style>