<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import AutoAssignDialog from '../components/AutoAssignDialog.vue'
import DirectorDialog from '../components/DirectorDialog.vue'
import { get } from '../api'
import { useAuth } from '../stores/auth'
import { useToast } from '../stores/toast'
import { dayShort, time } from '../format'
import type { DirectorDate, DirectorPlanning } from '../types'

/**
 * Planning des directeurs de plongée : toutes les dates d'activité d'une saison (septembre → août) et leur DP,
 * avec le nombre de dates par encadrant. Référents : inscrire un DP sur une date, répartition automatique.
 */
const auth = useAuth(), toast = useToast()

// saison sportive : 1er septembre → 31 août
const now = new Date()
const currentStart = now.getMonth() >= 8 ? now.getFullYear() : now.getFullYear() - 1
const season = ref(currentStart)
const seasons = [currentStart - 1, currentStart, currentStart + 1]
const from = computed(() => `${season.value}-09-01`)
const to = computed(() => `${season.value + 1}-08-31`)

const data = ref<DirectorPlanning | null>(null)
const loading = ref(false)
const filter = ref<'all' | 'none' | 'mine'>('all')
const hidePast = ref(true)

async function load() {
  loading.value = true
  try { data.value = await get<DirectorPlanning>(`/directors?from=${from.value}&to=${to.value}`) } catch (e) { toast.error(e) } finally { loading.value = false }
}
onMounted(load)
watch(season, load)

const isPast = (d: DirectorDate) => new Date(d.end) < new Date()
const upcoming = computed(() => (data.value?.dates ?? []).filter((d) => !isPast(d)))
const missing = computed(() => upcoming.value.filter((d) => !d.director).length)
const shown = computed(() => (data.value?.dates ?? []).filter((d) =>
  (!hidePast.value || !isPast(d))
  && (filter.value === 'all' || (filter.value === 'none' ? !d.director : d.director?.userId === auth.user?.id))))
/** Regroupement par mois. */
const months = computed(() => {
  const out: { key: string; label: string; items: DirectorDate[] }[] = []
  for (const d of shown.value) {
    const key = d.date.slice(0, 7)
    if (out.at(-1)?.key !== key) out.push({ key, label: new Date(`${d.date}T12:00:00`).toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }), items: [] })
    out.at(-1)!.items.push(d)
  }
  return out
})
const max = computed(() => Math.max(1, ...(data.value?.counts.map((c) => c.count) ?? [1])))
const mine = computed(() => (data.value?.dates ?? []).filter((d) => d.director?.userId === auth.user?.id && !isPast(d)).length)

const dp = ref<{ open: boolean; d: DirectorDate | null }>({ open: false, d: null })
const autoOpen = ref(false)
</script>

<template>
  <div class="page-head">
    <div>
      <h1>Planning des DP</h1>
      <p>Directeur de plongée de chaque date d'activité · saison {{ season }}–{{ season + 1 }}</p>
    </div>
    <div class="row">
      <select v-model.number="season" aria-label="Saison"><option v-for="y in seasons" :key="y" :value="y">Saison {{ y }}–{{ y + 1 }}</option></select>
      <button v-if="auth.isReferent" class="btn" @click="autoOpen = true"><AppIcon name="users" :size="16" /> Affecter les DP pour l'année</button>
    </div>
  </div>

  <div v-if="missing" class="alert alert-warn banner">
    <AppIcon name="alert" />
    <span><strong>{{ missing }} date{{ missing > 1 ? 's' : '' }} à venir sans directeur de plongée</strong> sur la saison.<template v-if="auth.isReferent"> « Affecter les DP pour l'année » les répartit équitablement.</template></span>
  </div>

  <div class="layout">
    <section class="dates">
      <div class="card filters">
        <div class="seg" role="tablist">
          <button :class="{ on: filter === 'all' }" @click="filter = 'all'">Toutes</button>
          <button :class="{ on: filter === 'none' }" @click="filter = 'none'">Sans DP ({{ missing }})</button>
          <button :class="{ on: filter === 'mine' }" @click="filter = 'mine'">Mes dates ({{ mine }})</button>
        </div>
        <label class="check"><input v-model="hidePast" type="checkbox" /> Masquer les dates passées</label>
      </div>

      <div v-if="loading && !data" class="card empty">Chargement…</div>
      <div v-else-if="!shown.length" class="card empty"><strong>Aucune date</strong>{{ data?.dates.length ? 'pour ce filtre.' : 'Aucun créneau du club sur cette saison.' }}</div>
      <div v-for="m in months" :key="m.key" class="card month">
        <h2>{{ m.label }}</h2>
        <component :is="auth.isReferent ? 'button' : 'div'" v-for="d in m.items" :key="d.slotId + d.date" class="line"
          :class="{ past: isPast(d), clickable: auth.isReferent, me: d.director?.userId === auth.user?.id }" @click="auth.isReferent && (dp = { open: true, d })">
          <span class="when"><strong>{{ dayShort(d.start) }}</strong> <span class="muted">{{ time(d.start) }}–{{ time(d.end) }} · {{ d.label }}</span></span>
          <span v-if="d.director" class="dp">
            {{ d.director.userId === auth.user?.id ? `Vous (${d.director.name})` : d.director.name }}<small v-if="d.director.level">&nbsp;{{ d.director.level }}</small>
            <small v-if="d.director.auto" class="auto" title="Affecté par la répartition automatique">auto</small>
          </span>
          <span v-else class="dp none">{{ auth.isReferent ? '+ DP à pourvoir' : 'DP à pourvoir' }}</span>
        </component>
      </div>
    </section>

    <aside class="card counts">
      <h2>Répartition</h2>
      <p class="muted small">Nombre de dates de DP sur la saison.</p>
      <div v-for="c in data?.counts ?? []" :key="c.userId" class="bar-row" :class="{ me: c.userId === auth.user?.id }">
        <span class="nm" :title="c.eligible ? '' : 'Case DP décochée'">{{ c.name }} <small class="muted">{{ c.level }}</small><small v-if="!c.eligible" class="muted"> · hors DP</small></span>
        <span class="bar"><span :style="{ width: (100 * c.count) / max + '%' }" /></span>
        <strong>{{ c.count }}</strong>
      </div>
      <p v-if="!data?.counts.length" class="muted small">Aucun encadrant DP : cochez la case « DP » dans Comptes.</p>
    </aside>
  </div>

  <DirectorDialog v-if="auth.isReferent" v-model="dp.open" :occurrence="dp.d" @saved="load" />
  <AutoAssignDialog v-if="auth.isReferent" v-model="autoOpen" :from="from" :to="to" @saved="load" />
</template>

<style scoped>
.small { font-size: .85rem }
.banner { align-items: center; margin-bottom: .75rem }
.layout { display: grid; grid-template-columns: 1fr 300px; gap: .9rem; align-items: start }
.filters { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1rem; padding: .6rem .8rem; margin-bottom: .6rem }
.seg { display: inline-flex; border: 1px solid var(--primary-100); border-radius: 8px; overflow: hidden }
.seg button { border: 0; background: var(--surface); font: inherit; font-size: .88rem; font-weight: 600; padding: .45rem .75rem; color: var(--primary); cursor: pointer; min-height: 38px }
.seg button.on { background: var(--primary); color: #fff }
.check { display: flex; align-items: center; gap: .45rem; font-size: .9rem }
.month { padding: .6rem .9rem; margin-bottom: .6rem }
.month h2 { font-size: .95rem; margin: .1rem 0 .3rem; text-transform: capitalize; color: var(--primary-600) }
.line { display: flex; align-items: center; justify-content: space-between; gap: .75rem; width: 100%; padding: .5rem .3rem; border: 0; border-top: 1px solid var(--line); background: none; font: inherit; color: inherit; text-align: left }
.line.clickable { cursor: pointer } .line.clickable:hover { background: var(--primary-50) }
.line.past { opacity: .55 }
.line.me { background: #f1f8ff }
.when strong::first-letter { text-transform: uppercase }
.dp { flex: none; padding: .2rem .65rem; border-radius: 99px; background: var(--primary-50); color: var(--primary-600); font-weight: 700; font-size: .85rem; white-space: nowrap }
.dp small { font-size: .7rem; opacity: .75 }
.dp .auto { margin-left: .3rem; padding: 0 .35rem; border-radius: 99px; background: #fff; opacity: 1; color: var(--muted) }
.me .dp { background: var(--primary); color: #fff }
.dp.none { background: #fff8e6; color: #7a4e00; box-shadow: inset 0 0 0 1px #f0c36b }
.counts { position: sticky; top: calc(var(--header-h) + .75rem) }
.counts h2 { font-size: 1rem; margin: 0 }
.bar-row { display: grid; grid-template-columns: 1fr 70px 1.6em; align-items: center; gap: .5rem; font-size: .86rem; padding: .25rem 0 }
.bar-row.me { font-weight: 700 }
.nm { overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
.bar { height: 8px; background: #e5ebf0; border-radius: 99px; overflow: hidden }
.bar span { display: block; height: 100%; background: var(--primary) }
@media (max-width: 860px) {
  .layout { grid-template-columns: 1fr }
  .counts { position: static; order: -1 }
  .line { flex-wrap: wrap }
}
</style>
