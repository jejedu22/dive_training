import { defineStore } from 'pinia'
import { get, post, put, setToken, getToken, getAdminToken, setAdminToken, setClub } from '../api'
import type { Preferences, User } from '../types'

export const useAuth = defineStore('auth', {
  state: () => ({ user: null as User | null }),
  getters: {
    /** Droit Planning : créneaux, bassins, exceptions, DP, partage du planning. */
    isPlanner: (s) => !!s.user?.planning,
    /** Droit Pédagogie : tous les stagiaires, sections, cursus, examens. */
    isPedagogue: (s) => !!s.user?.training,
    isAdmin: (s) => !!s.user?.admin,
    /** Compte de consultation : lecture seule. */
    isViewer: (s) => !!s.user?.viewer,
    isSuperAdmin: (s) => !!s.user?.superAdmin,
    /** Préférences de l'utilisateur (valeurs par défaut si non connecté). */
    prefs: (s): Preferences => s.user?.preferences ?? { homePage: 'planning', planningView: 'month', onlyMine: false },
  },
  actions: {
    async login(email: string, password: string) {
      const { token } = await post<{ token: string }>('/login_check', { email: email.trim().toLowerCase(), password })
      setToken(token)
      await this.fetchMe()
    },
    async fetchMe() {
      if (getToken() && !this.user) {
        this.user = await get<User>('/me')
        setClub(this.user.club?.id ?? null) // club retenu par le serveur (accès vérifié)
      }
    },
    /** Change de club : toute l'application est rechargée sur le nouveau club. */
    switchClub(id: number) {
      setClub(id)
      window.location.assign('/')
    },
    setUser(u: User) {
      this.user = u
    },
    /** Met à jour le profil ou les préférences. Un changement d'e-mail renvoie un nouveau jeton de connexion. */
    async updateProfile(changes: Record<string, unknown>) {
      const u = await put<User & { token?: string }>('/me', changes)
      if (u.token) setToken(u.token)
      delete u.token
      this.user = u
      return u
    },
    /** « Voir en tant que » (administrateurs) : l'application s'affiche comme pour ce compte, en lecture seule. */
    async impersonate(userId: number) {
      const { token } = await post<{ token: string }>(`/users/${userId}/impersonate`)
      setAdminToken(getToken())
      setToken(token)
      this.user = null
      await this.fetchMe()
    },
    /** Retour au compte administrateur. */
    async stopImpersonation() {
      const admin = getAdminToken()
      setAdminToken(null)
      setToken(admin)
      this.user = null
      if (admin) await this.fetchMe()
    },
    logout() {
      setToken(null)
      setAdminToken(null)
      this.user = null
    },
  },
})

/** Libellé des droits d'un compte : « Administrateur », « Planning · Pédagogie », « Encadrant », « Consultation ». */
export function rolesLabel(u: { admin: boolean; planning: boolean; training: boolean; viewer: boolean }): string {
  if ((u as { superAdmin?: boolean }).superAdmin) return 'Super administrateur'
  if (u.viewer) return 'Consultation'
  if (u.admin) return 'Administrateur'
  return [u.planning && 'Planning', u.training && 'Pédagogie'].filter(Boolean).join(' · ') || 'Encadrant'
}
