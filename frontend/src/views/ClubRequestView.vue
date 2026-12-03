<script setup lang="ts">
import { ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import SiteFooter from '../components/SiteFooter.vue'
import { post } from '../api'
import { useSiteInfo } from '../composables/site'

/** Formulaire public de demande de création d'un espace club, traité par le super administrateur. */
const info = useSiteInfo()
const form = ref({ clubName: '', city: '', affiliation: '', contactName: '', email: '', phone: '', message: '', consent: false, website: '' })
const sending = ref(false), sent = ref(false), error = ref('')

async function submit() {
  error.value = ''
  sending.value = true
  try {
    await post('/site/club-requests', form.value)
    sent.value = true
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <article class="legal request">
    <router-link to="/presentation" class="back">← Dive Training</router-link>
    <h1>Créer l'espace de votre club</h1>

    <div v-if="sent" class="card done">
      <AppIcon name="check" :size="28" />
      <h2>Demande envoyée</h2>
      <p>Merci ! Nous vous recontactons à l'adresse <strong>{{ form.email.trim().toLowerCase() }}</strong> pour ouvrir l'espace de <strong>{{ form.clubName }}</strong>.</p>
      <router-link to="/presentation" class="btn btn-secondary">Retour à la présentation</router-link>
    </div>

    <template v-else>
      <p>Présentez-nous votre club : nous vous recontactons pour créer son espace et le compte de son premier administrateur.
        Votre espace reçoit les cursus N1, N2, N3 et Initiateur, que vous pourrez adapter.</p>
      <form class="card stack" @submit.prevent="submit">
        <fieldset>
          <legend>Le club</legend>
          <label class="field">Nom du club *<input v-model="form.clubName" required maxlength="120" autocomplete="organization" /></label>
          <div class="two">
            <label class="field">Ville<input v-model="form.city" maxlength="120" autocomplete="address-level2" /></label>
            <label class="field">Fédération
              <select v-model="form.affiliation"><option value="">—</option><option v-for="a in info?.affiliations ?? []" :key="a">{{ a }}</option></select>
            </label>
          </div>
        </fieldset>
        <fieldset>
          <legend>Vous</legend>
          <label class="field">Nom et prénom *<input v-model="form.contactName" required maxlength="120" autocomplete="name" /></label>
          <div class="two">
            <label class="field">E-mail *<input v-model="form.email" type="email" required maxlength="180" autocomplete="email" autocapitalize="none" /></label>
            <label class="field">Téléphone<input v-model="form.phone" type="tel" maxlength="30" autocomplete="tel" /></label>
          </div>
          <label class="field">Message<textarea v-model="form.message" rows="4" maxlength="2000" placeholder="Votre fonction au club, nombre d'encadrants, ce que vous attendez de l'outil…" /></label>
        </fieldset>
        <!-- champ piège pour les robots : invisible, laissé vide par les humains -->
        <label class="hp" aria-hidden="true">Site web<input v-model="form.website" tabindex="-1" autocomplete="off" /></label>
        <label class="check consent"><input v-model="form.consent" type="checkbox" required />
          <span>J'accepte que les informations saisies soient utilisées pour traiter ma demande et me recontacter.
            Elles sont conservées un an au plus après son traitement (<router-link to="/confidentialite">politique de confidentialité</router-link>).</span></label>
        <div v-if="error" class="alert alert-ko"><AppIcon name="alert" /> <span>{{ error }}</span></div>
        <button class="btn" :disabled="sending"><AppIcon name="mail" /> {{ sending ? 'Envoi…' : 'Envoyer la demande' }}</button>
        <p class="muted small">* champs obligatoires</p>
      </form>
    </template>
    <SiteFooter />
  </article>
</template>

<style src="./legal.css" scoped></style>
<style scoped>
.request form { padding: 1.25rem; gap: 1rem; display: flex; flex-direction: column }
fieldset { border: 0; padding: 0; margin: 0; display: flex; flex-direction: column; gap: .7rem }
legend { font-weight: 700; color: var(--primary-600); margin-bottom: .5rem; padding: 0 }
.two { display: grid; grid-template-columns: 1fr 1fr; gap: .7rem }
@media (max-width: 560px) { .two { grid-template-columns: 1fr } }
.hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden }
.consent { display: flex; gap: .55rem; align-items: flex-start; font-size: .9rem; line-height: 1.45 }
.consent input { margin-top: .2rem; flex: none }
.request .btn { align-self: flex-start; min-height: 44px }
.small { font-size: .82rem; margin: 0 }
.done { text-align: center; padding: 2rem 1.25rem; color: var(--text) }
.done svg { color: var(--ok) }
.done h2 { margin: .4rem 0 .5rem }
</style>
