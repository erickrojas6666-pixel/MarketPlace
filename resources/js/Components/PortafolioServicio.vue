<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import SubidorFoto from '@/Components/SubidorFoto.vue'

/**
 * Portafolio de un servicio: el prestador sube, ordena y elimina fotos de trabajos realizados.
 * La primera foto es la portada que ven los clientes en el catálogo.
 *
 * Es una tarjeta plegable: cerrada muestra la portada, el nombre y cuántas fotos tiene; abierta
 * muestra todas las fotos con sus acciones. Si la página pasa `abierto`, ella decide cuándo se abre;
 * si no, la tarjeta lo recuerda sola.
 */
const props = defineProps({
  servicio: { type: Object, required: true }, // { id, titulo, precio_base, activo, categoria, fotos: [...] }
  max: { type: Number, default: 8 },
  abierto: { default: null },
})

const emit = defineEmits(['alternar'])

const fotos = computed(() => props.servicio.fotos ?? [])
const lleno = computed(() => fotos.value.length >= props.max)
const portada = computed(() => fotos.value[0] ?? null)
const categoria = computed(() => props.servicio.categoria?.nombre || null)
const precio = computed(() => props.servicio.precio_base ?? null)

// --- Plegar y desplegar (solo diseño) ---
const abiertoLocal = ref(false)
const estaAbierto = computed(() => (props.abierto === null ? abiertoLocal.value : !!props.abierto))
const idCuerpo = computed(() => `portafolio-servicio-${props.servicio.id}`)
const portadaRota = ref(false) // la foto de portada no cargó: se muestra el recuadro de relleno

const alternar = () => {
  if (props.abierto === null) abiertoLocal.value = !abiertoLocal.value
  emit('alternar', props.servicio.id)
}

// --- Fotos (misma lógica de siempre) ---
const subiendo = ref(false)
const error = ref('')
const pieNuevo = ref('')

const subir = (archivo) => {
  subiendo.value = true
  error.value = ''
  router.post(
    route('servicios.fotos.store', props.servicio.id),
    { foto: archivo, pie: pieNuevo.value || null },
    {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => (pieNuevo.value = ''),
      onError: (e) => (error.value = e.foto || e.pie || 'No se pudo subir la foto.'),
      onFinish: () => (subiendo.value = false),
    },
  )
}

const guardarPie = (foto, valor) => {
  if ((valor || '') === (foto.pie || '')) return
  router.patch(route('fotos-trabajo.update', foto.id), { pie: valor }, { preserveScroll: true })
}

const hacerPortada = (foto) =>
  router.patch(route('fotos-trabajo.update', foto.id), { portada: true }, { preserveScroll: true })

const eliminar = (foto) => {
  if (!confirm('¿Eliminar esta foto de tu portafolio?')) return
  router.delete(route('fotos-trabajo.destroy', foto.id), { preserveScroll: true })
}
</script>

<template>
  <article
    class="bg-white rounded-3xl border-2 shadow-md overflow-hidden transition-all duration-300"
    :class="estaAbierto ? 'border-principal/35 shadow-lg' : 'border-slate-200/90'"
  >
    <!-- Parte que siempre se ve: portada, nombre y detalles -->
    <button
      type="button"
      class="w-full flex items-center gap-3 sm:gap-4 p-3 sm:p-4 text-left hover:bg-niebla/40 transition focus:outline-none focus-visible:ring-4 focus-visible:ring-principal/30"
      :aria-expanded="estaAbierto"
      :aria-controls="idCuerpo"
      @click="alternar"
    >
      <div class="relative w-16 h-16 sm:w-20 sm:h-20 shrink-0 rounded-xl overflow-hidden bg-niebla border border-slate-200">
        <img
          v-if="portada && !portadaRota"
          :src="portada.url_miniatura"
          :alt="portada.pie || 'Portada del servicio'"
          loading="lazy"
          class="w-full h-full object-cover"
          @error="portadaRota = true"
        />
        <div v-else class="w-full h-full flex items-center justify-center text-principal/30" aria-hidden="true">
          <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
          </svg>
        </div>
        <span
          v-if="portada && !portadaRota"
          class="absolute left-1 top-1 px-1.5 py-px rounded-full bg-acento text-principal text-[8px] font-extrabold uppercase tracking-wider shadow"
        >
          Portada
        </span>
      </div>

      <div class="min-w-0 flex-1 space-y-1">
        <h3 class="text-base font-extrabold text-principal tracking-tight truncate">{{ servicio.titulo }}</h3>

        <p v-if="categoria || precio !== null" class="text-xs text-gris-medio truncate">
          {{ categoria }}<template v-if="categoria && precio !== null"> · </template><template v-if="precio !== null">${{ precio }}</template>
        </p>

        <div class="flex flex-wrap items-center gap-1.5">
          <span
            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
            :class="lleno ? 'bg-green-50 text-green-700 border-green-200' : 'bg-niebla text-principal border-principal/15'"
          >
            {{ fotos.length }}/{{ max }} fotos<template v-if="lleno"> · Completo</template>
          </span>
          <span
            v-if="!fotos.length"
            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border bg-amber-50 text-amber-700 border-amber-200"
          >
            Sin portada
          </span>
          <span
            v-if="servicio.activo === false"
            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border bg-slate-100 text-gris-medio border-slate-300"
          >
            Oculto
          </span>
        </div>
      </div>

      <svg
        class="w-6 h-6 shrink-0 text-principal transition-transform duration-300"
        :class="estaAbierto ? 'rotate-180' : ''"
        fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"
      >
        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
      </svg>
    </button>

    <!-- Parte que se despliega: todas las fotos -->
    <div
      :id="idCuerpo"
      class="grid transition-[grid-template-rows] duration-300 ease-out"
      :class="estaAbierto ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'"
    >
      <div class="overflow-hidden min-h-0 transition-[visibility] duration-300" :class="estaAbierto ? 'visible' : 'invisible'">
        <div class="px-3 sm:px-4 pb-4 pt-3 space-y-4 border-t border-slate-100">
          <p v-if="!fotos.length" class="text-xs text-gris-medio">
            Los servicios con fotos reales reciben más solicitudes. Muestra trabajos terminados (sin personas ni datos del cliente). La primera foto que subas será la portada.
          </p>

          <template v-else>
            <p class="text-xs text-gris-medio">
              La foto con la etiqueta Portada es la que ven los clientes en el catálogo.
            </p>

            <ul class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
              <li v-for="(foto, i) in fotos" :key="foto.id" class="bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col">
                <div class="relative aspect-[4/3] bg-niebla">
                  <img :src="foto.url_miniatura" :alt="foto.pie || 'Trabajo realizado'" loading="lazy" class="w-full h-full object-cover" />
                  <span v-if="i === 0" class="absolute top-2 left-2 px-2 py-0.5 rounded-full bg-acento text-principal text-[10px] font-extrabold uppercase tracking-wider shadow">
                    Portada
                  </span>
                </div>
                <div class="p-2.5 space-y-2">
                  <input
                    type="text"
                    maxlength="160"
                    :value="foto.pie"
                    placeholder="Pie de foto (opcional)"
                    :aria-label="`Pie de la foto ${i + 1} de ${servicio.titulo}`"
                    class="block w-full rounded-lg border-slate-300 focus:border-principal focus:ring-principal text-xs py-1.5 px-2"
                    @change="guardarPie(foto, $event.target.value)"
                  />
                  <div class="flex items-center justify-between gap-2">
                    <button v-if="i !== 0" type="button" class="text-[11px] font-bold text-principal hover:underline" @click="hacerPortada(foto)">
                      Usar de portada
                    </button>
                    <span v-else></span>
                    <button type="button" class="text-[11px] font-bold text-red-600 hover:underline" @click="eliminar(foto)">Eliminar</button>
                  </div>
                </div>
              </li>
            </ul>
          </template>

          <div v-if="!lleno" class="flex flex-wrap items-end gap-3">
            <input
              v-model="pieNuevo"
              type="text"
              maxlength="160"
              placeholder="Pie de la nueva foto (opcional)"
              :aria-label="`Pie de la nueva foto de ${servicio.titulo}`"
              class="flex-1 min-w-[12rem] rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm py-2 px-3"
            />
            <SubidorFoto etiqueta="Agregar foto" :cargando="subiendo" @seleccionada="subir" />
          </div>
          <p v-else class="text-xs font-semibold text-amber-700">Llegaste al máximo de fotos. Elimina alguna para subir otra.</p>

          <p v-if="error" class="text-xs font-semibold text-red-600" role="alert">{{ error }}</p>
        </div>
      </div>
    </div>
  </article>
</template>