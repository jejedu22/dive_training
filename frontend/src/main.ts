import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import { getToken } from './api'
import { useAuth } from './stores/auth'
import './style.css'
import './pwa'

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior: () => ({ top: 0 }),
  routes: [
    { path: '/login', component: () => import('./views/LoginView.vue'), meta: { public: true, title: 'Connexion' } },
    // planning partagé par lien : sans compte
    { path: '/partage/:token', component: () => import('./views/PublicPlanningView.vue'), props: true, meta: { public: true, title: 'Planning partagé' } },
    { path: '/', component: { render: () => null } }, // redirigé vers la page d'accueil choisie (voir beforeEach)
    { path: '/planning', component: () => import('./views/PlanningView.vue'), meta: { title: 'Planning' } },
    { path: '/occupation', redirect: '/planning' }, // ancienne page « Lignes d'eau »
    { path: '/dp', component: () => import('./views/DirectorsView.vue'), meta: { title: 'Planning des DP' } },
    { path: '/stagiaires', component: () => import('./views/TraineesView.vue'), meta: { title: 'Stagiaires' } },
    { path: '/stagiaires/tableau', component: () => import('./views/TraineeBoardView.vue'), meta: { title: 'Tableau de section' } },
    { path: '/stagiaires/:id(\\d+)', component: () => import('./views/TraineeView.vue'), props: (r) => ({ id: Number(r.params.id) }), meta: { title: 'Suivi du stagiaire' } },
    { path: '/sections', component: () => import('./views/SectionsView.vue'), meta: { title: 'Sections' } },
    { path: '/slots', component: () => import('./views/SlotsView.vue'), meta: { title: 'Créneaux' } },
    { path: '/pools', component: () => import('./views/PoolsView.vue'), meta: { planner: true, title: 'Bassins' } },
    { path: '/cursus', component: () => import('./views/CurriculaView.vue'), meta: { pedagogue: true, title: 'Cursus' } },
    { path: '/cursus/:code', component: () => import('./views/CurriculumEditView.vue'), props: true, meta: { pedagogue: true, title: 'Modifier un cursus' } },
    { path: '/clubs', component: () => import('./views/ClubsView.vue'), meta: { superAdmin: true, title: 'Clubs' } },
    { path: '/users', component: () => import('./views/UsersView.vue'), meta: { admin: true, title: 'Comptes' } },
    { path: '/account', component: () => import('./views/AccountView.vue'), meta: { title: 'Mon compte' } },
    { path: '/:pathMatch(.*)*', redirect: '/planning' },
  ],
})

const pinia = createPinia()
const app = createApp(App).use(pinia).use(router)

router.beforeEach(async (to) => {
  if (to.meta.public) return true
  if (!getToken()) return '/login'
  const auth = useAuth(pinia)
  try {
    await auth.fetchMe()
  } catch {
    auth.logout()
    return '/login'
  }
  if (to.path === '/') return `/${auth.prefs.homePage}` // page d'accueil choisie dans « Mon compte »
  // super administrateur sans club (aucun club créé) : écran Clubs
  if (auth.isSuperAdmin && !auth.user?.club && to.path !== '/clubs' && to.path !== '/account') return '/clubs'
  if (to.meta.superAdmin && !auth.isSuperAdmin) return '/planning'
  if (to.meta.admin && !auth.isAdmin) return '/planning'
  if (to.meta.planner && !auth.isPlanner) return '/planning'
  if (to.meta.pedagogue && !auth.isPedagogue) return '/planning'
  return true
})
router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} · Dive Training` : 'Dive Training'
})

app.mount('#app')
