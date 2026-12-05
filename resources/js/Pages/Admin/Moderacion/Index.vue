<script setup>
import { ref, computed } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
  vista: { type: String, default: 'pendientes' },
  conteos: { type: Object, default: () => ({ pendientes: 0, historial: 0, bloqueados: 0 }) },
  etiquetas: { type: Object, default: () => ({}) },
  pedidos: { type: Array, default: () => [] },
  intentos: { type: Array, default: () => [] },
  minMotivo: { type: Number, default: 10 },
})

const PESTANAS = [
  { clave: 'pendientes', texto: 'Por revisar' },
  { clave: 'bloqueados', texto: 'Intentos bloqueados (30 días)' },
  { clave: 'historial', texto: 'Historial' },
]

const irA = (vista) => router.get(route('admin.moderacion.index'), { vista }, { preserveScroll: true, replace: true })

const etiqueta = (clave) => props.etiquetas?.[clave] || clave
const fecha = (v) => (v ? new Date(v).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—')

const claseChip = (activo) => [
  'shrink-0 inline-flex items-center gap-2 px-4 py-2.5 rounded-full border-2 text-sm font-bold transition-all duration-200 active:scale-95',
  activo ? 'bg-principal text-white border-principal shadow-md' : 'bg-white text-principal border-slate-200 hover:border-principal/40 hover:bg-niebla/60',
]

/* ---------- Aprobar ---------- */
const aprobar = (p) => {
  router.post(route('admin.moderacion.aprobar', p.id), {}, { preserveScroll: true })
}

/* ---------- Rechazar (con opción de banear) y banear directo ---------- */
// modo: 'rechazar' (sobre un pedido) o 'banear' (sobre un usuario, desde un intento bloqueado)
const dialogo = ref(null)
const form = useForm({ nota: '', banear: false, motivo_baneo: '' })
const formBaneo = useForm({ motivo: '' })

const abrirRechazo = (p) => {
  dialogo.value = { modo: 'rechazar', pedido: p }
  form.reset()
  form.clearErrors()
}
const abrirBaneo = (usuario) => {
  dialogo.value = { modo: 'banear', usuario }
  formBaneo.reset()
  formBaneo.clearErrors()
}
const cerrar = () => (dialogo.value = null)

const motivoCorto = computed(() => form.banear && form.motivo_baneo.trim().length < props.minMotivo)

const enviarRechazo = () => {
  form.post(route('admin.moderacion.rechazar', dialogo.value.pedido.id), {
    preserveScroll: true,
    onSuccess: cerrar,
  })
}
const enviarBaneo = () => {
  formBaneo.post(route('admin.usuarios.banear', dialogo.value.usuario.id), {
    preserveScroll: true,
    onSuccess: cerrar,
  })
}

const claseInput =
  'block w-full rounded-xl border-slate-300 focus:border-principal focus:ring-principal text-sm shadow-sm py-2 px-3 placeholder:text-slate-400'
const claseLabel = 'block text-principal font-bold text-xs uppercase tracking-wider mb-1.5'
</script>

<template>
  <Head title="Moderación" />

  <AuthenticatedLayout>
    <div class="py-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-2xl font-extrabold text-principal tracking-tight">Moderación</h1>
          <p class="text-sm text-gris-medio mt-0.5">
            El filtro retiene las solicitudes dudosas y bloquea las claramente ilegales. Tú decides qué pasa con las dudosas.
          </p>
        </div>
        <Link
          :href="route('admin.usuarios.index', { baneados: 1 })"
          class="inline-flex items-center px-4 py-2.5 bg-white hover:bg-niebla text-principal text-sm font-bold rounded-xl border-2 border-slate-200 hover:border-principal/40 transition active:scale-95"
        >
          Ver cuentas baneadas
        </Link>
      </div>

      <div class="flex flex-nowrap sm:flex-wrap gap-2 overflow-x-auto sm:overflow-visible -mx-1 px-1 pb-1" role="tablist">
        <button
          v-for="t in PESTANAS"
          :key="t.clave"
          type="button"
          role="tab"
          :aria-selected="vista === t.clave"
          @click="irA(t.clave)"
          :class="claseChip(vista === t.clave)"
        >
          {{ t.texto }}
          <span
            class="min-w-5 h-5 px-1.5 rounded-full text-[11px] font-extrabold flex items-center justify-center"
            :class="vista === t.clave ? 'bg-white/20 text-white' : (t.clave === 'pendientes' && conteos.pendientes > 0 ? 'bg-acento text-principal' : 'bg-niebla text-principal')"
          >
            {{ conteos[t.clave] }}
          </span>
        </button>
      </div>

      <!-- ===== Pedidos (por revisar / historial) ===== -->
      <template v-if="vista !== 'bloqueados'">
        <div
          v-if="!pedidos.length"
          class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-14 px-6 text-center"
        >
          <p class="text-sm font-bold text-principal">
            {{ vista === 'pendientes' ? 'No hay pedidos esperando revisión' : 'Aún no hay pedidos revisados' }}
          </p>
        </div>

        <article
          v-for="p in pedidos"
          :key="p.id"
          class="bg-white rounded-2xl border-2 shadow-md p-5 space-y-3"
          :class="vista === 'pendientes' ? 'border-acento' : 'border-slate-200/90'"
        >
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
              <h2 class="text-base font-extrabold text-principal">Pedido #{{ p.id }} · {{ p.servicio || 'Servicio' }}</h2>
              <p class="text-xs text-gris-medio mt-0.5">
                Cliente: <strong class="text-principal">{{ p.cliente?.nombre }}</strong> ({{ p.cliente?.email }})
                <span v-if="p.cliente?.baneado" class="ml-1 px-2 py-0.5 rounded-full bg-red-50 text-red-700 border border-red-200 font-bold">Cuenta baneada</span>
                · Prestador: {{ p.prestador || '—' }} · {{ fecha(p.creado) }}
              </p>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-for="c in p.categorias"
                :key="c"
                class="px-2.5 py-1 rounded-full text-[11px] font-bold border bg-amber-50 text-amber-800 border-amber-200"
              >
                {{ etiqueta(c) }}
              </span>
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-3 text-sm">
            <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-gris-medio mb-1">Dirección escrita</p>
              <p class="whitespace-pre-line">{{ p.direccion_servicio }}</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-gris-medio mb-1">Comentarios</p>
              <p class="whitespace-pre-line">{{ p.comentarios || '—' }}</p>
            </div>
          </div>

          <div v-if="vista === 'pendientes'" class="flex flex-wrap gap-2.5 pt-1">
            <button
              type="button"
              @click="aprobar(p)"
              class="px-5 py-2.5 bg-green-600 hover:bg-green-700 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
            >
              Aprobar y enviar al prestador
            </button>
            <button
              type="button"
              @click="abrirRechazo(p)"
              class="px-5 py-2.5 bg-white hover:bg-red-50 text-red-600 text-sm font-bold rounded-xl border-2 border-red-200 hover:border-red-300 transition active:scale-95"
            >
              Rechazar…
            </button>
          </div>
          <p v-else class="text-xs font-semibold text-gris-medio">
            {{ p.moderacion_estado === 'aprobado' ? 'Aprobado' : 'Rechazado' }}
            <template v-if="p.moderador"> por {{ p.moderador }}</template> · {{ fecha(p.moderado_en) }}
          </p>
        </article>
      </template>

      <!-- ===== Intentos bloqueados ===== -->
      <template v-else>
        <p class="text-sm text-gris-medio">
          Solicitudes que el filtro rechazó al instante. Se guarda quién, cuándo y qué categoría, no el texto que escribió.
          Quien insiste varias veces es candidato a baneo.
        </p>

        <div
          v-if="!intentos.length"
          class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md py-14 px-6 text-center"
        >
          <p class="text-sm font-bold text-principal">No hay intentos bloqueados</p>
        </div>

        <div v-else class="bg-white rounded-3xl border-2 border-slate-200/90 shadow-md overflow-x-auto">
          <table class="w-full text-left text-sm text-grafito">
            <thead class="bg-niebla/60 text-xs uppercase tracking-wider font-bold text-principal">
              <tr>
                <th class="px-5 py-3">Cuenta</th>
                <th class="px-5 py-3">Categoría</th>
                <th class="px-5 py-3">Servicio</th>
                <th class="px-5 py-3">Cuándo</th>
                <th class="px-5 py-3 text-right">Acción</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="i in intentos" :key="i.id">
                <td class="px-5 py-3">
                  <p class="font-bold text-principal">{{ i.usuario?.nombre || 'Cuenta eliminada' }}</p>
                  <p class="text-xs text-gris-medio">{{ i.usuario?.email }} · {{ i.intentos }} {{ i.intentos === 1 ? 'intento' : 'intentos' }} en total</p>
                </td>
                <td class="px-5 py-3">
                  <span v-for="c in i.categorias" :key="c" class="mr-1 px-2.5 py-1 rounded-full text-[11px] font-bold border bg-red-50 text-red-700 border-red-200">
                    {{ etiqueta(c) }}
                  </span>
                </td>
                <td class="px-5 py-3">{{ i.servicio || '—' }}</td>
                <td class="px-5 py-3 whitespace-nowrap">{{ fecha(i.fecha) }}</td>
                <td class="px-5 py-3 text-right">
                  <span v-if="i.usuario?.baneado" class="text-xs font-bold text-red-700">Baneada</span>
                  <button
                    v-else-if="i.usuario"
                    type="button"
                    @click="abrirBaneo(i.usuario)"
                    class="px-3.5 py-1.5 bg-white hover:bg-red-50 text-red-600 text-xs font-bold rounded-xl border-2 border-red-200 hover:border-red-300 transition active:scale-95"
                  >
                    Banear…
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </div>

    <!-- ===== Diálogo: rechazar pedido ===== -->
    <div
      v-if="dialogo?.modo === 'rechazar'"
      class="fixed inset-0 bg-principal/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
      role="dialog"
      aria-modal="true"
      @click.self="cerrar"
    >
      <div class="bg-white rounded-3xl border-2 border-slate-200/90 max-w-md w-full p-7 space-y-4 shadow-2xl">
        <h3 class="text-lg font-extrabold text-principal">Rechazar pedido #{{ dialogo.pedido.id }}</h3>
        <p class="text-sm text-gris-medio">
          El pedido se cancela y el prestador nunca lo verá. El cliente recibe un aviso genérico.
        </p>

        <form @submit.prevent="enviarRechazo" class="space-y-4">
          <div>
            <label for="nota-rechazo" :class="claseLabel">Nota interna (opcional)</label>
            <textarea id="nota-rechazo" v-model="form.nota" rows="2" maxlength="500" :class="claseInput"></textarea>
          </div>

          <label for="banear-cliente" class="flex items-center gap-2 text-sm font-bold text-red-700">
            <input id="banear-cliente" v-model="form.banear" type="checkbox" class="rounded border-slate-300 text-red-600 focus:ring-red-500" />
            Banear también la cuenta del cliente
          </label>

          <div v-if="form.banear">
            <label for="motivo-baneo-rechazo" :class="claseLabel">Motivo del baneo</label>
            <textarea
              id="motivo-baneo-rechazo"
              v-model="form.motivo_baneo"
              rows="3"
              maxlength="500"
              :placeholder="`Mínimo ${minMotivo} caracteres`"
              :class="claseInput"
            ></textarea>
          </div>

          <div class="flex gap-3 pt-1">
            <button type="button" @click="cerrar" class="flex-1 py-2.5 bg-white hover:bg-slate-50 text-grafito text-sm font-bold rounded-xl border-2 border-slate-200 transition active:scale-95">
              Cancelar
            </button>
            <button
              type="submit"
              :disabled="form.processing || motivoCorto"
              class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
              :class="{ 'opacity-50 cursor-not-allowed': form.processing || motivoCorto }"
            >
              {{ form.banear ? 'Rechazar y banear' : 'Rechazar pedido' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ===== Diálogo: banear cuenta ===== -->
    <div
      v-if="dialogo?.modo === 'banear'"
      class="fixed inset-0 bg-principal/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
      role="dialog"
      aria-modal="true"
      @click.self="cerrar"
    >
      <div class="bg-white rounded-3xl border-2 border-slate-200/90 max-w-md w-full p-7 space-y-4 shadow-2xl">
        <h3 class="text-lg font-extrabold text-principal">Banear a {{ dialogo.usuario.nombre }}</h3>
        <p class="text-sm text-gris-medio">No podrá iniciar sesión ni usar la API, y su sesión actual se cierra. Puedes reactivarla después.</p>

        <form @submit.prevent="enviarBaneo" class="space-y-4">
          <div>
            <label for="motivo-baneo" :class="claseLabel">Motivo del baneo</label>
            <textarea
              id="motivo-baneo"
              v-model="formBaneo.motivo"
              rows="3"
              maxlength="500"
              :placeholder="`Mínimo ${minMotivo} caracteres`"
              :class="claseInput"
            ></textarea>
            <span v-if="formBaneo.errors.motivo" class="block mt-1 text-xs font-semibold text-red-600">{{ formBaneo.errors.motivo }}</span>
          </div>
          <div class="flex gap-3">
            <button type="button" @click="cerrar" class="flex-1 py-2.5 bg-white hover:bg-slate-50 text-grafito text-sm font-bold rounded-xl border-2 border-slate-200 transition active:scale-95">
              Cancelar
            </button>
            <button
              type="submit"
              :disabled="formBaneo.processing || formBaneo.motivo.trim().length < minMotivo"
              class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-xl shadow-md transition active:scale-95"
              :class="{ 'opacity-50 cursor-not-allowed': formBaneo.processing || formBaneo.motivo.trim().length < minMotivo }"
            >
              Banear cuenta
            </button>
          </div>
        </form>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
