<script setup lang="ts">
import { computed } from 'vue'
import SiteFooter from '../components/SiteFooter.vue'
import { RETENTION, useSiteInfo } from '../composables/site'

/** Politique de confidentialité (RGPD, art. 13 et 14) et information sur le stockage local (art. 82 de la loi Informatique et Libertés). */
const info = useSiteInfo()
const publisher = computed(() => info.value?.publisher.name ?? 'l\'éditeur du site')
const contact = computed(() => info.value?.dpoEmail)
</script>

<template>
  <article class="legal">
    <router-link to="/presentation" class="back">← Dive Training</router-link>
    <h1>Politique de confidentialité</h1>
    <p>Dive Training aide les clubs de plongée à organiser leurs activités. Cette page explique quelles données personnelles sont traitées,
      pourquoi, par qui, combien de temps, et comment exercer vos droits.</p>
    <ol class="toc">
      <li><a href="#roles">Qui est responsable ?</a></li>
      <li><a href="#donnees">Données traitées et finalités</a></li>
      <li><a href="#mineurs">Stagiaires mineurs</a></li>
      <li><a href="#destinataires">Qui y a accès ?</a></li>
      <li><a href="#durees">Durées de conservation</a></li>
      <li><a href="#cookies">Cookies et stockage local</a></li>
      <li><a href="#securite">Sécurité</a></li>
      <li><a href="#droits">Vos droits</a></li>
    </ol>

    <h2 id="roles">1. Qui est responsable ?</h2>
    <ul>
      <li><strong>Chaque club</strong> est responsable de traitement des données de ses membres, encadrants et stagiaires qu'il enregistre dans son espace
        (planning, sections, suivi des formations). C'est à lui que vous adressez en priorité vos demandes concernant ces données.</li>
      <li><strong>{{ publisher }}</strong>, éditeur de Dive Training, agit pour le compte des clubs en tant que <em>sous-traitant</em> (article 28 du RGPD) :
        il héberge et fait fonctionner le service, sans utiliser les données des clubs pour son propre compte.</li>
      <li>{{ publisher }} est responsable de traitement pour les <strong>demandes de création de club</strong> envoyées par le formulaire public
        et pour la sécurité du service (comptes, connexions).</li>
    </ul>

    <h2 id="donnees">2. Données traitées et finalités</h2>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Personnes</th><th>Données</th><th>Finalité</th><th>Base légale</th></tr></thead>
        <tbody>
          <tr><td>Encadrants et membres ayant un compte</td>
            <td>Nom, e-mail, téléphone (facultatif), niveau d'encadrement (E1 à E4, TSI), clubs et droits, sections encadrées, dates de directeur de plongée,
              préférences d'affichage, dates de création et de dernière connexion</td>
            <td>Accès au service, organisation des séances, répartition des directeurs de plongée</td>
            <td>Intérêt légitime du club à organiser son activité (art. 6.1.f), dans le cadre de l'adhésion</td></tr>
          <tr><td>Élèves et stagiaires</td>
            <td>Prénom, nom, niveau, numéro de licence (facultatif), sections, présences (« qui fait bouteille »), cursus suivis, évaluations,
              observations des encadrants, qualifications délivrées</td>
            <td>Organisation des séances et suivi pédagogique de la formation</td>
            <td>Intérêt légitime du club / exécution de l'adhésion et de la formation (art. 6.1.b et f)</td></tr>
          <tr><td>Personnes demandant la création d'un club</td>
            <td>Nom du club, ville, fédération, nom, e-mail, téléphone (facultatif), message</td>
            <td>Répondre à la demande et ouvrir l'espace du club</td>
            <td>Mesures précontractuelles prises à votre demande (art. 6.1.b)</td></tr>
          <tr><td>Destinataires d'un lien de partage</td>
            <td>Date de la dernière ouverture et nombre d'ouvertures du lien (aucune donnée sur la personne)</td>
            <td>Permettre au club de savoir si un lien est utilisé et de le révoquer</td>
            <td>Intérêt légitime (art. 6.1.f)</td></tr>
        </tbody>
      </table>
    </div>
    <p><strong>Aucune donnée de santé</strong> n'est demandée : le certificat médical et les aptitudes médicales ne sont pas gérés par Dive Training.
      Les encadrants ne doivent pas en inscrire dans les observations libres. Aucune décision automatisée n'est prise :
      la répartition automatique des directeurs de plongée est une proposition que le club peut modifier.</p>

    <h2 id="mineurs">3. Stagiaires mineurs</h2>
    <p>Les clubs peuvent suivre la formation de stagiaires mineurs. Le club informe le stagiaire et ses représentants légaux de ce suivi,
      dans des termes adaptés à son âge, lors de l'inscription au club. Les représentants légaux exercent les droits du mineur ;
      un mineur de 15 ans ou plus peut aussi les exercer lui-même. Un mineur n'a pas de compte : il consulte son livret
      par un lien que le club lui transmet à sa demande.</p>

    <h2 id="destinataires">4. Qui y a accès ?</h2>
    <ul>
      <li>Dans un club : ses encadrants, selon les droits que le club leur donne (planning, pédagogie, administration, consultation).
        Les données d'un club ne sont jamais visibles depuis un autre club.</li>
      <li>Les personnes à qui le club envoie un lien de partage (planning, ou livret d'un stagiaire), pendant la durée de validité du lien.</li>
      <li>L'éditeur et son hébergeur (voir les <router-link to="/mentions-legales">mentions légales</router-link>), uniquement pour faire fonctionner le service.
        Le super administrateur de la plateforme peut accéder aux espaces des clubs pour les ouvrir et pour le support technique.</li>
    </ul>
    <p>Les données ne sont ni vendues, ni louées, ni utilisées à des fins publicitaires.</p>

    <h2 id="durees">5. Durées de conservation</h2>
    <ul>
      <li>Compte : tant qu'il est rattaché à un club actif ; supprimé {{ RETENTION.inactiveAccounts }}. Vous pouvez le supprimer vous-même à tout moment.</li>
      <li>Fiche d'un élève ou d'un stagiaire : tant qu'il est actif au club ; supprimée {{ RETENTION.archivedDivers }}, ou à tout moment à la demande.</li>
      <li>Présences (« qui fait bouteille ») : {{ RETENTION.presences }}.</li>
      <li>Liens de partage : supprimés {{ RETENTION.expiredLinks }}.</li>
      <li>Demandes de création de club : {{ RETENTION.clubRequests }}.</li>
    </ul>
    <p>Ces suppressions sont automatiques. Les évaluations restent dans le livret du stagiaire avec le nom de l'encadrant qui les a faites,
      y compris si son compte est supprimé : elles attestent de la formation suivie.</p>

    <h2 id="cookies">6. Cookies et stockage local</h2>
    <p>Dive Training <strong>ne dépose aucun cookie</strong> et n'utilise aucun outil de mesure d'audience, de publicité ou de réseau social.
      L'application enregistre seulement dans votre navigateur (stockage local) ce qui est strictement nécessaire à son fonctionnement :
      le jeton de connexion, le club choisi et quelques choix d'affichage, ainsi que les fichiers de l'application pour qu'elle s'ouvre rapidement.
      Ces informations, exemptées de consentement, ne quittent pas votre appareil et sont effacées à la déconnexion (jeton) ou en vidant les données du site.</p>

    <h2 id="securite">7. Sécurité</h2>
    <ul>
      <li>Connexions chiffrées (HTTPS) ; mots de passe enregistrés sous forme hachée, jamais en clair.</li>
      <li>Sessions limitées dans le temps ; droits d'accès par club et par fonction ; comptes de consultation en lecture seule.</li>
      <li>Liens de partage à durée limitée, révocables, protégés par un code si le club le souhaite, avec blocage après plusieurs codes erronés ; pages non indexées par les moteurs de recherche.</li>
    </ul>

    <h2 id="droits">8. Vos droits</h2>
    <p>Vous disposez des droits d'accès, de rectification, d'effacement, de limitation, d'opposition et de portabilité de vos données
      (articles 15 à 21 du RGPD), ainsi que du droit de définir des directives sur leur sort après votre décès.</p>
    <ul>
      <li><strong>Encadrants</strong> : dans « Mon compte », vous pouvez corriger votre profil, <strong>télécharger vos données</strong> et <strong>supprimer votre compte</strong>.</li>
      <li><strong>Stagiaires et élèves</strong> : adressez-vous au club (un responsable pédagogique peut corriger, exporter en PDF ou supprimer définitivement une fiche).</li>
      <li>Pour toute autre demande, ou si le club ne vous répond pas :
        <a v-if="contact" :href="`mailto:${contact}`">{{ contact }}</a><template v-else>contact de l'éditeur indiqué dans les mentions légales</template>.
        Une réponse vous est apportée dans un délai d'un mois.</li>
    </ul>
    <p>Si vous estimez, après nous avoir contactés, que vos droits ne sont pas respectés, vous pouvez adresser une réclamation à la
      <a href="https://www.cnil.fr/fr/plaintes" target="_blank" rel="noopener">CNIL</a> (3 place de Fontenoy, TSA 80715, 75334 Paris Cedex 07).</p>
    <p v-if="info?.updatedAt" class="muted">Dernière mise à jour : {{ info.updatedAt }}</p>
    <SiteFooter />
  </article>
</template>

<style src="./legal.css" scoped></style>
