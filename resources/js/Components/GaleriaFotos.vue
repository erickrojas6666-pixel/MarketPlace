<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'

/**
 * Mosaico de fotos con visor a pantalla completa (teclado: ← → Esc; en celular, deslizar).
 * Con 5 o más fotos la primera sale grande; con menos se acomoda sola. Si hay más de 5,
 * la última casilla muestra "+N".
 */
const props = defineProps({
  fotos: { type: Array, default: () => [] }, // [{ url, url_miniatura, pie, servicio }]
})

const MAX_MOSAICO = 5

const indice = ref(null)
const actual = computed(() => (indice.value === null ? null : props.fotos[indice.value]))
const total = computed(() => props.fotos.length)
const visibles = computed(() => props.fotos.slice(0, MAX_MOSAICO))
const restantes = computed(() => Math.max(0, total.value - MAX_MOSAICO))

// Forma de la cuadrícula según cuántas fotos haya (1, 2, 3, 4 o 5 o más).
const claseGrid = computed(() => {
  switch (Math.min(total.value, 5)) {
    case 1:
      return 'grid-cols-1 auto-rows-[220px] sm:auto-rows-[320px]'
    case 2:
      return 'grid-cols-2 auto-rows-[150px] sm:auto-rows-[260px]'
    case 3:
      return 'grid-cols-2 grid-rows-[160px_110px] sm:grid-cols-[2fr_1fr] sm:grid-rows-[170px_170px] lg:grid-rows-[190px_190px]'
    case 4:
      return 'grid-cols-2 auto-rows-[110px] sm:auto-rows-[170px] lg:auto-rows-[190px]'
    default:
      return 'grid-cols-2 grid-rows-[160px_110px_110px] sm:grid-cols-4 sm:grid-rows-[160px_160px] lg:grid-rows-[190px_190px]'
  }
})

// La primera foto es la grande cuando hay 3, o 5 o más.
const esGrande = (i) => i === 0 && (total.value === 3 || total.value >= 5)

const claseCelda = (i) => {
  if (!esGrande(i)) return ''
  return total.value === 3 ? 'col-span-2 sm:col-span-1 sm:row-span-2' : 'col-span-2 sm:row-span-2'
}

const imagenDe = (foto, i) => (esGrande(i) ? foto.url : foto.url_miniatura || foto.url)

const abrir = (i) => (indice.value = i)
const cerrar = () => (indice.value = null)
const mover = (delta) => {
  if (indice.value === null) return
  indice.value = (indice.value + delta + total.value) % total.value
}

const teclado = (e) => {
  if (indice.value === null) return
  if (e.key === 'Escape') cerrar()
  if (e.key === 'ArrowRight') mover(1)
  if (e.key === 'ArrowLeft') mover(-1)
}

// Deslizar con el dedo para cambiar de foto.
let inicioX = null
const tocarInicio = (e) => {
  inicioX = e.touches[0].clientX
}
const tocarFin = (e) => {
  if (inicioX === null) return
  const dx = e.changedTouches[0].clientX - inicioX
  inicioX = null
  if (Math.abs(dx) > 50) mover(dx < 0 ? 1 : -1)
}

onMounted(() => window.addEventListener('keydown', teclado))
onUnmounted(() => window.removeEventListener('keydown', teclado))
</script>

<template>
  <div>
    <div class="grid gap-2 sm:gap-3" :class="claseGrid">
      <button
        v-for="(foto, i) in visibles"
        :key="foto.id ?? i"
        type="button"
        class="group relative w-full h-full overflow-hidden rounded-2xl bg-niebla border border-slate-200 shadow-sm hover:shadow-lg transition-shadow duration-300 focus:outline-none focus:ring-2 focus:ring-principal"
        :class="claseCelda(i)"
        :aria-label="foto.pie ? `Ampliar: ${foto.pie}` : `Ampliar foto ${i + 1} de ${total}`"
        @click="abrir(i)"
      >
        <img
          :src="imagenDe(foto, i)"
          :alt="foto.pie || foto.servicio || 'Trabajo realizado'"
          loading="lazy"
          class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
        />

        <span
          v-if="foto.pie"
          class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-2.5 pt-6 pb-2 text-left text-[11px] font-semibold text-white line-clamp-2"
        >
          {{ foto.pie }}
        </span>

        <!-- Fotos que no caben en el mosaico -->
        <span
          v-if="restantes > 0 && i === MAX_MOSAICO - 1"
          class="absolute inset-0 bg-principal/60 flex items-center justify-center text-white text-2xl sm:text-3xl font-extrabold"
        >
          +{{ restantes }}
        </span>
      </button>
    </div>

    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0"
        leave-active-class="transition duration-150 ease-in"
        leave-to-class="opacity-0"
      >
        <div
          v-if="actual"
          class="fixed inset-0 z-[100] bg-principal/90 backdrop-blur-sm flex items-center justify-center p-4"
          role="dialog"
          aria-modal="true"
          aria-label="Visor de fotos"
          @click.self="cerrar"
          @touchstart.passive="tocarInicio"
          @touchend="tocarFin"
        >
          <button
            type="button"
            class="absolute top-4 right-4 w-11 h-11 rounded-full bg-white/15 hover:bg-white/30 text-white flex items-center justify-center transition active:scale-90"
            aria-label="Cerrar"
            @click="cerrar"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
          </button>

          <button
            v-if="total > 1"
            type="button"
            class="absolute left-2 sm:left-4 w-11 h-11 rounded-full bg-white/15 hover:bg-white/30 text-white flex items-center justify-center transition active:scale-90"
            aria-label="Anterior"
            @click="mover(-1)"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
          </button>

          <figure class="max-w-4xl max-h-full flex flex-col items-center gap-3">
            <img
              :key="indice"
              :src="actual.url"
              :alt="actual.pie || 'Trabajo realizado'"
              class="gf-zoom max-h-[75vh] max-w-full rounded-2xl object-contain shadow-2xl"
            />
            <figcaption class="text-center text-sm text-white/90 space-y-0.5">
              <span v-if="actual.pie" class="block font-semibold">{{ actual.pie }}</span>
              <span v-if="actual.servicio" class="block text-xs text-white/60">{{ actual.servicio }}</span>
              <span v-if="total > 1" class="block text-xs text-white/70">{{ indice + 1 }} / {{ total }}</span>
            </figcaption>
          </figure>

          <button
            v-if="total > 1"
            type="button"
            class="absolute right-2 sm:right-4 w-11 h-11 rounded-full bg-white/15 hover:bg-white/30 text-white flex items-center justify-center transition active:scale-90"
            aria-label="Siguiente"
            @click="mover(1)"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
          </button>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style>
@keyframes gf-zoom {
  from {
    opacity: 0;
    transform: scale(0.96);
  }
  to {
    opacity: 1;
    transform: none;
  }
}

.gf-zoom {
  animation: gf-zoom 0.22s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
}

@media (prefers-reduced-motion: reduce) {
  .gf-zoom {
    animation: none;
  }
}
</style>