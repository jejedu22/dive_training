<script setup lang="ts">
import AppIcon from '../components/AppIcon.vue'
import SiteFooter from '../components/SiteFooter.vue'
import { getToken } from '../api'

/** Page de présentation (publique) : à quoi sert Dive Training, pour en faire la promotion auprès des clubs. */
const logged = !!getToken()

const features = [
  { icon: 'pool', title: 'Lignes d\'eau', text: 'Bassins, lignes et créneaux du club : chaque section voit sa ligne, semaine après semaine. Fermetures, vacances et changements ponctuels sont gérés en exception, sans casser le planning.' },
  { icon: 'flag', title: 'Directeur de plongée', text: 'Un DP par date d\'activité. Les encadrants s\'inscrivent ou sont répartis automatiquement, équitablement, sur toute la saison.' },
  { icon: 'clipboard', title: 'Suivi des formations', text: 'Grilles d\'évaluation N1, N2, N3 et Initiateur inspirées du MFT de la FFESSM : compétences, observations, validations, en piscine comme en milieu naturel.' },
  { icon: 'users', title: 'Tableau de section', text: 'Toute la progression d\'une section d\'un coup d\'œil, et l\'évaluation de plusieurs stagiaires en une seule fois en fin de séance.' },
  { icon: 'link', title: 'Liens de partage', text: 'Un lien vers le planning, ou vers le livret d\'un stagiaire, protégé par un code si besoin et limité dans le temps. Pas de compte à créer.' },
  { icon: 'phone', title: 'Sur le téléphone', text: 'Installable comme une application, au bord du bassin. Rien à télécharger dans un store.' },
]
const steps = [
  { title: 'Demandez la création de votre club', text: 'Remplissez le formulaire : nous vous recontactons pour ouvrir votre espace.' },
  { title: 'Paramétrez', text: 'Bassins, créneaux, sections, puis comptes des encadrants (import possible depuis un tableur).' },
  { title: 'Plongez', text: 'Chaque encadrant retrouve son planning, ses stagiaires et ses dates de DP.' },
]
</script>

<template>
  <div class="landing">
    <header class="hero">
      <div class="top">
        <span class="logo"><img src="/pwa-192.png" alt="" width="34" height="34" /> Dive Training</span>
        <router-link :to="logged ? '/planning' : '/login'" class="btn btn-sm btn-light">{{ logged ? 'Ouvrir l\'application' : 'Se connecter' }}</router-link>
      </div>
      <div class="pitch">
        <h1>Le carnet de bord des clubs de plongée</h1>
        <p class="lead">Planning des lignes d'eau, directeurs de plongée et suivi des formations, au même endroit, pour tous les encadrants du club.</p>
        <div class="cta">
          <router-link to="/demande-club" class="btn btn-light btn-lg"><AppIcon name="plus" /> Créer l'espace de votre club</router-link>
          <a href="#fonctions" class="btn btn-outline btn-lg">Découvrir</a>
        </div>
      </div>
      <!-- aperçu stylisé d'une semaine de planning -->
      <div class="preview" aria-hidden="true">
        <div class="pv-head"><span>Mardi 20:30–22:00</span><span class="pv-dp"><AppIcon name="flag" :size="13" /> DP : Claire (E3)</span></div>
        <div class="pv-row"><b>Ligne 1</b><span class="s s1">Section N1</span></div>
        <div class="pv-row"><b>Ligne 2</b><span class="s s2">Section N2</span></div>
        <div class="pv-row"><b>Ligne 3</b><span class="s s3">Prépa N3</span><span class="s s4">Initiateurs</span></div>
        <div class="pv-row"><b>Ligne 4</b><span class="s s5">Nage libre</span></div>
      </div>
    </header>

    <section id="fonctions" class="block">
      <h2>Ce que fait Dive Training</h2>
      <p class="sub">Conçu avec des encadrants, pour la vie réelle d'un club associatif : des bénévoles, peu de temps, beaucoup de monde dans l'eau.</p>
      <div class="grid">
        <article v-for="f in features" :key="f.title" class="feature">
          <span class="ic"><AppIcon :name="f.icon" :size="22" /></span>
          <h3>{{ f.title }}</h3>
          <p>{{ f.text }}</p>
        </article>
      </div>
    </section>

    <section class="block roles">
      <h2>Chacun son rôle</h2>
      <div class="grid three">
        <div class="role"><strong>Encadrants</strong><p>Consultent le planning, évaluent leurs stagiaires, s'inscrivent comme DP.</p></div>
        <div class="role"><strong>Responsables</strong><p>Droits Planning et Pédagogie : créneaux, sections, cursus, délivrance des niveaux.</p></div>
        <div class="role"><strong>Administrateurs</strong><p>Gèrent les comptes du club. Un compte peut appartenir à plusieurs clubs.</p></div>
      </div>
    </section>

    <section class="block">
      <h2>Comment démarrer</h2>
      <ol class="steps">
        <li v-for="(s, i) in steps" :key="s.title"><span class="n">{{ i + 1 }}</span><div><strong>{{ s.title }}</strong><p>{{ s.text }}</p></div></li>
      </ol>
    </section>

    <section class="block privacy">
      <span class="ic"><AppIcon name="shield" :size="26" /></span>
      <div>
        <h2>Les données de votre club restent les vôtres</h2>
        <p>Chaque club est un espace indépendant : aucune donnée n'est visible d'un autre club. Pas de publicité, pas de traceur, aucun cookie.
          Les données inutiles sont supprimées automatiquement, et chacun peut exporter ou supprimer son compte.
          <router-link to="/confidentialite">Notre politique de confidentialité</router-link></p>
      </div>
    </section>

    <section class="block final">
      <h2>Votre club n'est pas encore inscrit ?</h2>
      <router-link to="/demande-club" class="btn btn-lg"><AppIcon name="mail" /> Demander la création de votre club</router-link>
    </section>

    <SiteFooter />
  </div>
</template>

<style scoped>
.landing { margin: -1.25rem -1rem 0 }
.hero { background: linear-gradient(160deg, var(--primary) 0%, #0a4f7e 60%, #073a5c 100%); color: #fff; padding: 1rem 1.25rem 2.5rem; border-radius: 0 0 24px 24px;
  display: grid; grid-template-columns: 1.2fr 1fr; grid-template-areas: 'top top' 'pitch preview'; gap: 1.5rem 2rem; align-items: center }
.top { grid-area: top; display: flex; justify-content: space-between; align-items: center }
.logo { display: flex; align-items: center; gap: .55rem; font-weight: 700; font-size: 1.1rem }
.logo img { border-radius: 9px }
.pitch { grid-area: pitch; padding: 1.5rem 0 }
.pitch h1 { font-size: clamp(1.8rem, 4.5vw, 2.8rem); line-height: 1.12; margin: 0 0 .9rem; color: #fff; text-wrap: balance }
.lead { font-size: 1.12rem; line-height: 1.5; opacity: .92; margin: 0 0 1.4rem; max-width: 34em }
.cta { display: flex; flex-wrap: wrap; gap: .6rem }
.btn-lg { min-height: 46px; padding: 0 1.2rem; font-size: 1rem }
.btn-light { background: #fff; color: var(--primary); border-color: #fff }
.btn-light:hover { background: var(--primary-50) }
.btn-outline { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.6) }
.btn-outline:hover { background: rgba(255,255,255,.12) }
.preview { grid-area: preview; background: #fff; color: var(--text); border-radius: 14px; padding: .9rem; box-shadow: 0 18px 40px rgba(0,0,0,.25); transform: rotate(1.5deg); font-size: .85rem }
.pv-head { display: flex; justify-content: space-between; flex-wrap: wrap; gap: .3rem; font-weight: 700; margin-bottom: .6rem }
.pv-dp { display: inline-flex; align-items: center; gap: .25rem; color: var(--primary); font-weight: 600 }
.pv-row { display: flex; align-items: center; gap: .4rem; padding: .35rem 0; border-top: 1px solid var(--line) }
.pv-row b { width: 4.2em; font-weight: 600; color: var(--muted) }
.s { flex: 1; padding: .3rem .5rem; border-radius: 6px; font-weight: 600; font-size: .8rem }
.s1 { background: #e3f2fd; color: #0b5d94 } .s2 { background: #e8f5e9; color: #1b6e3a } .s3 { background: #fff3e0; color: #9a5800 }
.s4 { background: #f3e5f5; color: #6d2b85 } .s5 { background: #eceff1; color: #455a64 }

.block { max-width: 1000px; margin: 3rem auto 0; padding: 0 1.25rem }
.block h2 { font-size: 1.5rem; margin: 0 0 .4rem; text-wrap: balance }
.sub { color: var(--muted); margin: 0 0 1.25rem; max-width: 42em }
.grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem }
.feature { background: var(--surface); border: 1px solid var(--line); border-radius: 14px; padding: 1.1rem }
.feature h3 { font-size: 1.05rem; margin: .6rem 0 .35rem }
.feature p, .role p { margin: 0; color: var(--muted); line-height: 1.5; font-size: .93rem }
.ic { display: inline-flex; width: 42px; height: 42px; border-radius: 12px; align-items: center; justify-content: center; background: var(--primary-50); color: var(--primary); flex: none }
.roles .role { background: var(--primary-50); border-radius: 12px; padding: 1rem }
.roles .role strong { color: var(--primary-600) }
.roles .role p { margin-top: .3rem }
.steps { list-style: none; padding: 0; margin: 1rem 0 0; display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem }
.steps li { display: flex; gap: .75rem }
.steps .n { flex: none; width: 34px; height: 34px; border-radius: 50%; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700 }
.steps p { margin: .25rem 0 0; color: var(--muted); font-size: .93rem; line-height: 1.5 }
.privacy { display: flex; gap: 1rem; align-items: flex-start; background: var(--ok-50); border-radius: 14px; padding: 1.25rem; max-width: calc(1000px - 2.5rem) }
.privacy h2 { font-size: 1.2rem }
.privacy p { margin: 0; line-height: 1.55 }
.privacy .ic { background: #fff; color: var(--ok) }
.final { text-align: center; padding-bottom: 1rem }
.final h2 { margin-bottom: 1rem }

@media (max-width: 820px) {
  .hero { grid-template-columns: 1fr; grid-template-areas: 'top' 'pitch' 'preview'; border-radius: 0 0 18px 18px }
  .pitch { padding: .5rem 0 0 }
  .preview { transform: none }
  .grid, .steps { grid-template-columns: 1fr }
  .grid:not(.three) { grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)) }
}
</style>
