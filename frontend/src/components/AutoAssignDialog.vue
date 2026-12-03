<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppDialog from './AppDialog.vue'
import AppIcon from './AppIcon.vue'
import { get, post } from '../api'
import { useToast } from '../stores/toast'
import { dayShort, time } from '../format'

/**
 * Répartition automatique et équitable des directeurs de plongée sur une période :
 * choix des encadrants (case « DP » dans Comptes), aperçu de la répartition, puis enregistrement.
 * Les inscriptions faites à la main sont toujours conservées.
 */
const open = defineModel<boolean>({ required: true })
const props = defineProps<{ from: string; to: string }>()
const emit = defineEmits<{ saved: [] }>()
const toast = useToast()

type Eligible = { id: number; name: string; level: string }
type Preview = { assignments: { slotId: number; label: string; date: string; start: string; userId: number; name: string; replaced: string | null }[]; counts: { userId: number; name: string; level: string; count: number }[] }
const eligible = ref<Eligible[]>([])
const form = ref({ from: '', to: '', userIds: [] as number[], mode: 'fill' as 'fill' | 'redistribute' })
const preview = ref<Preview | null>(null)
const busy = ref(false)
const error = ref('')

watch(open, async (o) => {
  if (!o) return
  preview.value = null
  error.value = ''
  const today = new Date().toISOString().slice(0, 10)
  form.value = { ...form.value, from: props.from < today ? today : props.from, to: props.to }
  try {
    eligible.value = await get<Eligible[]>('/directors/eligible')
    form.value.userIds = eligible.value.map((u) => u.id)
  } catch (e) {
    toast.error(e)
  }
}, { immediate: true })
watch(form, () => (preview.value = null), { deep: true })

const allChecked = computed(() => eligible.value.length > 0 && form.value.userIds.length === eligible.value.length)
const toggleAll = () => (form.value.userIds = allChecked.value ? [] : eligible.value.map((u) => u.id))
const max = computed(() => Math.max(1, ...(preview.value?.counts.map((c) => c.count) ?? [1])))

async function run(dryRun: boolean) {
  error.value = ''
  busy.value = true
  try {
    const r = await post<Preview>('/directors/auto', { ...form.value, dryRun })
    if (dryRun) {
      preview.value = r
    } else {
      toast.ok(`${r.assignments.length} date${r.assignments.length > 1 ? 's' : ''} affectée${r.assignments.length > 1 ? 's' : ''}.`)
      open.value = false
      emit('saved')
    }
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppDialog v-model="open" title="Affecter les DP">
    <p class="muted small">Les dates sans directeur de plongée sont réparties <strong>équitablement</strong> entre les encadrants choisis : à chaque date, celui qui a le moins de dates sur la période, en espaçant ses passages. Les DP inscrits à la main sont conservés et comptés.</p>
    <div class="fields">
      <label class="field">Du<input v-model="form.from" type="date" required /></label>
      <label class="field">Au<input v-model="form.to" type="date" required /></label>
    </div>

    <h3 class="sub">Encadrants <small class="muted">({{ form.userIds.length }}/{{ eligible.length }})</small>
      <button v-if="eligible.length" type="button" class="btn btn-ghost btn-sm" @click="toggleAll">{{ allChecked ? 'Tout décocher' : 'Tout cocher' }}</button></h3>
    <p v-if="!eligible.length" class="alert alert-warn small"><AppIcon name="alert" :size="16" /> <span>Aucun encadrant DP : cochez la case « DP » (et le niveau E1 à E4) dans <router-link to="/users" @click="open = false">Comptes</router-link>.</span></p>
    <div class="people">
      <label v-for="u in eligible" :key="u.id" class="check"><input v-model="form.userIds" type="checkbox" :value="u.id" /> {{ u.name }} <small class="muted">{{ u.level }}</small></label>
    </div>

    <h3 class="sub">Dates déjà affectées automatiquement</h3>
    <label class="check"><input v-model="form.mode" type="radio" value="fill" /> Les garder : compléter seulement les dates sans DP</label>
    <label class="check"><input v-model="form.mode" type="radio" value="redistribute" /> Les répartir à nouveau (ex. un encadrant ajouté ou retiré)</label>

    <template v-if="preview">
      <h3 class="sub">Aperçu : {{ preview.assignments.length }} date{{ preview.assignments.length > 1 ? 's' : '' }} à affecter</h3>
      <p v-if="!preview.assignments.length" class="muted small">Toutes les dates de la période ont déjà un DP.</p>
      <div v-else class="bars">
        <div v-for="c in preview.counts" :key="c.userId" class="bar-row">
          <span class="nm">{{ c.name }}</span>
          <span class="bar"><span :style="{ width: (100 * c.count) / max + '%' }" /></span>
          <strong>{{ c.count }}</strong>
        </div>
        <p class="muted small">Total de dates par encadrant sur la période, inscriptions manuelles comprises.</p>
        <details>
          <summary class="small">Voir les dates</summary>
          <ul class="list small">
            <li v-for="a in preview.assignments" :key="a.slotId + a.date"><span class="d">{{ dayShort(a.start) }} {{ time(a.start) }}</span> {{ a.name }}<small v-if="a.replaced && a.replaced !== a.name" class="muted"> (au lieu de {{ a.replaced }})</small></li>
          </ul>
        </details>
      </div>
    </template>
    <div v-if="error" class="alert alert-ko" style="margin-top:.75rem"><AppIcon name="alert" /> <span>{{ error }}</span></div>

    <template #actions>
      <button type="button" class="btn btn-ghost" @click="open = false">Annuler</button>
      <button v-if="!preview" class="btn" :disabled="busy || !form.userIds.length || !form.from || !form.to" @click="run(true)"><AppIcon name="check" /> Aperçu</button>
      <button v-else class="btn" :disabled="busy || !preview.assignments.length" @click="run(false)"><AppIcon name="check" /> Affecter {{ preview.assignments.length }} date{{ preview.assignments.length > 1 ? 's' : '' }}</button>
    </template>
  </AppDialog>
</template>

<style scoped>
.small { font-size: .85rem }
.sub { font-size: .92rem; margin: 1rem 0 .4rem; display: flex; align-items: center; gap: .5rem }
.people { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: .25rem .75rem }
.check { display: flex; align-items: center; gap: .45rem; padding: .15rem 0 }
.bars { display: flex; flex-direction: column; gap: .35rem }
.bar-row { display: grid; grid-template-columns: 9em 1fr 2em; align-items: center; gap: .5rem; font-size: .88rem }
.nm { overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
.bar { height: 10px; background: #e5ebf0; border-radius: 99px; overflow: hidden }
.bar span { display: block; height: 100%; background: var(--primary) }
.list { max-height: 30vh; overflow-y: auto; padding-left: 1rem; margin: .4rem 0 0 }
.list .d { display: inline-block; min-width: 9.5em; font-weight: 600 }
.list .d::first-letter { text-transform: uppercase }
</style>
