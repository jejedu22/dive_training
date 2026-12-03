<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import AppDialog from '../components/AppDialog.vue'
import { del, get, post, put } from '../api'
import { useAuth } from '../stores/auth'
import { useToast } from '../stores/toast'
import { generatePassword } from '../format'
import type { ClubInfo, ClubRequest } from '../types'

/** Clubs (super administrateur) : chaque club est indépendant ; à sa création, il reçoit une copie des cursus de référence. */
const auth = useAuth(), toast = useToast()
const clubs = ref<ClubInfo[]>([])
const loaded = ref(false)
const showArchived = ref(false)
const load = async () => {
  try { clubs.value = await get<ClubInfo[]>('/clubs') } catch (e) { toast.error(e) } finally { loaded.value = true }
}
onMounted(() => { load(); loadRequests() })

// --- Demandes de création (formulaire public /demande-club)
const requests = ref<ClubRequest[]>([])
const showHandled = ref(false)
const pending = computed(() => requests.value.filter((r) => r.status === 'new'))
const STATUS = { new: 'en attente', accepted: 'acceptée', rejected: 'refusée' } as const
async function loadRequests() {
  try { requests.value = await get<ClubRequest[]>('/clubs/requests') } catch (e) { toast.error(e) }
}
async function setRequest(r: ClubRequest, status: 'new' | 'rejected') {
  try { await put(`/clubs/requests/${r.id}`, { status }); toast.ok(status === 'rejected' ? 'Demande refusée.' : 'Demande remise en attente.'); await loadRequests() } catch (e) { toast.error(e) }
}
async function removeRequest(r: ClubRequest) {
  if (!confirm(`Supprimer la demande de ${r.contactName} (${r.clubName}) ? Ses coordonnées seront effacées.`)) return
  try { await del(`/clubs/requests/${r.id}`); toast.ok('Demande supprimée.'); await loadRequests() } catch (e) { toast.error(e) }
}
/** Accepter : formulaire « Nouveau club » prérempli avec la demande. */
function accept(r: ClubRequest) {
  openCreate()
  form.value = { ...form.value, name: r.clubName, email: r.email, adminName: r.contactName }
  requestId.value = r.id
}
const requestId = ref<number | null>(null)
const fmtDate = (d: string) => new Date(d).toLocaleDateString('fr-FR')

// --- Nouveau club
const createOpen = ref(false)
const form = ref({ name: '', email: '', adminName: '', password: '' })
const error = ref('')
const created = ref<{ club: string; email: string; password: string | null } | null>(null)
function openCreate() {
  form.value = { name: '', email: '', adminName: '', password: generatePassword() }
  error.value = ''
  created.value = null
  requestId.value = null
  createOpen.value = true
}
async function create() {
  error.value = ''
  try {
    const c = await post<ClubInfo & { adminJoined: boolean }>('/clubs', { name: form.value.name, admin: { email: form.value.email, name: form.value.adminName, password: form.value.password }, ...(requestId.value ? { requestId: requestId.value } : {}) })
    created.value = { club: c.name, email: form.value.email.trim().toLowerCase(), password: c.adminJoined ? null : form.value.password }
    await load()
    if (requestId.value) await loadRequests()
    // le sélecteur de club du super administrateur se met à jour
    auth.user = null
    await auth.fetchMe()
  } catch (e) {
    error.value = (e as Error).message
  }
}
const credentials = () => created.value ? `Dive Training — ${location.origin}\nClub : ${created.value.club}\nIdentifiant : ${created.value.email}\nMot de passe : ${created.value.password}\n(à changer dans « Mon compte » après la première connexion)` : ''
async function copy() {
  try { await navigator.clipboard.writeText(credentials()); toast.ok('Identifiants copiés.') } catch { toast.show('Copie impossible : sélectionnez le texte.', 'info') }
}

async function rename(c: ClubInfo) {
  const name = prompt('Nouveau nom du club :', c.name)
  if (!name || name.trim() === c.name) return
  try { await put(`/clubs/${c.id}`, { name }); toast.ok('Club renommé.'); await load() } catch (e) { toast.error(e) }
}
async function toggleArchive(c: ClubInfo) {
  if (!c.archived && !confirm(`Archiver « ${c.name} » ? Ses membres n'y auront plus accès (les données sont conservées et le club peut être réactivé).`)) return
  try { await put(`/clubs/${c.id}`, { archived: !c.archived }); toast.ok(c.archived ? 'Club réactivé.' : 'Club archivé.'); await load() } catch (e) { toast.error(e) }
}
</script>

<template>
  <div class="page-head">
    <div>
      <h1>Clubs</h1>
      <p>Chaque club est indépendant : comptes, sections, planning, stagiaires et cursus. Utilisez le sélecteur de club de l'en-tête pour entrer dans un club.</p>
    </div>
    <button class="btn" @click="openCreate"><AppIcon name="plus" /> Nouveau club</button>
  </div>

  <section v-if="requests.length" class="requests">
    <div class="req-head">
      <h2>Demandes de création <span v-if="pending.length" class="chip chip-primary">{{ pending.length }} en attente</span></h2>
      <label v-if="requests.length > pending.length" class="check"><input v-model="showHandled" type="checkbox" /> Afficher les demandes traitées</label>
    </div>
    <p v-if="!pending.length && !showHandled" class="muted small">Aucune demande en attente.</p>
    <article v-for="r in requests.filter((x) => showHandled || x.status === 'new')" :key="r.id" class="card req" :class="r.status">
      <div class="info">
        <strong>{{ r.clubName }}</strong><span v-if="r.city" class="muted">{{ r.city }}</span><span v-if="r.affiliation" class="chip">{{ r.affiliation }}</span>
        <span class="chip" :class="{ 'chip-primary': r.status === 'new' }">{{ STATUS[r.status] }}</span>
        <small>{{ r.contactName }} · <a :href="`mailto:${r.email}`">{{ r.email }}</a><template v-if="r.phone"> · <a :href="`tel:${r.phone}`">{{ r.phone }}</a></template>
          · reçue le {{ fmtDate(r.createdAt) }}</small>
        <small v-if="r.message" class="msg">« {{ r.message }} »</small>
        <small v-if="r.handledAt" class="muted">{{ STATUS[r.status] }} le {{ fmtDate(r.handledAt) }} par {{ r.handledBy }}<template v-if="r.club"> · club {{ r.club.name }}</template></small>
      </div>
      <div class="row actions">
        <template v-if="r.status === 'new'">
          <button class="btn btn-ok btn-sm" @click="accept(r)"><AppIcon name="check" :size="15" /> Créer le club</button>
          <button class="btn btn-ghost btn-sm" @click="setRequest(r, 'rejected')">Refuser</button>
        </template>
        <button v-else-if="r.status === 'rejected'" class="btn btn-ghost btn-sm" @click="setRequest(r, 'new')">Remettre en attente</button>
        <button class="btn btn-ghost btn-sm btn-icon" title="Supprimer la demande" @click="removeRequest(r)"><AppIcon name="trash" :size="15" /></button>
      </div>
    </article>
  </section>

  <label v-if="clubs.some((c) => c.archived)" class="check archived-filter"><input v-model="showArchived" type="checkbox" /> Afficher les clubs archivés</label>
  <div class="list">
    <article v-for="c in clubs.filter((x) => showArchived || !x.archived)" :key="c.id" class="card club" :class="{ off: c.archived, current: c.id === auth.user?.club?.id }">
      <div class="info">
        <strong>{{ c.name }}</strong>
        <span v-if="c.id === auth.user?.club?.id" class="chip chip-primary">club courant</span>
        <span v-if="c.archived" class="chip">archivé</span>
        <small class="muted">{{ c.members }} membre{{ c.members > 1 ? 's' : '' }} · {{ c.sections }} section{{ c.sections > 1 ? 's' : '' }} · {{ c.divers }} élève{{ c.divers > 1 ? 's' : '' }}
          · créé le {{ new Date(c.createdAt).toLocaleDateString('fr-FR') }}</small>
        <small>Administrateur{{ c.admins.length > 1 ? 's' : '' }} : {{ c.admins.join(', ') || 'aucun' }}</small>
      </div>
      <div class="row actions">
        <button v-if="c.id !== auth.user?.club?.id" class="btn btn-secondary btn-sm" @click="auth.switchClub(c.id)"><AppIcon name="right" :size="15" /> Ouvrir</button>
        <button class="btn btn-ghost btn-sm" @click="rename(c)"><AppIcon name="edit" :size="15" /> Renommer</button>
        <button class="btn btn-sm" :class="c.archived ? 'btn-ok' : 'btn-danger'" @click="toggleArchive(c)">{{ c.archived ? 'Réactiver' : 'Archiver' }}</button>
      </div>
    </article>
    <div v-if="loaded && !clubs.length" class="card empty"><strong>Aucun club</strong>Créez le premier club.</div>
  </div>

  <AppDialog v-model="createOpen" :title="created ? 'Club créé' : 'Nouveau club'">
    <form v-if="!created" id="club-form" class="stack" style="gap:.7rem" @submit.prevent="create">
      <label class="field">Nom du club<input v-model="form.name" required maxlength="120" placeholder="ex. Club subaquatique de …" /></label>
      <fieldset class="admin">
        <legend>Premier administrateur</legend>
        <label class="field">E-mail<input v-model="form.email" type="email" required autocapitalize="none" /></label>
        <p class="muted small">Si un compte existe déjà avec cet e-mail (membre d'un autre club), il est simplement rattaché au nouveau club : nom et mot de passe ci-dessous ignorés.</p>
        <label class="field">Nom<input v-model="form.adminName" maxlength="120" /></label>
        <div class="field">Mot de passe initial
          <div class="row" style="flex-wrap:nowrap">
            <input v-model="form.password" minlength="8" class="mono" style="flex:1" />
            <button type="button" class="btn btn-secondary btn-icon" title="Générer" @click="form.password = generatePassword()"><AppIcon name="star" /></button>
          </div>
        </div>
      </fieldset>
      <p v-if="requestId" class="alert alert-info small"><AppIcon name="info" :size="15" /> Création à partir d'une demande : elle sera marquée acceptée.</p>
      <p class="muted small">Le club reçoit une copie des cursus de référence (N1, N2, N3, Initiateur), qu'il pourra adapter.</p>
    </form>
    <template v-else>
      <p><strong>{{ created.club }}</strong> est créé.</p>
      <template v-if="created.password">
        <p>Transmettez ces identifiants à son administrateur :</p>
        <pre class="creds">{{ credentials() }}</pre>
      </template>
      <p v-else>Le compte existant <strong>{{ created.email }}</strong> en est l'administrateur ; il le retrouve dans son sélecteur de club.</p>
    </template>
    <div v-if="error" class="alert alert-ko" style="margin-top:.75rem"><AppIcon name="alert" /> <span>{{ error }}</span></div>
    <template #actions>
      <template v-if="!created">
        <button type="button" class="btn btn-ghost" @click="createOpen = false">Annuler</button>
        <button class="btn" form="club-form"><AppIcon name="check" /> Créer le club</button>
      </template>
      <template v-else>
        <button v-if="created.password" class="btn btn-secondary" @click="copy">Copier</button>
        <button class="btn" @click="createOpen = false">Terminer</button>
      </template>
    </template>
  </AppDialog>
</template>

<style scoped>
.requests { margin-bottom: 1.5rem }
.req-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .5rem }
.req-head h2 { font-size: 1.1rem; margin: 0; display: flex; align-items: center; gap: .5rem }
.req { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .8rem 1rem; margin-bottom: .5rem }
.req.new { box-shadow: inset 4px 0 0 var(--warn) }
.req.rejected, .req.accepted { opacity: .7 }
.msg { white-space: pre-wrap; font-style: italic }
.small { font-size: .85rem }
.archived-filter { display: flex; align-items: center; gap: .45rem; margin-bottom: .6rem }
.list { display: flex; flex-direction: column; gap: .5rem }
.club { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .8rem 1rem }
.club.off { opacity: .6 }
.club.current { box-shadow: inset 4px 0 0 var(--primary) }
.info { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem .5rem; flex: 1; min-width: 260px }
.info small { flex-basis: 100% }
.actions { gap: .35rem }
.admin { border: 1px solid var(--line); border-radius: 10px; padding: .6rem .75rem .75rem; display: flex; flex-direction: column; gap: .5rem; margin: 0 }
.admin legend { font-weight: 600; font-size: .9rem; padding: 0 .3rem }
.mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace }
.creds { background: var(--bg); border: 1px solid var(--line); border-radius: 8px; padding: .75rem; white-space: pre-wrap; font-size: .85rem; user-select: all }
</style>
