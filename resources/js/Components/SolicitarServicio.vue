<script setup>
import { ref, watch } from 'vue'
import { Link, useForm } from '@inertiajs/vue3'
import { encolar, mostrarAviso } from '@/offline/sync'

/**
 * Ventana para solicitar un servicio (dirección y fecha preferida).
 * Se abre con el servicio elegido en `servicio` y avisa con `cerrar` cuando hay que cerrarla.
 * Sin conexión, la solicitud se guarda y se envía sola al volver la red.
 */
const props = defineProps({
  servicio: { type: Object, default: null },
})

const emit = defineEmits(['cerrar'])

const hoy = new Date().toISOString().split('T')[0]
const enviado = ref(false)

const form = useForm({
  servicio_id: null,
  direccion_servicio: '',
  fecha_deseada: '',
  comentarios: '',
})

const MAX_COMENTARIOS = 1000

const claseInput =
  'block w-full rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm shadow-sm py-2 px-3 placeholder:text-slate-400'
const claseLabel = 'block text-principal font-bold text-xs uppercase tracking-wider mb-1.5'

const iconos = {
  pedidos: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
  check: 'M5 13l4 4L19 7',
}

const precioDe = (s) => s?.precio_base ?? '0.00'

// Cada vez que se elige otro servicio, el formulario empieza limpio.
watch(
  () => props.servicio,
  (s) => {
    enviado.value = false
    form.clearErrors()
    form.direccion_servicio = ''
    form.fecha_deseada = ''
    form.comentarios = ''
    form.servicio_id = s?.id ?? null
  }
)

const enviar = async () => {
  // Sin conexión: se guarda la solicitud y se envía sola al volver la red.
  if (!navigator.onLine) {
    if (!form.direccion_servicio?.trim()) {
      form.setError('direccion_servicio', 'Escribe la dirección del servicio.')
      return
    }

    const guardado = await encolar({
      tipo: 'pedido.crear',
      url: route('pedidos.store'),
      datos: {
        servicio_id: form.servicio_id,
        direccion_servicio: form.direccion_servicio,
        fecha_deseada: form.fecha_deseada || null,
        comentarios: form.comentarios?.trim() || null,
      },
      descripcion: `Solicitud de ${props.servicio?.titulo ?? 'servicio'}`,
    })

    if (guardado) {
      mostrarAviso('info', 'Sin conexión: guardamos tu solicitud y la enviaremos al volver la señal.')
      form.reset()
      emit('cerrar')
    } else {
      mostrarAviso('error', 'No pudimos guardar tu solicitud en este dispositivo. Inténtalo con conexión.')
    }
    return
  }

  form.post(route('pedidos.store'), {
    preserveScroll: true,
    onSuccess: () => {
      enviado.value = true
      form.reset()
    },
  })
}
</script>

<template>
  <Transition
    enter-active-class="transition duration-200 ease-out"
    enter-from-class="opacity-0"
    enter-to-class="opacity-100"
    leave-active-class="transition duration-150 ease-in"
    leave-from-class="opacity-100"
    leave-to-class="opacity-0"
  >
    <div
      v-if="servicio"
      class="fixed inset-0 bg-principal/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
      role="dialog"
      aria-modal="true"
      @click.self="emit('cerrar')"
    >
      <div class="bg-white rounded-3xl border-2 border-slate-200/90 max-w-md w-full p-7 space-y-5 shadow-2xl">

        <!-- Solicitud enviada -->
        <template v-if="enviado">
          <div class="flex flex-col items-center text-center space-y-3 py-2">
            <div class="w-14 h-14 rounded-2xl bg-green-50 border border-green-200 text-green-600 flex items-center justify-center">
              <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.check" />
              </svg>
            </div>
            <h3 class="text-lg font-extrabold text-principal tracking-tight">Solicitud enviada</h3>
            <p class="text-sm text-gris-medio">
              El prestador recibirá tu solicitud de
              <strong class="text-principal">{{ servicio.titulo }}</strong>.
              Podrás seguirla en la pestaña Pedidos.
            </p>
          </div>

          <div class="flex gap-3 pt-2">
            <button
              type="button"
              @click="emit('cerrar')"
              class="flex-1 py-2.5 bg-white hover:bg-slate-50 text-grafito text-sm font-bold rounded-xl border-2 border-slate-200 transition active:scale-95"
            >
              Seguir explorando
            </button>
            <Link
              :href="route('pedidos.index')"
              class="flex-1 py-2.5 bg-principal hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-md text-center transition active:scale-95"
            >
              Ver mis pedidos
            </Link>
          </div>
        </template>

        <!-- Formulario -->
        <template v-else>
          <div class="flex items-start gap-3">
            <div class="w-12 h-12 shrink-0 rounded-2xl bg-niebla border border-principal/15 text-principal flex items-center justify-center">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" :d="iconos.pedidos" />
              </svg>
            </div>
            <div class="min-w-0">
              <h3 class="text-lg font-extrabold text-principal tracking-tight">Solicitar servicio</h3>
              <p class="text-sm text-gris-medio truncate">{{ servicio.titulo }}</p>
              <span class="inline-block mt-2 text-xs font-extrabold text-principal bg-acento/20 border border-acento/50 px-3 py-1 rounded-full">
                Precio estimado: ${{ precioDe(servicio) }}
              </span>
            </div>
          </div>

          <form @submit.prevent="enviar" class="space-y-4">
            <div>
              <label for="direccion-solicitud" :class="claseLabel">Dirección del servicio</label>
              <input
                id="direccion-solicitud"
                v-model="form.direccion_servicio"
                type="text"
                required
                maxlength="255"
                placeholder="Ej: Calle Principal 123, Depto 4B"
                :class="claseInput"
              />
              <span v-if="form.errors.direccion_servicio" class="block mt-1 text-xs font-semibold text-red-600">{{ form.errors.direccion_servicio }}</span>
            </div>

            <div>
              <label for="fecha-solicitud" :class="claseLabel">Fecha preferida (opcional)</label>
              <input
                id="fecha-solicitud"
                v-model="form.fecha_deseada"
                type="date"
                :min="hoy"
                :class="claseInput"
              />
              <span v-if="form.errors.fecha_deseada" class="block mt-1 text-xs font-semibold text-red-600">{{ form.errors.fecha_deseada }}</span>
            </div>

            <div>
              <label for="comentarios-solicitud" :class="claseLabel">Descripción del lugar o comentarios (opcional)</label>
              <textarea
                id="comentarios-solicitud"
                v-model="form.comentarios"
                rows="4"
                :maxlength="MAX_COMENTARIOS"
                placeholder="Ej: Casa de dos pisos con portón negro. El baño está en la planta alta y hay un perro en el patio. Toca el timbre dos veces."
                :class="claseInput"
              ></textarea>
              <div class="mt-1 flex items-start justify-between gap-2">
                <span class="text-xs font-semibold text-red-600">{{ form.errors.comentarios }}</span>
                <span class="shrink-0 text-[11px] text-gris-medio">{{ form.comentarios.length }}/{{ MAX_COMENTARIOS }}</span>
              </div>
              <p class="text-[11px] text-gris-medio">Ayuda al prestador a llegar y a saber qué esperar. No pongas datos de pago ni contraseñas.</p>
            </div>

            <span v-if="form.errors.servicio_id" class="block text-xs font-semibold text-red-600">{{ form.errors.servicio_id }}</span>

            <div class="flex gap-3 pt-2">
              <button
                type="button"
                @click="emit('cerrar')"
                class="flex-1 py-2.5 bg-white hover:bg-slate-50 text-grafito text-sm font-bold rounded-xl border-2 border-slate-200 transition active:scale-95"
              >
                Cancelar
              </button>
              <button
                type="submit"
                :disabled="form.processing"
                class="flex-1 py-2.5 bg-principal hover:bg-slate-800 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
                :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
              >
                Confirmar solicitud
              </button>
            </div>
          </form>
        </template>

      </div>
    </div>
  </Transition>
</template>