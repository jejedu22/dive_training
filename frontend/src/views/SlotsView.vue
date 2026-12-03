<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import { del, get, post, put } from '../api'
import { useAuth } from '../stores/auth'
import { useToast } from '../stores/toast'
import { WEEKDAYS, dateFr } from '../format'
import type { ClubSlot, Override, Pool, Section } from '../types'
import OverrideEditor from '../components/OverrideEditor.vue'
import LaneSectionsPicker from '../components/LaneSectionsPicker.vue'
import { chipStyle, tint } from '../colors'

const auth = useAuth(), toast = useToast()
const slots = ref<ClubSlot[]>([])
const pools = ref<Pool[]>([])
const sections = ref<Section[]>([])

const empty = () => ({ id: 0, label: '', weekdays: [] as number[], startTime: '20:00', endTime: '22:00', laneIds: [] as number[], validFrom: '', validUntil: '', needsDirector: true })
const form = ref(empty())
const showForm = ref(false)
const formError = ref('')
/** Plan d'occupation en cours d'édition : slotId -> { laneId: sectionId } */
const plans = ref<Record<number, Record<number, number[]>>>({}) // slotId -> laneId -> sections (vide = libre)

const allLaneIds = computed(() => pools.value.flatMap((p) => p.lanes.map((l) => l.id)))
const laneName = (id: number) => {
  for (const p of pools.value) for (const l of p.lanes) if (l.id === id) return `${p.name} · ${l.name}`
  return `#${id}`
}

async function load() {
  try {
    ;[slots.value, pools.value, sections.value] = await Promise.all([get<ClubSlot[]>('/slots'), get<Pool[]>('/pools'), get<Section[]>('/sections')])
    plans.value = Object.fromEntries(slots.value.map((s) => [s.id, Object.fromEntries(s.availableLaneIds.map((id) => [id, savedOf(s, id)]))]))
  } catch (e) {
    toast.error(e)
  }
}
onMounted(load)

function openNew() {
  form.value = { ...empty(), laneIds: [...allLaneIds.value] } // par défaut : tous les bassins
  formError.value = ''
  showForm.value = true
}
function edit(s: ClubSlot) {
  form.value = {
    id: s.id, label: s.label ?? '', weekdays: [...s.weekdays], startTime: s.startTime, endTime: s.endTime,
    laneIds: [...s.availableLaneIds],
    validFrom: s.validFrom ?? '', validUntil: s.validUntil ?? '', needsDirector: s.needsDirector,
  }
  formError.value = ''
  showForm.value = true
  setTimeout(() => document.getElementById('slot-form')?.scrollIntoView({ behavior: 'smooth' }))
}
/** Bassin coché = toutes ses lignes ouvertes ; décoché = aucune. */
function setPool(p: Pool, on: boolean) {
  const ids = p.lanes.map((l) => l.id)
  form.value.laneIds = on ? [...new Set([...form.value.laneIds, ...ids])] : form.value.laneIds.filter((id) => !ids.includes(id))
}
const openCount = (p: Pool, laneIds: number[]) => p.lanes.filter((l) => laneIds.includes(l.id)).length
/** Bassins d'un créneau et leurs lignes ouvertes, pour la carte : « Fosse (4 lignes) · Grand bassin (2/4) ». */
const poolsSummary = (s: ClubSlot) =>
  pools.value.map((p) => ({ p, n: openCount(p, s.availableLaneIds) })).filter((x) => x.n)
    .map(({ p, n }) => `${p.name} (${n === p.lanes.length ? `${n} ligne${n > 1 ? 's' : ''}` : `${n}/${p.lanes.length} lignes`})`).join(' · ')

async function save() {
  formError.value = ''
  const f = form.value
  if (!f.laneIds.length) {
    formError.value = 'Choisissez au moins un bassin disponible.'
    return
  }
  const body = {
    label: f.label, weekdays: f.weekdays, startTime: f.startTime, endTime: f.endTime, poolId: null,
    laneIds: f.laneIds, validFrom: f.validFrom || null, validUntil: f.validUntil || null, needsDirector: f.needsDirector,
  }
  try {
    if (f.id) await put(`/slots/${f.id}`, body)
    else await post('/slots', body)
    toast.ok(f.id ? 'Créneau modifié.' : 'Créneau ajouté.')
    showForm.value = false
    await load()
  } catch (e) {
    formError.value = (e as Error).message
  }
}
async function remove(s: ClubSlot) {
  if (!confirm(`Supprimer le créneau « ${s.description} » ?\nSes lignes disparaissent du planning.`)) return
  try {
    await del(`/slots/${s.id}`)
    toast.ok('Créneau supprimé.')
    await load()
  } catch (e) {
    toast.error(e)
  }
}
/** Sections enregistrées d'une ligne dans le plan habituel. */
const savedOf = (s: ClubSlot, laneId: number) => s.allocations.filter((a) => a.laneId === laneId).map((a) => a.sectionId)
async function savePlan(s: ClubSlot) {
  const plan = plans.value[s.id] ?? {}
  try {
    await put(`/slots/${s.id}/allocations`, { allocations: s.availableLaneIds.map((laneId) => ({ laneId, sectionIds: plan[laneId] ?? [] })) })
    toast.ok('Plan d\'occupation enregistré.')
    await load()
  } catch (e) {
    toast.error(e)
  }
}
const sameSet = (a: number[], b: number[]) => a.length === b.length && a.every((x) => b.includes(x))
const planDirty = (s: ClubSlot) => {
  const plan = plans.value[s.id] ?? {}
  return s.availableLaneIds.some((id) => !sameSet(plan[id] ?? [], savedOf(s, id)))
}
/** Lignes ouvertes d'un créneau regroupées par bassin (pour l'affichage). */
const lanesByPool = (s: ClubSlot) =>
  pools.value.map((p) => ({ pool: p, lanes: p.lanes.filter((l) => s.availableLaneIds.includes(l.id)) })).filter((g) => g.lanes.length)
// --- Exceptions au plan habituel
const ovOpen = ref(false)
const ovSlot = ref<ClubSlot | null>(null)
const ovEdit = ref<Override | null>(null)
function openOverride(s: ClubSlot, o: Override | null = null) {
  ovSlot.value = s
  ovEdit.value = o
  ovOpen.value = true
}
async function removeOverride(o: Override) {
  if (!confirm(`Supprimer l'exception « ${o.label ?? o.rule} » ?\nLe plan habituel s'appliquera de nouveau.`)) return
  try {
    await del(`/overrides/${o.id}`)
    toast.ok('Exception supprimée.')
    await load()
  } catch (e) {
    toast.error(e)
  }
}
/** Résumé d'une exception : « Fosse : Ligne 1, Ligne 2 → Apnée ; Ligne 3 → libérée ». */
function overrideSummary(o: Override) {
  if (o.cancelled) return 'Créneau annulé'
  const parts: string[] = []
  for (const p of pools.value) {
    const groups = new Map<string, string[]>()
    for (const l of p.lanes) {
      const rows = o.allocations.filter((x) => x.laneId === l.id)
      if (!rows.length) continue
      const names = rows.map((x) => x.section).filter(Boolean)
      const k = names.length ? `→ ${names.join(' + ')}` : '→ libérée'
      if (!groups.has(k)) groups.set(k, [])
      groups.get(k)!.push(l.name)
    }
    if (groups.size) parts.push(`${p.name} : ` + [...groups.entries()].map(([k, lanes]) => `${lanes.join(', ')} ${k}`).join(' ; '))
  }
  return parts.join(' — ')
}
const sectionColor = (id: number | undefined) => sections.value.find((x) => x.id === id)?.color
const validity = (s: ClubSlot) =>
  s.validFrom || s.validUntil ? [s.validFrom && `du ${dateFr(s.validFrom)}`, s.validUntil && `au ${dateFr(s.validUntil)}`].filter(Boolean).join(' ') : 'Toute l\'année'
</script>

<template>
  <div class="page-head">
    <div>
      <h1>Créneaux du club</h1>
      <p>Quand le club a la piscine, quelles lignes d'eau sont ouvertes, et à quelle section chacune est attribuée.</p>
    </div>
    <button v-if="auth.isReferent && !showForm" class="btn" @click="openNew"><AppIcon name="plus" /> Nouveau créneau</button>
  </div>

  <form v-if="showForm" id="slot-form" class="card form-card" @submit.prevent="save">
    <div class="card-head"><h2>{{ form.id ? 'Modifier le créneau' : 'Nouveau créneau' }}</h2>
      <button type="button" class="btn btn-ghost btn-icon" title="Fermer" @click="showForm = false"><AppIcon name="x" /></button></div>

    <div class="fields">
      <label class="field">Nom<input v-model="form.label" placeholder="ex. Entraînement adultes" /></label>
      <label class="field">De<input v-model="form.startTime" type="time" required /></label>
      <label class="field">À<input v-model="form.endTime" type="time" required /></label>
    </div>
    <div class="block">
      <div class="block-title">Jours</div>
      <div class="toggle-group">
        <label v-for="(d, i) in WEEKDAYS" :key="d" class="toggle" :class="{ on: form.weekdays.includes(i + 1) }"><input v-model="form.weekdays" type="checkbox" :value="i + 1" />{{ d }}</label>
      </div>
    </div>
    <div class="block">
      <div class="block-title">Bassins disponibles</div>
      <p v-if="!pools.length" class="muted">Aucun bassin : créez-les dans <router-link to="/pools">Bassins</router-link>.</p>
      <div class="pools">
        <div v-for="p in pools" :key="p.id" class="pool-card" :class="{ on: openCount(p, form.laneIds) > 0 }">
          <label class="check pool-check">
            <input type="checkbox" :checked="openCount(p, form.laneIds) > 0" :indeterminate.prop="openCount(p, form.laneIds) > 0 && openCount(p, form.laneIds) < p.lanes.length"
              @change="setPool(p, ($event.target as HTMLInputElement).checked)" />
            <strong>{{ p.name }}</strong>
            <small class="muted">{{ openCount(p, form.laneIds) === p.lanes.length ? `${p.lanes.length} ligne${p.lanes.length > 1 ? 's' : ''}` : `${openCount(p, form.laneIds)}/${p.lanes.length} lignes` }}</small>
          </label>
          <div v-if="openCount(p, form.laneIds) > 0" class="lane-pick">
            <label v-for="l in p.lanes" :key="l.id" class="toggle" :class="{ on: form.laneIds.includes(l.id) }"><input v-model="form.laneIds" type="checkbox" :value="l.id" />{{ l.name }}</label>
          </div>
        </div>
      </div>
      <p class="muted small" style="margin:.4rem 0 0">Décochez une ligne pour la fermer sur ce créneau. Une ligne ajoutée plus tard à un bassin entièrement ouvert sera ouverte automatiquement.</p>
    </div>
    <label class="check dp-need">
      <input v-model="form.needsDirector" type="checkbox" />
      <span><strong>Besoin d'un directeur de plongée (DP)</strong><br />
        <small class="muted">Décochez pour un créneau sans plongée en scaphandre (nage, apnée…) : il n'apparaît pas dans le planning des DP et n'entre pas dans la répartition.</small></span>
    </label>
    <div class="fields block">
      <label class="field">Valable à partir du<input v-model="form.validFrom" type="date" /></label>
      <label class="field">Jusqu'au<input v-model="form.validUntil" type="date" /></label>
    </div>
    <p class="muted" style="font-size:.85rem;margin:.4rem 0 0">Dates facultatives (ex. la saison). Vide = sans limite.</p>
    <div v-if="formError" class="alert alert-ko" style="margin-top:.75rem"><AppIcon name="alert" /> <span>{{ formError }}</span></div>
    <div class="row" style="margin-top:1rem">
      <button class="btn" :disabled="!form.weekdays.length"><AppIcon name="check" /> {{ form.id ? 'Enregistrer' : 'Ajouter' }}</button>
      <button type="button" class="btn btn-secondary" @click="showForm = false">Annuler</button>
    </div>
  </form>

  <div v-if="!slots.length && !showForm" class="card empty">
    <strong>Aucun créneau défini</strong>
    Créez les créneaux du club (jours, horaires, lignes ouvertes), puis répartissez les lignes entre les sections.
  </div>

  <div class="stack">
    <article v-for="s in slots" :key="s.id" class="card">
      <div class="card-head">
        <div>
          <h2>{{ s.label ?? 'Créneau club' }}</h2>
          <p class="row" style="gap:.35rem;margin-top:.35rem">
            <span v-for="d in s.weekdays" :key="d" class="chip chip-primary">{{ WEEKDAYS[d - 1] }}</span>
            <strong>{{ s.startTime }}–{{ s.endTime }}</strong> · <span>{{ validity(s) }}</span>
            <span class="chip" :class="s.needsDirector ? 'chip-dp' : ''" :title="s.needsDirector ? 'Un directeur de plongée est requis' : 'Pas de directeur de plongée'">{{ s.needsDirector ? 'DP requis' : 'Sans DP' }}</span>
          </p>
          <p class="muted small" style="margin:.3rem 0 0">Bassins : {{ poolsSummary(s) || 'aucun' }}</p>
        </div>
        <div v-if="auth.isReferent" class="row">
          <button class="btn btn-secondary btn-sm" @click="edit(s)"><AppIcon name="edit" :size="15" /> Modifier</button>
          <button class="btn btn-danger btn-sm btn-icon" title="Supprimer" @click="remove(s)"><AppIcon name="trash" :size="15" /></button>
        </div>
      </div>

      <div class="block-title">Plan d'occupation <small>— {{ s.availableLaneIds.length }} ligne{{ s.availableLaneIds.length > 1 ? 's' : '' }} ouverte{{ s.availableLaneIds.length > 1 ? 's' : '' }}</small></div>
      <p v-if="!s.availableLaneIds.length" class="muted">Aucune ligne ouverte.</p>
      <div class="plan">
        <template v-for="g in lanesByPool(s)" :key="g.pool.id">
          <div class="plan-pool">{{ g.pool.name }}</div>
          <div v-for="l in g.lanes" :key="l.id" class="plan-row">
            <span>{{ l.name }}</span>
            <LaneSectionsPicker v-if="auth.isReferent && plans[s.id]" v-model="plans[s.id][l.id]" :sections="sections" />
            <span v-else-if="savedOf(s, l.id).length" class="row" style="gap:.25rem">
              <span v-for="a in s.allocations.filter((x) => x.laneId === l.id)" :key="a.sectionId" class="chip" :style="chipStyle(a.color)">{{ a.section }}</span>
            </span>
            <span v-else class="chip chip-free">Libre</span>
          </div>
        </template>
      </div>
      <div v-if="auth.isReferent && planDirty(s)" class="row" style="margin-top:.75rem">
        <button class="btn btn-ok" @click="savePlan(s)"><AppIcon name="check" /> Enregistrer le plan</button>
        <button class="btn btn-secondary" @click="load">Annuler</button>
      </div>

      <div class="exceptions">
        <div class="block-title row" style="justify-content:space-between">
          <span>Exceptions <small>— dates où le plan habituel change</small></span>
          <button v-if="auth.isReferent" class="btn btn-secondary btn-sm" @click="openOverride(s)"><AppIcon name="plus" :size="15" /> Ajouter une exception</button>
        </div>
        <p v-if="!s.overrides.length" class="muted small">Aucune : le plan habituel s'applique à chaque occurrence.</p>
        <div v-for="o in s.overrides" :key="o.id" class="exception" :class="{ cancelled: o.cancelled }">
          <div>
            <strong>{{ o.label ?? (o.cancelled ? 'Annulation' : 'Exception') }}</strong>
            <span class="chip" :class="o.kind === 'monthly' ? 'chip-primary' : ''">{{ o.rule }}</span>
            <small v-if="o.kind === 'monthly' && (o.validFrom || o.validUntil)" class="muted">{{ o.validFrom ? `du ${dateFr(o.validFrom)}` : '' }} {{ o.validUntil ? `au ${dateFr(o.validUntil)}` : '' }}</small>
            <div class="muted small">{{ overrideSummary(o) }}</div>
          </div>
          <div v-if="auth.isReferent" class="row">
            <button class="btn btn-ghost btn-icon btn-sm" title="Modifier" @click="openOverride(s, o)"><AppIcon name="edit" :size="15" /></button>
            <button class="btn btn-ghost btn-icon btn-sm" title="Supprimer" @click="removeOverride(o)"><AppIcon name="trash" :size="15" /></button>
          </div>
        </div>
      </div>
    </article>
  </div>
  <OverrideEditor v-if="ovSlot" v-model="ovOpen" :slot="ovSlot" :pools="pools" :sections="sections" :override="ovEdit" @saved="load" />
  <p v-if="slots.length" class="muted" style="font-size:.85rem;margin-top:1rem">
    Le plan habituel s'applique à chaque occurrence du créneau. Les exceptions (règles mensuelles, dates) le modifient pour certaines dates ;
    un changement sur une seule date se fait aussi directement en cliquant sur une case du Planning.
  </p>
</template>

<style scoped>
.form-card { margin-bottom: 1rem; border-color: var(--primary-100) }
.block { margin-top: 1rem }
.block-title { font-size: .88rem; color: var(--muted); font-weight: 600; margin-bottom: .45rem }
.pools { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: .6rem }
.pool-card { border: 1px solid var(--line); border-radius: 10px; padding: .6rem .75rem; background: #fff }
.pool-card.on { border-color: var(--primary-100); background: var(--primary-50) }
.pool-check { gap: .5rem }
.pool-card .lane-pick { margin-top: .5rem }
.small { font-size: .85rem }
.lane-pick { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem }
.pool-name { min-width: 120px; justify-content: flex-start; color: var(--text) }
.plan { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: .35rem .9rem }
.plan-pool { grid-column: 1 / -1; font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); margin-top: .35rem }
.plan-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .3rem 0; border-bottom: 1px dashed var(--line) }
.plan-row select { min-width: 150px }
.plan-row select.set { font-weight: 600 }
.exceptions { margin-top: 1.1rem; padding-top: .9rem; border-top: 1px solid var(--line) }
.exception { display: flex; justify-content: space-between; align-items: flex-start; gap: .5rem; padding: .5rem .6rem; border-radius: 8px; background: #fbfaf3; border: 1px solid #efe6c4; margin-top: .4rem }
.exception.cancelled { background: var(--ko-50); border-color: #f2c4c4 }
.exception strong { margin-right: .4rem }
.small { font-size: .85rem }
.dp-need { display: flex; align-items: flex-start; gap: .55rem; margin-top: .9rem; padding: .6rem .75rem; border: 1px solid var(--line); border-radius: 10px; background: var(--bg) }
.dp-need input { margin-top: .2rem }
.chip-dp { background: #102a43; color: #fff }
</style>
