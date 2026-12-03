<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from './components/AppIcon.vue'
import ToastHost from './components/ToastHost.vue'
import InstallDialog from './components/InstallDialog.vue'
import UserAvatar from './components/UserAvatar.vue'
import { rolesLabel, useAuth } from './stores/auth'
import { isStandalone, openInstall } from './pwa'

const auth = useAuth()
const router = useRouter()
const route = useRoute()

const online = ref(navigator.onLine)
const setOnline = () => (online.value = navigator.onLine)
onMounted(() => { addEventListener('online', setOnline); addEventListener('offline', setOnline) })
onUnmounted(() => { removeEventListener('online', setOnline); removeEventListener('offline', setOnline) })

const nav = computed(() => [
  { to: '/planning', label: 'Planning', short: 'Planning', icon: 'calendar' },
  { to: '/dp', label: 'DP', short: 'DP', icon: 'flag' },
  { to: '/stagiaires', label: 'Stagiaires', short: 'Stagiaires', icon: 'clipboard' },
  { to: '/sections', label: 'Sections', short: 'Sections', icon: 'users' },
  { to: '/slots', label: 'Créneaux', short: 'Créneaux', icon: 'clock' },
  ...(auth.isPlanner ? [{ to: '/pools', label: 'Bassins', short: 'Bassins', icon: 'pool' }] : []),
  ...(auth.isPedagogue ? [{ to: '/cursus', label: 'Cursus', short: 'Cursus', icon: 'star' }] : []),
  ...(auth.isAdmin ? [{ to: '/users', label: 'Comptes', short: 'Comptes', icon: 'shield' }] : []),
  ...(auth.isSuperAdmin ? [{ to: '/clubs', label: 'Clubs', short: 'Clubs', icon: 'waves' }] : []),
])
// Sur mobile : 4 onglets principaux + « Plus »
const mobileMain = computed(() => nav.value.slice(0, 3))
const moreOpen = ref(false)
const moreActive = computed(() => !mobileMain.value.some((n) => route.path.startsWith(n.to)))

async function stopImpersonation() {
  await auth.stopImpersonation()
  router.push('/users')
}
function logout() {
  auth.logout()
  moreOpen.value = false
  router.push('/login')
}
</script>

<template>
  <template v-if="auth.user">
    <header class="app-header" :class="{ long: nav.length > 7, xlong: nav.length > 8 }">
      <div class="inner">
        <router-link to="/planning" class="brand"><img src="/favicon.png" alt="" width="26" height="26" /> Dive Training</router-link>
        <!-- club courant ; sélecteur s'il y en a plusieurs -->
        <select v-if="(auth.user.clubs?.length ?? 0) > 1" class="club hide-mobile" :value="auth.user.club?.id" aria-label="Club" title="Changer de club"
          @change="auth.switchClub(Number(($event.target as HTMLSelectElement).value))">
          <option v-for="c in auth.user.clubs" :key="c.id" :value="c.id">{{ c.name }}{{ c.archived ? ' (archivé)' : '' }}</option>
        </select>
        <span v-else-if="auth.user.club" class="club club-name hide-mobile">{{ auth.user.club.name }}</span>
        <span v-if="auth.user.club" class="club-mobile only-mobile">{{ auth.user.club.name }}</span>
        <nav class="desktop-nav hide-mobile">
          <router-link v-for="n in nav" :key="n.to" :to="n.to" :title="n.label" :aria-label="n.label"><AppIcon :name="n.icon" :size="17" /><span class="lbl">{{ n.label }}</span></router-link>
        </nav>
        <span class="spacer" />
        <router-link to="/account" class="me hide-mobile" :title="`${auth.user.name} — ${auth.user.email}`">
          <UserAvatar :name="auth.user.name" :color="auth.user.avatarColor" />
          <span class="me-txt">{{ auth.user.name }}<small>{{ rolesLabel(auth.user) }}</small></span>
        </router-link>
        <button class="btn btn-ghost btn-icon hide-mobile" title="Déconnexion" @click="logout"><AppIcon name="logout" /></button>
      </div>
    </header>
    <div v-if="auth.user.impersonatedBy" class="impersonating" role="status">
      <AppIcon name="user" :size="16" />
      <span>Vous voyez l'application comme <strong>{{ auth.user.name }}</strong> ({{ rolesLabel(auth.user).toLowerCase() }}) — <strong>lecture seule</strong>.</span>
      <button class="btn btn-sm" @click="stopImpersonation">Revenir à mon compte</button>
    </div>
    <div v-if="!online" class="offline"><AppIcon name="alert" :size="16" /> Hors ligne — les données ne peuvent pas être chargées.</div>

    <nav class="tabbar only-mobile">
      <router-link v-for="n in mobileMain" :key="n.to" :to="n.to" @click="moreOpen = false"><AppIcon :name="n.icon" :size="22" /><span>{{ n.short }}</span></router-link>
      <button :class="{ active: moreActive || moreOpen }" @click="moreOpen = !moreOpen"><AppIcon name="more" :size="22" /><span>Plus</span></button>
    </nav>
    <div v-if="moreOpen" class="sheet-backdrop only-mobile" @click="moreOpen = false">
      <div class="sheet" @click.stop>
        <div class="sheet-user"><UserAvatar :name="auth.user.name" :color="auth.user.avatarColor" />
          <div><strong>{{ auth.user.name }}</strong><br /><small>{{ auth.user.email }}<template v-if="auth.user.club"> · {{ auth.user.club.name }}</template></small></div></div>
        <div v-if="(auth.user.clubs?.length ?? 0) > 1" class="sheet-clubs">
          <span class="muted">Club</span>
          <button v-for="c in auth.user.clubs" :key="c.id" :class="{ on: c.id === auth.user.club?.id }" @click="moreOpen = false; c.id !== auth.user.club?.id && auth.switchClub(c.id)">{{ c.name }}</button>
        </div>
         <router-link v-for="n in nav.slice(3)" :key="n.to" :to="n.to" @click="moreOpen = false"><AppIcon :name="n.icon" />{{ n.label }}</router-link>
        <button v-if="!isStandalone" @click="moreOpen = false; openInstall()"><AppIcon name="download" />Installer l'application</button>
        <router-link to="/account" @click="moreOpen = false"><AppIcon name="user" />Mon compte</router-link>
        <button @click="logout"><AppIcon name="logout" />Déconnexion</button>
      </div>
    </div>
  </template>

  <main :class="{ bare: !auth.user }"><router-view /></main>
  <ToastHost />
  <InstallDialog />
</template>

<style scoped>
.app-header { position: sticky; top: 0; z-index: 20; background: var(--primary); color: #fff; box-shadow: 0 2px 6px rgba(0,0,0,.12) }
.inner { max-width: 1180px; margin: 0 auto; height: var(--header-h); padding: 0 1rem; display: flex; align-items: center; gap: 1rem }
.brand { display: flex; align-items: center; gap: .5rem; color: #fff; text-decoration: none; font-weight: 700; font-size: 1.05rem; white-space: nowrap }
.brand img { border-radius: 6px }
.desktop-nav { display: flex; gap: .15rem; min-width: 0 }
.desktop-nav a { display: flex; align-items: center; gap: .4rem; color: #d3e6f5; text-decoration: none; padding: .45rem .7rem; border-radius: 8px; font-weight: 500; white-space: nowrap }
.desktop-nav a:hover { background: rgba(255,255,255,.1); color: #fff }
.desktop-nav a.router-link-active { background: rgba(255,255,255,.18); color: #fff }
.me { display: flex; align-items: center; gap: .55rem; color: #fff; text-decoration: none; line-height: 1.15 }
.me-txt { white-space: nowrap }
/* menu long (administrateur : 9 onglets) : avatar seul à droite, nom au survol */
.app-header.long .me-txt { display: none }
.me small { display: block; color: #bcd9ef; font-size: .75rem }
.app-header .btn-ghost { color: #d3e6f5 } .app-header .btn-ghost:hover { background: rgba(255,255,255,.12); color: #fff }
.club { max-width: 200px; background: rgba(255,255,255,.14); color: #fff; border: 1px solid rgba(255,255,255,.25); border-radius: 8px; padding: .3rem .5rem; font: inherit; font-size: .85rem; font-weight: 600; min-height: 34px; cursor: pointer }
.club option { color: var(--text) }
.club-name { cursor: default; white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
@media (max-width: 1280px) { .long .club { max-width: 130px } }
.sheet-clubs { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; padding: .5rem 1.25rem .6rem; border-bottom: 1px solid var(--line) }
.sheet .sheet-clubs button { width: auto; padding: .35rem .7rem; border: 1px solid var(--line); border-radius: 99px; font-size: .85rem }
.sheet .sheet-clubs button.on { background: var(--primary); color: #fff; border-color: var(--primary) }
.impersonating { position: sticky; top: var(--header-h); z-index: 19; display: flex; justify-content: center; align-items: center; flex-wrap: wrap; gap: .4rem .8rem;
  background: #7d3c98; color: #fff; padding: .45rem 1rem; font-size: .9rem; text-align: center }
.impersonating .btn { background: #fff; color: #7d3c98 } .impersonating .btn:hover { background: #f3e8f8 }
.offline { display: flex; justify-content: center; align-items: center; gap: .4rem; background: var(--warn-50); color: #7a4e00; padding: .4rem; font-size: .9rem }

.tabbar { position: fixed; z-index: 30; bottom: 0; left: 0; right: 0; height: var(--tabbar-h); padding-bottom: env(safe-area-inset-bottom);
  background: #fff; border-top: 1px solid var(--line); display: grid; grid-template-columns: repeat(4, 1fr) }
.tabbar a, .tabbar button { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; color: var(--muted);
  text-decoration: none; font: inherit; font-size: .7rem; background: none; border: 0; cursor: pointer }
.tabbar a.router-link-active, .tabbar button.active { color: var(--primary); font-weight: 600 }
.sheet-backdrop { position: fixed; inset: 0; z-index: 25; background: rgba(10,20,30,.35) }
.sheet { position: absolute; left: 0; right: 0; bottom: var(--tabbar-h); background: #fff; border-radius: 14px 14px 0 0; padding: .5rem 0 .75rem; box-shadow: 0 -6px 20px rgba(0,0,0,.12) }
.sheet a, .sheet button { display: flex; align-items: center; gap: .75rem; padding: .85rem 1.25rem; color: var(--text); text-decoration: none; font: inherit; background: none; border: 0; width: 100%; cursor: pointer }
.sheet-user { display: flex; gap: .75rem; align-items: center; padding: .75rem 1.25rem; border-bottom: 1px solid var(--line); margin-bottom: .25rem }
main.bare { padding-bottom: 2rem }
@media (max-width: 760px) { .inner { gap: .5rem } }
/* Largeur insuffisante pour tous les onglets (jusqu'à 9 pour un administrateur) :
   - moins de 1440 px : avatar seul à droite (nom au survol) ;
   - de 760 à 1180 px : onglets en icônes seules (libellé au survol), l'onglet actif garde son libellé. */
@media (max-width: 1279px) { .me-txt { display: none } .desktop-nav a { padding: .45rem .55rem } }
@media (max-width: 1180px) {
  .long .desktop-nav a { padding: .5rem .6rem }
  .long .desktop-nav a .lbl { display: none }
  .long .desktop-nav a.router-link-active .lbl { display: inline }
  .long .brand { font-size: 0; gap: 0 } /* logo seul */
}
/* super administrateur (9 onglets + sélecteur de club) : icônes seules (libellé au survol), l'onglet actif garde son libellé */
.xlong .desktop-nav a { padding: .5rem .6rem }
.xlong .desktop-nav a .lbl { display: none }
.xlong .desktop-nav a.router-link-active .lbl { display: inline }
/* mobile : nom du club à côté du logo */
.club-mobile { color: #fff; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0 }
/* menu court (encadrant, référent) : icônes seules seulement sur les écrans étroits */
@media (max-width: 900px) {
  .desktop-nav a .lbl { display: none }
  .desktop-nav a.router-link-active .lbl { display: inline }
  .brand { font-size: 0; gap: 0 }
}
</style>
