<script setup lang="ts">
/** Pied de page du site public : présentation, mentions légales, confidentialité, demande de club. */
defineProps<{ compact?: boolean }>()
</script>

<template>
  <footer class="site-footer" :class="{ compact }">
    <nav aria-label="Informations">
      <router-link to="/presentation">Présentation</router-link>
      <router-link to="/demande-club">Créer votre club</router-link>
      <router-link to="/mentions-legales">Mentions légales</router-link>
      <router-link to="/confidentialite">Confidentialité</router-link>
    </nav>
    <p v-if="!compact">Dive Training · sans publicité ni traceur · aucun cookie</p>
  </footer>
</template>

<style scoped>
.site-footer { text-align: center; font-size: .82rem; color: var(--muted); margin: 2rem auto 0; padding: 1rem 0 0; border-top: 1px solid var(--line); max-width: 900px }
.site-footer.compact { border-top: 0; margin-top: 1rem; padding-top: 0 }
nav { display: flex; flex-wrap: wrap; justify-content: center; gap: .3rem 1.1rem }
a { color: var(--muted) } a:hover { color: var(--primary) }
p { margin: .5rem 0 0 }
</style>
