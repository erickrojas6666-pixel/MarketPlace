<script setup>
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AvatarUsuario from '@/Components/AvatarUsuario.vue'
import GaleriaFotos from '@/Components/GaleriaFotos.vue'

const props = defineProps({
  prestador: { type: Object, required: true },
  servicios: { type: Array, default: () => [] },
  galeria: { type: Array, default: () => [] },
  resumen: { type: Object, default: () => ({ promedio: null, total_resenas: 0, trabajos_confirmados: 0 }) },
  resenas: { type: Array, default: () => [] },
})

const page = usePage()
const estaAutenticado = computed(() => !!page.props.auth?.user)
const Contenedor = computed(() => (estaAutenticado.value ? AuthenticatedLayout : 'div'))

const estrellas = (n) => '★'.repeat(n) + '☆'.repeat(5 - n)
const desde = computed(() => (props.prestador.miembro_desde ? props.prestador.miembro_desde.slice(0, 4) : null))
</script>

<template>
  <Head :title="`${prestador.nombre} - OficiosYa`" />

  <component :is="Contenedor">
    <div :class="estaAutenticado ? '' : 'min-h-screen bg-niebla text-grafito font-sans'">

      <header v-if="!estaAutenticado" class="bg-principal border-b border-principal/20 sticky top-0 z-50 shadow-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
          <Link href="/" class="flex items-center">
            <div class="bg-white px-3 py-1.5 rounded-2xl shadow-md flex items-center border border-white/30">
              <img src="/images/logo.jpg" alt="OficiosYa" class="h-9 w-auto object-contain" />
            </div>
          </Link>
          <nav class="flex items-center gap-3 sm:gap-4">
            <Link :href="route('login')" class="px-4 py-2 text-sm font-semibold text-white/90 hover:text-white transition-colors">Iniciar sesión</Link>
            <Link :href="route('register')" class="px-5 py-2.5 text-sm font-bold text-principal bg-acento hover:bg-yellow-400 hover:-translate-y-0.5 hover:shadow-lg rounded-xl shadow-md transition-all duration-200 active:scale-95">Registrarse</Link>
          </nav>
        </div>
      </header>

      <div class="py-10 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

        <Link
          :href="route('servicios.index')"
          class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-principal bg-white rounded-xl border-2 border-slate-200 hover:border-principal/40 shadow-sm transition-all duration-200 active:scale-95"
        >
          ← Volver al catálogo
        </Link>

        <!-- ============ ENCABEZADO ============ -->
        <section class="relative overflow-hidden bg-white rounded-3xl border-2 border-slate-200/90 shadow-md p-6 sm:p-8">
          <div class="absolute -top-16 -right-16 w-56 h-56 rounded-full bg-acento/15 blur-2xl pointer-events-none"></div>

          <div class="relative flex flex-col sm:flex-row gap-6">
            <AvatarUsuario :nombre="prestador.nombre" :url="prestador.foto_url" clase="w-28 h-28 text-4xl" />

            <div class="min-w-0 space-y-3">
              <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-principal tracking-tight">{{ prestador.nombre }}</h1>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-green-50 border border-green-200 text-green-700 text-[11px] font-bold uppercase tracking-wider">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                  Verificado
                </span>
                <span v-if="prestador.es_pro" class="px-3 py-1 rounded-full bg-acento/20 border border-acento/50 text-principal text-[11px] font-extrabold uppercase tracking-wider">Pro</span>
              </div>

              <p class="text-sm text-gris-medio">
                <template v-if="prestador.ubicacion_aproximada">{{ prestador.ubicacion_aproximada }} · </template>
                Atiende hasta {{ prestador.radio_cobertura_km }} km
                <template v-if="desde"> · En OficiosYa desde {{ desde }}</template>
              </p>

              <div class="flex flex-wrap gap-2 text-sm">
                <span v-if="resumen.promedio !== null" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-niebla/60 border border-slate-200 font-bold text-principal">
                  <span class="text-acento" aria-hidden="true">★</span> {{ resumen.promedio }}
                  <span class="font-medium text-gris-medio">({{ resumen.total_resenas }} reseñas)</span>
                </span>
                <span v-else class="inline-flex items-center px-3 py-1.5 rounded-xl bg-niebla/60 border border-slate-200 text-gris-medio">Aún sin reseñas</span>
                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-niebla/60 border border-slate-200 text-gris-medio">
                  <strong class="text-principal">{{ resumen.trabajos_confirmados }}</strong> trabajos confirmados
                </span>
              </div>

              <p v-if="prestador.descripcion" class="text-sm text-grafito leading-relaxed whitespace-pre-line">{{ prestador.descripcion }}</p>
            </div>
          </div>
        </section>

        <!-- ============ PORTAFOLIO ============ -->
        <section v-if="galeria.length" class="space-y-4">
          <h2 class="flex items-baseline gap-2 text-lg font-extrabold text-principal tracking-tight">
            Trabajos realizados
            <span class="text-sm font-semibold text-gris-medio">· {{ galeria.length }} {{ galeria.length === 1 ? 'foto' : 'fotos' }}</span>
          </h2>
          <GaleriaFotos :fotos="galeria" />
        </section>

        <!-- ============ SERVICIOS ============ -->
        <section class="space-y-4">
          <h2 class="flex items-baseline gap-2 text-lg font-extrabold text-principal tracking-tight">
            Servicios
            <span v-if="servicios.length" class="text-sm font-semibold text-gris-medio">· {{ servicios.length }}</span>
          </h2>

          <div v-if="!servicios.length" class="bg-white rounded-3xl border-2 border-dashed border-slate-300 p-10 text-center">
            <div class="w-11 h-11 rounded-xl bg-niebla text-principal flex items-center justify-center mx-auto mb-3">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
            </div>
            <p class="text-sm text-gris-medio">Este prestador no tiene servicios publicados por ahora.</p>
          </div>

          <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
            <article
              v-for="s in servicios"
              :key="s.id"
              class="group bg-white rounded-3xl border-2 border-slate-200/90 shadow-md overflow-hidden flex flex-col hover:shadow-2xl hover:border-principal/40 hover:-translate-y-1.5 transition-all duration-300"
            >
              <!-- Foto de proporción fija: todas las tarjetas quedan parejas -->
              <div class="relative aspect-[4/3] bg-niebla overflow-hidden">
                <img
                  v-if="s.portada"
                  :src="s.portada"
                  :alt="s.titulo"
                  loading="lazy"
                  class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                />
                <div v-else class="w-full h-full flex items-center justify-center text-principal/30" aria-hidden="true">
                  <svg class="w-12 h-12" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                </div>

                <span class="absolute left-3 top-3 max-w-[70%] truncate text-[11px] font-bold uppercase tracking-wider text-principal bg-niebla px-3 py-1 rounded-full shadow-sm">
                  {{ s.categoria || 'General' }}
                </span>
                <span
                  v-if="s.precio_base !== null"
                  class="absolute right-3 bottom-3 text-sm font-extrabold text-principal bg-acento px-3.5 py-1 rounded-full shadow-md"
                >
                  ${{ s.precio_base }}
                </span>
              </div>

              <div class="p-4 space-y-1.5 flex-1">
                <h3 class="font-extrabold text-base text-principal tracking-tight">{{ s.titulo }}</h3>
                <p v-if="s.descripcion" class="text-sm text-gris-medio leading-relaxed line-clamp-2">{{ s.descripcion }}</p>
              </div>

              <div class="px-4 py-3 bg-niebla/40 border-t border-slate-200">
                <Link
                  :href="estaAutenticado ? route('dashboard') : route('login')"
                  class="inline-flex items-center px-4 py-2 text-xs font-bold rounded-xl shadow-md transition-all duration-200 active:scale-95"
                  :class="estaAutenticado ? 'bg-principal text-white hover:bg-slate-800' : 'bg-acento text-principal hover:bg-yellow-400 hover:-translate-y-0.5 hover:shadow-lg'"
                >
                  {{ estaAutenticado ? 'Solicitar desde mi panel' : 'Inicia sesión para solicitar' }}
                </Link>
              </div>
            </article>
          </div>
        </section>

        <!-- ============ RESEÑAS ============ -->
        <section v-if="resenas.length" class="space-y-4">
          <h2 class="text-lg font-extrabold text-principal tracking-tight">Reseñas de clientes</h2>
          <ul class="space-y-3">
            <li v-for="r in resenas" :key="r.id" class="bg-white rounded-2xl border-2 border-slate-200/90 shadow-sm p-4">
              <div class="flex items-center justify-between gap-3">
                <span class="text-sm font-bold text-principal">{{ r.autor }}</span>
                <span class="text-acento text-sm tracking-wider" :aria-label="`${r.calificacion} de 5 estrellas`">{{ estrellas(r.calificacion) }}</span>
              </div>
              <p v-if="r.comentario" class="mt-1.5 text-sm text-grafito whitespace-pre-line">{{ r.comentario }}</p>
            </li>
          </ul>
        </section>
      </div>
    </div>
  </component>
</template>