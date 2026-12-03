const TOKEN_KEY = 'dive_token'

export class ApiError extends Error {
  /** fromApi = false : la réponse ne vient pas de Symfony. */
  constructor(public status: number, message: string, public fromApi = true) { super(message) }
}

export const getToken = () => localStorage.getItem(TOKEN_KEY)
export const setToken = (t: string | null) => (t ? localStorage.setItem(TOKEN_KEY, t) : localStorage.removeItem(TOKEN_KEY))

/** Club courant choisi sur cet appareil (envoyé dans l'en-tête X-Club-Id ; le serveur vérifie l'accès). */
const CLUB_KEY = 'dive_club'
export const getClub = () => { try { return localStorage.getItem(CLUB_KEY) } catch { return null } }
export const setClub = (id: number | null) => { try { id ? localStorage.setItem(CLUB_KEY, String(id)) : localStorage.removeItem(CLUB_KEY) } catch { /* navigation privée */ } }
/** En-têtes d'authentification : jeton et club courant. */
export const authHeaders = (): Record<string, string> => ({
  ...(getToken() ? { Authorization: `Bearer ${getToken()}` } : {}),
  ...(getClub() ? { 'X-Club-Id': getClub()! } : {}),
})

/** « Voir en tant que » : le jeton de l'administrateur est mis de côté pendant la session au nom d'un autre compte. */
const ADMIN_TOKEN_KEY = 'dive_admin_token'
export const getAdminToken = () => localStorage.getItem(ADMIN_TOKEN_KEY)
export const setAdminToken = (t: string | null) => (t ? localStorage.setItem(ADMIN_TOKEN_KEY, t) : localStorage.removeItem(ADMIN_TOKEN_KEY))

export async function api<T>(method: string, path: string, body?: unknown): Promise<T> {
  const res = await fetch(`/api${path}`, {
    method,
    // site public : jamais de jeton (un jeton expiré ferait refuser la requête)
    headers: { 'Content-Type': 'application/json', ...(path.startsWith('/site/') ? {} : authHeaders()) },
    body: body === undefined ? undefined : JSON.stringify(body),
  })
  if (res.status === 401 && path !== '/login_check' && path !== '/me/password') {
    // session « en tant que » expirée (1 h) : retour au compte administrateur
    const admin = getAdminToken()
    setAdminToken(null)
    setToken(admin)
    window.location.assign(admin ? '/users' : '/login')
  }
  if (res.status === 204) return undefined as T
  const isJson = (res.headers.get('content-type') ?? '').includes('json')
  const data = isJson ? await res.json().catch(() => ({})) : {}
  if (!res.ok) {
    // Réponse non JSON : la requête n'a pas atteint Symfony (proxy, Traefik, serveur front…)
    if (!isJson) throw new ApiError(res.status, `Réponse ${res.status} qui ne vient pas de l'API (routage /api ?)`, false)
    throw new ApiError(res.status, data.message ?? data.detail ?? data.title ?? `Erreur ${res.status}`)
  }
  if (!isJson) throw new ApiError(res.status, "Réponse qui ne vient pas de l'API : /api est routé vers le front (Traefik)", false)
  return data as T
}

export const get = <T>(p: string) => api<T>('GET', p)
export const post = <T>(p: string, b?: unknown) => api<T>('POST', p, b ?? {})
export const put = <T>(p: string, b: unknown) => api<T>('PUT', p, b)
export const del = <T>(p: string, b?: unknown) => api<T>('DELETE', p, b)

/** Télécharge un fichier de l'API (ex. PDF) avec le jeton de connexion. */
export async function download(path: string, filename: string) {
  const res = await fetch(`/api${path}`, { headers: authHeaders() })
  if (!res.ok) {
    const data = await res.json().catch(() => ({}))
    throw new ApiError(res.status, data.message ?? `Erreur ${res.status}`)
  }
  const url = URL.createObjectURL(await res.blob())
  const a = Object.assign(document.createElement('a'), { href: url, download: filename })
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 10_000)
}
