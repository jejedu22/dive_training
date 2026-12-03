<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppDialog from './AppDialog.vue'
import AppIcon from './AppIcon.vue'
import { get, put } from '../api'
import { useToast } from '../stores/toast'
import { dayLong, time } from '../format'
import type { PlanningOccurrence } from '../types'

/** Inscription du directeur de plongée d'une date (référents) : encadrants E1 et plus, répétition possible. */
const open = defineModel<boolean>({ required: true })
const props = defineProps<{ occurrence: Pick<PlanningOccurrence, 'slotId' | 'date' | 'start' | 'end' | 'label' | 'director'> | null }>()
const emit = defineEmits<{ saved: [] }>()
const toast = useToast()

type Eligible = { id: number; name: string; level: string }
const eligible = ref<Eligible[]>([])
const form = ref({ userId: 0, note: '', repeat: false, until: '' })
const busy = ref(false)
const error = ref('')

const weekdayName = computed(() => (props.occurrence ? new Date(props.occurrence.start).toLocaleDateString('fr-FR', { weekday: 'long' }) : ''))
/** Fin de répétition par défaut : 3 mois plus tard. */
function plusMonths(ymd: string, n: number) {
  const d = new Date(`${ymd}T12:00:00`)
  d.setMonth(d.getMonth() + n)
  return d.toISOString().slice(0, 10)
}
watch(open, async (o) => {
  if (!o || !props.occurrence) return
  const dp = props.occurrence.director
  form.value = { userId: dp?.userId ?? 0, note: dp?.note ?? '', repeat: false, until: plusMonths(props.occurrence.date, 3) }
  error.value = ''
  try { eligible.value = await get<Eligible[]>('/directors/eligible') } catch (e) { toast.error(e) }
}, { immediate: true })

async function save(remove = false) {
  if (!props.occurrence) return
  error.value = ''
  busy.value = true
  try {
    const r = await put<{ repeated: number }>(`/slots/${props.occurrence.slotId}/dates/${props.occurrence.date}/director`,
      remove ? { userId: null } : { userId: form.value.userId, note: form.value.note || null, repeatUntil: form.value.repeat ? form.value.until : null })
    toast.ok(remove ? 'Directeur de plongée retiré.' : r.repeated ? `DP inscrit sur cette date et ${r.repeated} autre${r.repeated > 1 ? 's' : ''}.` : 'Directeur de plongée inscrit.')
    open.value = false
    emit('saved')
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppDialog v-model="open" title="Directeur de plongée">
    <template v-if="occurrence">
      <p class="sub">{{ dayLong(occurrence.start) }} · {{ time(occurrence.start) }}–{{ time(occurrence.end) }} · {{ occurrence.label }}</p>
      <div v-if="occurrence.director" class="cur">
        <strong>{{ occurrence.director.name }}</strong> <span class="muted">· {{ occurrence.director.level }}</span>
        <small class="muted">Inscrit{{ occurrence.director.assignedBy ? ` par ${occurrence.director.assignedBy}` : '' }}{{ occurrence.director.assignedAt ? ` le ${new Date(occurrence.director.assignedAt).toLocaleDateString('fr-FR')}` : '' }}<template v-if="occurrence.director.note"> · « {{ occurrence.director.note }} »</template></small>
      </div>
      <div v-else class="cur none"><AppIcon name="alert" :size="16" /> Aucun DP inscrit pour cette date.</div>

      <form id="dp-form" class="stack" style="gap:.6rem" @submit.prevent="save()">
        <label class="field">{{ occurrence.director ? 'Remplacer par' : 'Inscrire' }}
          <select v-model.number="form.userId" required>
            <option :value="0" disabled>— Choisir un encadrant —</option>
            <option v-for="u in eligible" :key="u.id" :value="u.id">{{ u.name }} — {{ u.level }}</option>
          </select>
        </label>
        <p v-if="!eligible.length" class="muted small">Aucun encadrant de niveau E1 ou plus : renseignez les niveaux dans Comptes.</p>
        <label class="field">Note <small>(facultatif)</small><input v-model="form.note" maxlength="160" placeholder="ex. arrivée 19h45 pour l'ouverture" /></label>
        <label class="check"><input v-model="form.repeat" type="checkbox" /> Inscrire aussi tous les <strong>{{ weekdayName }}s</strong> sans DP jusqu'au</label>
        <input v-if="form.repeat" v-model="form.until" type="date" :min="occurrence.date" required class="until" />
      </form>
      <div v-if="error" class="alert alert-ko" style="margin-top:.75rem"><AppIcon name="alert" /> <span>{{ error }}</span></div>
    </template>
    <template #actions>
      <button v-if="occurrence?.director" type="button" class="btn btn-danger" :disabled="busy" @click="save(true)">Retirer le DP</button>
      <span class="spacer" />
      <button type="button" class="btn btn-ghost" @click="open = false">Annuler</button>
      <button class="btn" form="dp-form" :disabled="busy || !form.userId"><AppIcon name="check" /> Enregistrer</button>
    </template>
  </AppDialog>
</template>

<style scoped>
.sub { margin: -.4rem 0 .8rem; color: var(--muted) }
.sub::first-letter { text-transform: uppercase }
.cur { display: flex; flex-wrap: wrap; align-items: baseline; gap: .3rem; padding: .6rem .75rem; border: 1px solid var(--line); border-radius: 10px; margin-bottom: .8rem }
.cur small { flex-basis: 100% }
.cur.none { align-items: center; background: #fff8e6; color: #7a4e00; border-color: #f0c36b; border-style: dashed }
.small { font-size: .85rem }
.check { display: flex; align-items: center; gap: .45rem; flex-wrap: wrap }
.until { max-width: 12em; margin-left: 1.9rem }
.spacer { flex: 1 }
</style>
