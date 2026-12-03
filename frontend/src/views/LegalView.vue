<script setup lang="ts">
import { computed } from 'vue'
import SiteFooter from '../components/SiteFooter.vue'
import { useSiteInfo } from '../composables/site'

/** Mentions légales (loi pour la confiance dans l'économie numérique, art. 6 III et 19). */
const info = useSiteInfo()
const p = computed(() => info.value?.publisher)
const h = computed(() => info.value?.host)
const missing = computed(() => !!info.value && [p.value?.name, p.value?.address, p.value?.email, p.value?.director, h.value?.name, h.value?.address].some((v) => !v))
const origin = location.origin
</script>

<template>
  <article class="legal">
    <router-link to="/presentation" class="back">← Dive Training</router-link>
    <h1>Mentions légales</h1>
    <p v-if="missing" class="alert alert-warn">Certaines informations ne sont pas encore renseignées par l'exploitant de ce site (variables LEGAL_* du serveur).</p>

    <h2>Éditeur du site</h2>
    <p>Le site <strong>{{ origin }}</strong> (application Dive Training) est édité par :</p>
    <ul>
      <li><strong>{{ p?.name ?? 'à compléter' }}</strong><template v-if="p?.status"> — {{ p.status }}</template></li>
      <li>Adresse : {{ p?.address ?? 'à compléter' }}</li>
      <li v-if="p?.siret">SIREN / SIRET / RNA : {{ p.siret }}</li>
      <li>Contact : <a v-if="p?.email" :href="`mailto:${p.email}`">{{ p.email }}</a><template v-else>à compléter</template></li>
      <li>Directeur ou directrice de la publication : {{ p?.director ?? 'à compléter' }}</li>
    </ul>

    <h2>Hébergement</h2>
    <ul>
      <li><strong>{{ h?.name ?? 'à compléter' }}</strong></li>
      <li>Adresse : {{ h?.address ?? 'à compléter' }}</li>
      <li v-if="h?.contact">Contact : {{ h.contact }}</li>
    </ul>

    <h2>Objet du site</h2>
    <p>Dive Training est un outil de gestion destiné aux clubs de plongée : planning des lignes d'eau, directeurs de plongée, suivi des formations.
      Chaque club dispose d'un espace indépendant ; il est responsable des données qu'il y enregistre
      (voir la <router-link to="/confidentialite">politique de confidentialité</router-link>).</p>
    <p>Les grilles d'évaluation sont inspirées du Manuel de formation technique (MFT) de la FFESSM. Dive Training n'est ni édité ni approuvé par la FFESSM ;
      les noms des niveaux et des qualifications appartiennent à leurs titulaires. Seules les délivrances enregistrées par la fédération font foi.</p>

    <h2>Données personnelles et cookies</h2>
    <p>Le traitement des données personnelles est décrit dans la <router-link to="/confidentialite">politique de confidentialité</router-link>.
      Le site ne dépose aucun cookie et n'utilise aucun outil de mesure d'audience ni de publicité.</p>

    <h2>Propriété intellectuelle</h2>
    <p>Les textes, la structure et le code de l'application sont protégés. Les données saisies par un club restent sa propriété ;
      il peut les exporter et en demander la suppression.</p>

    <h2>Responsabilité</h2>
    <p>Dive Training est un outil d'aide à l'organisation : il ne remplace ni le Code du sport, ni les règles de sécurité du club et de la fédération,
      ni le jugement du directeur de plongée et des encadrants. L'éditeur s'efforce d'assurer la disponibilité du service sans pouvoir la garantir.</p>
    <p v-if="info?.updatedAt" class="muted">Dernière mise à jour : {{ info.updatedAt }}</p>
    <SiteFooter />
  </article>
</template>

<style src="./legal.css" scoped></style>
