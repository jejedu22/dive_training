import { ref } from 'vue'
import { get } from '../api'
import type { SiteInfo } from '../types'

/** Informations légales de l'instance, chargées une fois. */
const info = ref<SiteInfo | null>(null)
let loading: Promise<void> | null = null
export function useSiteInfo() {
  loading ??= get<SiteInfo>('/site/info').then((i) => { info.value = i }).catch(() => { loading = null })
  return info
}

/** Durées de conservation : identiques à la commande app:rgpd:purge (backend). */
export const RETENTION = {
  archivedDivers: '3 ans après l\'archivage de la fiche',
  presences: '2 ans après la date du créneau',
  expiredLinks: '3 mois après l\'expiration du lien',
  clubRequests: '1 an après le traitement de la demande',
  inactiveAccounts: '3 ans après la dernière connexion, pour un compte qui n\'est plus rattaché à aucun club actif',
}
