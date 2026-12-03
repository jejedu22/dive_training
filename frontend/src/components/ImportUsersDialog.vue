<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import AppDialog from './AppDialog.vue'
import AppIcon from './AppIcon.vue'
import { post } from '../api'
import { useToast } from '../stores/toast'
import { readTable } from '../sheet'
import { useAuth } from '../stores/auth'

/**
 * Import de comptes encadrants depuis un fichier CSV ou Excel (.xlsx), en 3 étapes :
 * fichier et colonnes → vérification (rien n'est enregistré) → import, avec les mots de passe provisoires à transmettre.
 */
const open = defineModel<boolean>({ required: true })
const emit = defineEmits<{ imported: [] }>()
const toast = useToast(), auth = useAuth()

type Field = 'email' | 'lastName' | 'firstName' | 'name' | 'phone' | 'level' | 'role' | 'tsi' | 'dp' | 'sections'
const FIELDS: { key: Field; label: string; aliases: string[] }[] = [
  { key: 'email', label: 'E-mail *', aliases: ['email', 'e-mail', 'mail', 'courriel', 'adresse mail', 'adresse e-mail'] },
  { key: 'lastName', label: 'Nom', aliases: ['nom', 'nom de famille', 'last name', 'lastname'] },
  { key: 'firstName', label: 'Prénom', aliases: ['prenom', 'first name', 'firstname'] },
  { key: 'name', label: 'Nom complet', aliases: ['nom complet', 'nom et prenom', 'prenom nom', 'nom prenom', 'name', 'identite'] },
  { key: 'phone', label: 'Téléphone', aliases: ['telephone', 'tel', 'portable', 'mobile', 'phone', 'gsm'] },
  { key: 'level', label: 'Niveau (E1 à E4)', aliases: ['niveau', 'niveau encadrement', 'niveau d encadrement', 'encadrement', 'level', 'qualification'] },
  { key: 'role', label: 'Droits', aliases: ['role', 'roles', 'fonction', 'droits', 'droit'] },
  { key: 'tsi', label: 'TSI', aliases: ['tsi', 'tuteur', 'tuteur de stage'] },
  { key: 'dp', label: 'DP (oui/non)', aliases: ['dp', 'directeur de plongee', 'directeur plongee'] },
  { key: 'sections', label: 'Sections', aliases: ['sections', 'section', 'groupes', 'groupe'] },
]
type Result = { line: number; email: string | null; name: string | null; action: 'create' | 'join' | 'update' | 'skip' | 'error'; messages: string[]; password: string | null }

const step = ref<1 | 2 | 3>(1)
const fileName = ref('')
const header = ref<string[]>([])
const data = ref<string[][]>([])
const map = ref<Record<Field, number>>({} as Record<Field, number>)
const update = ref(false)
const busy = ref(false)
const progress = ref(0)
const error = ref('')
const check = ref<Result[]>([])
const done = ref<Result[]>([])

// fenêtre fermée par erreur après l'import : les identifiants restent affichés à la réouverture, jusqu'à « Nouvel import »
watch(open, (o) => { if (o && !(step.value === 3 && created.value.length)) reset() })
function reset() {
  step.value = 1; fileName.value = ''; header.value = []; data.value = []; check.value = []; done.value = []; error.value = ''; update.value = false
}
const norm = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()

async function onFile(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  if (!f) return
  error.value = ''
  try {
    const rows = await readTable(f)
    if (rows.length < 2) throw new Error('Le fichier doit contenir une ligne d\'en-têtes puis au moins une personne.')
    fileName.value = f.name
    header.value = rows[0]
    data.value = rows.slice(1)
    // correspondance automatique des colonnes d'après les en-têtes
    const m = {} as Record<Field, number>
    for (const fd of FIELDS) m[fd.key] = header.value.findIndex((h) => fd.aliases.map(norm).includes(norm(h)))
    if (m.name >= 0 && (m.lastName === m.name)) m.lastName = -1
    map.value = m
  } catch (e) {
    error.value = (e as Error).message
  }
  ;(ev.target as HTMLInputElement).value = ''
}

const cell = (r: string[], f: Field) => (map.value[f] >= 0 ? (r[map.value[f]] ?? '').trim() : '')
const rowsOut = computed(() => data.value.map((r, i) => ({
  line: i + 2,
  email: cell(r, 'email'),
  name: cell(r, 'name') || [cell(r, 'firstName'), cell(r, 'lastName')].filter(Boolean).join(' '),
  phone: cell(r, 'phone'), level: cell(r, 'level'), role: cell(r, 'role'), tsi: cell(r, 'tsi'), dp: cell(r, 'dp'), sections: cell(r, 'sections'),
})))
const mappingOk = computed(() => map.value.email >= 0 && (map.value.name >= 0 || map.value.lastName >= 0 || map.value.firstName >= 0))

async function send(dryRun: boolean, batch: number): Promise<Result[]> {
  const out: Result[] = []
  const rows = rowsOut.value
  progress.value = 0
  for (let i = 0; i < rows.length; i += batch) {
    const r = await post<{ results: Result[] }>('/users/import', { rows: rows.slice(i, i + batch), update: update.value, dryRun })
    out.push(...r.results)
    progress.value = Math.min(rows.length, i + batch)
  }
  return out
}
async function verify() {
  busy.value = true; error.value = ''
  try { check.value = await send(true, 50); step.value = 2 } catch (e) { error.value = (e as Error).message } finally { busy.value = false }
}
async function run() {
  busy.value = true; error.value = ''
  try {
    // lots de 20 : le hachage des mots de passe prend du temps
    done.value = await send(false, 20)
    step.value = 3
    const n = done.value.filter((r) => r.action === 'create').length, u = done.value.filter((r) => r.action === 'update').length
    toast.ok(`${n} compte${n > 1 ? 's' : ''} créé${n > 1 ? 's' : ''}${u ? `, ${u} mis à jour` : ''}.`)
    emit('imported')
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    busy.value = false
  }
}
const counts = (list: Result[]) => ({
  create: list.filter((r) => r.action === 'create' || r.action === 'join').length, update: list.filter((r) => r.action === 'update').length,
  skip: list.filter((r) => r.action === 'skip').length, error: list.filter((r) => r.action === 'error').length,
})
const c = computed(() => counts(check.value))
const ACTION = { create: 'Création', join: 'Ajout au club', update: 'Mise à jour', skip: 'Ignorée', error: 'Erreur' } as const
const created = computed(() => done.value.filter((r) => r.action === 'create' && r.password))

// --- Identifiants des comptes créés (affichés une seule fois)
const credentialsCsv = () => '﻿Nom;E-mail;Mot de passe provisoire\r\n' + created.value.map((r) => [r.name, r.email, r.password].map((x) => `"${(x ?? '').replace(/"/g, '""')}"`).join(';')).join('\r\n')
function downloadCredentials() {
  const url = URL.createObjectURL(new Blob([credentialsCsv()], { type: 'text/csv;charset=utf-8' }))
  Object.assign(document.createElement('a'), { href: url, download: 'identifiants-dive-training.csv' }).click()
  setTimeout(() => URL.revokeObjectURL(url), 5000)
}
async function copyCredentials() {
  const text = created.value.map((r) => `${r.name} — ${r.email} — ${r.password}`).join('\n') + `\n\nConnexion : ${location.origin} (mot de passe à changer dans « Mon compte »)`
  try { await navigator.clipboard.writeText(text); toast.ok('Identifiants copiés.') } catch { toast.show('Copie impossible : téléchargez le fichier.', 'info') }
}
function downloadTemplate() {
  const csv = '\uFEFFNom;Prénom;E-mail;Téléphone;Niveau;Droits;TSI;DP;Sections\r\n'
    + 'Dubois;Claire;claire.dubois@exemple.fr;06 12 34 56 78;E4;Planning + Pédagogie;oui;oui;"Niveau 1, Niveau 2"\r\n'
    + 'Leroy;Marc;marc.leroy@exemple.fr;;E1;Encadrant;non;non;Apnée\r\n'
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
  Object.assign(document.createElement('a'), { href: url, download: 'modele-import-comptes.csv' }).click()
  setTimeout(() => URL.revokeObjectURL(url), 5000)
}
const passwordsGone = () => !(step.value === 3 && created.value.length) || confirm('Les mots de passe provisoires ne seront plus affichés. Les avez-vous copiés ou téléchargés ?')
function close() {
  if (!passwordsGone()) return
  reset()
  open.value = false
}
function newImport() {
  if (passwordsGone()) reset()
}
</script>

<template>
  <AppDialog v-model="open" title="Importer des comptes">
    <!-- 1. Fichier et colonnes -->
    <template v-if="step === 1">
      <p v-if="auth.user?.club" class="small target">Les comptes sont ajoutés au club <strong>{{ auth.user.club.name }}</strong>. Une personne déjà inscrite dans un autre club y est simplement rattachée.</p>
      <p class="muted small">Fichier <strong>CSV</strong> ou <strong>Excel (.xlsx)</strong> : une ligne d'en-têtes, puis une personne par ligne. Colonnes reconnues : nom, prénom (ou nom complet), e-mail, téléphone, niveau (E1 à E4, initiateur, MF1, MF2), droits (encadrant, planning, pédagogie, administrateur, consultation — plusieurs séparés par « + »), TSI (oui/non), DP (oui/non), sections (séparées par des virgules).</p>
      <div class="row">
        <label class="btn btn-secondary file"><AppIcon name="download" :size="16" style="transform:rotate(180deg)" /> Choisir un fichier
          <input type="file" accept=".csv,.xlsx,.txt,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" @change="onFile" /></label>
        <button type="button" class="btn btn-ghost btn-sm" @click="downloadTemplate">Télécharger un modèle</button>
      </div>
      <template v-if="data.length">
        <p class="small"><strong>{{ fileName }}</strong> · {{ data.length }} ligne{{ data.length > 1 ? 's' : '' }}</p>
        <h3 class="sub">Colonnes</h3>
        <div class="mapping">
          <label v-for="f in FIELDS" :key="f.key" class="field small">{{ f.label }}
            <select v-model.number="map[f.key]"><option :value="-1">— aucune —</option><option v-for="(h, i) in header" :key="i" :value="i">{{ h || `Colonne ${i + 1}` }}</option></select>
          </label>
        </div>
        <p v-if="!mappingOk" class="small warn">Indiquez au moins la colonne de l'e-mail et celle du nom.</p>
        <h3 class="sub">Aperçu</h3>
        <div class="scroll">
          <table class="preview">
            <thead><tr><th>Ligne</th><th>Nom</th><th>E-mail</th><th>Tél.</th><th>Niveau</th><th>Droits</th><th>TSI</th><th>DP</th><th>Sections</th></tr></thead>
            <tbody><tr v-for="r in rowsOut.slice(0, 5)" :key="r.line"><td>{{ r.line }}</td><td>{{ r.name }}</td><td>{{ r.email }}</td><td>{{ r.phone }}</td><td>{{ r.level }}</td><td>{{ r.role }}</td><td>{{ r.tsi }}</td><td>{{ r.dp }}</td><td>{{ r.sections }}</td></tr></tbody>
          </table>
        </div>
        <p v-if="rowsOut.length > 5" class="muted small">… et {{ rowsOut.length - 5 }} autre{{ rowsOut.length - 5 > 1 ? 's' : '' }}.</p>
        <label class="check"><input v-model="update" type="checkbox" /> Mettre à jour les comptes existants (même e-mail) : nom, téléphone, niveau, TSI, DP, droits, sections ajoutées</label>
      </template>
    </template>

    <!-- 2. Vérification -->
    <template v-else-if="step === 2">
      <p class="small">Vérification terminée, <strong>rien n'a encore été enregistré</strong> :</p>
      <p class="counts">
        <span class="chip chip-ok">{{ c.create }} création{{ c.create > 1 ? 's' : '' }}</span>
        <span v-if="c.update" class="chip chip-primary">{{ c.update }} mise{{ c.update > 1 ? 's' : '' }} à jour</span>
        <span v-if="c.skip" class="chip">{{ c.skip }} ignorée{{ c.skip > 1 ? 's' : '' }} (compte existant)</span>
        <span v-if="c.error" class="chip chip-ko">{{ c.error }} erreur{{ c.error > 1 ? 's' : '' }}</span>
      </p>
      <div class="scroll results">
        <div v-for="r in check" :key="r.line" class="res" :class="r.action">
          <span class="chip mini" :class="{ 'chip-ok': r.action === 'create', 'chip-primary': r.action === 'update', 'chip-ko': r.action === 'error' }">{{ ACTION[r.action] }}</span>
          <span class="who"><small class="muted">L{{ r.line }}</small> {{ r.name || '—' }} <span class="muted">{{ r.email }}</span>
            <small v-for="m in r.messages" :key="m" class="msg" :class="{ err: r.action === 'error' }">{{ m }}</small></span>
        </div>
      </div>
      <p v-if="c.error" class="small muted">Les lignes en erreur ne seront pas importées : corrigez le fichier et recommencez, ou importez les autres maintenant.</p>
    </template>

    <!-- 3. Résultat et identifiants -->
    <template v-else>
      <p class="small"><strong>{{ counts(done).create }}</strong> compte{{ counts(done).create > 1 ? 's' : '' }} créé{{ counts(done).create > 1 ? 's' : '' }}<template v-if="counts(done).update">, <strong>{{ counts(done).update }}</strong> mis à jour</template>.</p>
      <template v-if="created.length">
        <div class="alert alert-warn small"><AppIcon name="alert" :size="16" /> <span>Mots de passe provisoires : <strong>affichés une seule fois</strong>. Copiez-les ou téléchargez-les pour les transmettre ; chacun le changera dans « Mon compte ».</span></div>
        <div class="scroll results">
          <div v-for="r in created" :key="r.line" class="res"><span class="who">{{ r.name }} <span class="muted">{{ r.email }}</span></span><code>{{ r.password }}</code></div>
        </div>
        <div class="row" style="margin-top:.5rem">
          <button class="btn btn-secondary btn-sm" @click="copyCredentials">Copier</button>
          <button class="btn btn-secondary btn-sm" @click="downloadCredentials"><AppIcon name="download" :size="15" /> Télécharger (CSV)</button>
        </div>
      </template>
    </template>

    <div v-if="error" class="alert alert-ko" style="margin-top:.75rem"><AppIcon name="alert" /> <span>{{ error }}</span></div>
    <p v-if="busy" class="small muted">{{ step === 1 ? 'Vérification' : 'Import' }}… {{ progress }}/{{ rowsOut.length }}</p>

    <template #actions>
      <template v-if="step === 1">
        <button type="button" class="btn btn-ghost" @click="open = false">Annuler</button>
        <button class="btn" :disabled="!data.length || !mappingOk || busy" @click="verify"><AppIcon name="check" /> Vérifier</button>
      </template>
      <template v-else-if="step === 2">
        <button type="button" class="btn btn-ghost" :disabled="busy" @click="step = 1">Retour</button>
        <button class="btn" :disabled="busy || !(c.create + c.update)" @click="run"><AppIcon name="check" /> Importer {{ c.create + c.update }} compte{{ c.create + c.update > 1 ? 's' : '' }}</button>
      </template>
      <template v-else>
        <button class="btn btn-ghost" @click="newImport">Nouvel import</button>
        <button class="btn" @click="close">Terminer</button>
      </template>
    </template>
  </AppDialog>
</template>

<style scoped>
.small { font-size: .85rem }
.target { margin: 0 0 .5rem; padding: .5rem .7rem; border-radius: 8px; background: var(--primary-50); color: var(--primary-600) }
.file { position: relative; overflow: hidden; cursor: pointer }
.file input { position: absolute; inset: 0; opacity: 0; cursor: pointer }
.sub { font-size: .9rem; margin: .9rem 0 .4rem }
.mapping { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: .4rem .6rem }
.warn { color: var(--warn) }
.scroll { overflow: auto; max-height: 38vh; border: 1px solid var(--line); border-radius: 8px }
.preview { border-collapse: collapse; font-size: .78rem; width: 100% }
.preview th, .preview td { padding: .3rem .45rem; border-bottom: 1px solid var(--line); text-align: left; white-space: nowrap }
.preview th { background: var(--bg); color: var(--muted) }
.check { display: flex; align-items: flex-start; gap: .5rem; margin-top: .8rem; font-size: .88rem }
.counts { display: flex; flex-wrap: wrap; gap: .3rem }
.results { padding: 0 .5rem }
.res { display: flex; align-items: flex-start; gap: .5rem; padding: .4rem 0; border-bottom: 1px dashed var(--line); font-size: .86rem }
.res:last-child { border-bottom: 0 }
.res .who { flex: 1; display: flex; flex-wrap: wrap; gap: .1rem .4rem; min-width: 0 }
.msg { flex-basis: 100%; color: var(--muted) } .msg.err { color: var(--ko) }
.mini { font-size: .7rem; min-width: 6.5em; justify-content: center }
code { font-size: .85rem; background: var(--bg); padding: .1rem .4rem; border-radius: 6px; user-select: all }
</style>
