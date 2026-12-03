# RGPD et conformité CNIL — Dive Training

> Ce document est un **modèle de travail**, pas un avis juridique. Faites relire les textes
> (mentions légales, politique de confidentialité, contrat de sous-traitance) par une personne compétente
> avant la mise en ligne publique, et adaptez-les à votre situation réelle (hébergeur, statut de l'éditeur…).

## 1. Qui fait quoi

| Acteur | Rôle RGPD | Pour quelles données |
|---|---|---|
| Chaque **club** | Responsable de traitement | Comptes de ses encadrants, élèves, stagiaires, planning, évaluations |
| L'**éditeur** de l'instance (variables `LEGAL_*`) | Sous-traitant des clubs (art. 28) | Hébergement et fonctionnement du service |
| L'**éditeur** | Responsable de traitement | Demandes de création de club, sécurité du service |
| L'**hébergeur** | Sous-traitant ultérieur | Infrastructure |

Conséquences pratiques :

- **Signer avec chaque club un contrat de sous-traitance** (ou des conditions d'utilisation qui en tiennent lieu)
  contenant les clauses de l'art. 28.3. Modèle de la CNIL : *Guide du sous-traitant* (cnil.fr). Points à couvrir :
  - objet, durée, nature et finalité ;
  - instructions documentées du club ;
  - confidentialité ;
  - sécurité ;
  - sous-traitants ultérieurs (l'hébergeur) ;
  - aide à l'exercice des droits ;
  - notification des violations sous 72 h ;
  - suppression ou restitution des données en fin de contrat ;
  - audits.
- Vérifier que **l'hébergeur est dans l'Union européenne** (sinon, encadrer le transfert).
  La politique de confidentialité ne mentionne pas de transfert hors UE.
- Le **super administrateur** voit tous les clubs : limiter ce rôle au strict nécessaire (ouverture des clubs, support),
  c'est écrit dans la politique de confidentialité.

## 2. Registre des activités de traitement (art. 30)

Chaque club tient son propre registre ; les fiches ci-dessous peuvent y être reprises.
L'éditeur tient le registre de ses traitements et la liste des traitements faits pour le compte des clubs.

### Fiche 1 — Organisation des séances et des directeurs de plongée (club)

| | |
|---|---|
| Finalité | Planning des lignes d'eau, sections, présences (« qui fait bouteille »), désignation des DP |
| Base légale | Intérêt légitime du club à organiser son activité (art. 6.1.f), dans le cadre de l'adhésion |
| Personnes | Encadrants, élèves |
| Données | Nom, e-mail, téléphone (facultatif), niveau d'encadrement (E1-E4, TSI), droits, sections ; élèves : prénom, nom, niveau, sections, présences |
| Destinataires | Encadrants du club selon leurs droits ; destinataires des liens de partage du planning |
| Durées | Compte : tant qu'il est rattaché à un club actif, puis 3 ans après la dernière connexion ; présences : 2 ans |
| Sécurité | Voir § 5 |

### Fiche 2 — Suivi pédagogique des formations (club)

| | |
|---|---|
| Finalité | Évaluation des compétences (grilles inspirées du MFT FFESSM), livret, délivrance des niveaux |
| Base légale | Exécution de l'adhésion et de la formation / intérêt légitime (art. 6.1.b et f) |
| Personnes | Stagiaires (dont **mineurs**), encadrants évaluateurs |
| Données | Identité, n° de licence (facultatif), cursus, évaluations, observations, qualifications délivrées, nom de l'évaluateur |
| Destinataires | Encadrants du club ; le stagiaire ou ses représentants légaux par lien de partage |
| Durées | Tant que le stagiaire est actif ; **3 ans après l'archivage** de la fiche, puis suppression automatique |
| Données sensibles | **Aucune donnée de santé** : ne pas inscrire d'information médicale dans les observations libres |

### Fiche 3 — Demandes de création de club (éditeur)

| | |
|---|---|
| Finalité | Répondre aux demandes et ouvrir l'espace du club |
| Base légale | Mesures précontractuelles (art. 6.1.b) ; case de consentement à l'information |
| Données | Nom du club, ville, fédération, nom, e-mail, téléphone (facultatif), message |
| Destinataires | Super administrateur |
| Durée | 1 an après traitement (ou après dépôt si jamais traitée), suppression automatique |

## 3. Durées de conservation

Elles sont appliquées automatiquement par `php bin/console app:rgpd:purge`.
La commande est lancée à chaque démarrage du conteneur backend.
Pour une instance qui tourne longtemps sans redémarrer, planifiez-la, par exemple une fois par semaine :

```cron
0 3 * * 1 docker compose exec -T backend php bin/console app:rgpd:purge
```

`--dry-run` affiche ce qui serait supprimé, sans rien supprimer.

| Données | Durée | Point de départ |
|---|---|---|
| Fiche élève / stagiaire archivée (cursus, évaluations, présences, liens) | 3 ans | archivage |
| Présences | 2 ans | date du créneau |
| Liens de partage expirés | 3 mois | expiration |
| Demandes de création de club | 1 an | traitement (ou dépôt) |
| Comptes sans club actif | 3 ans | dernière connexion |

Les durées sont définies dans `backend/src/Command/RgpdPurgeCommand.php` (`RETENTION`) et reprises dans
`frontend/src/composables/site.ts` (texte de la politique de confidentialité) : modifier les deux ensemble.

## 4. Droits des personnes

| Droit | Où |
|---|---|
| Accès, portabilité | « Mon compte » → *Télécharger mes données* (JSON, tous clubs) ; stagiaire : PDF du livret |
| Rectification | « Mon compte » (profil) ; fiche stagiaire (responsable pédagogique) |
| Effacement | « Mon compte » → *Supprimer mon compte* ; fiche stagiaire → *Supprimer définitivement* (droit Pédagogie) ; demandes de club : écran Clubs |
| Opposition, limitation | Demande au club (ou au contact `LEGAL_DPO_EMAIL`), traitée à la main |

- Délai de réponse : 1 mois (prolongeable de 2 mois si la demande est complexe), art. 12.3.
- Suppression d'un compte :
  - elle est refusée pour le dernier administrateur d'un club et pour le dernier super administrateur ;
  - les évaluations faites restent dans les livrets avec le nom de l'encadrant (preuve de la formation), sans lien avec le compte.

## 5. Mesures de sécurité (art. 32)

- HTTPS obligatoire (Traefik, certificats Let's Encrypt).
- Mots de passe hachés (algorithme « auto » de Symfony), 8 caractères minimum.
- Jetons de session de 8 h, aucun cookie.
- Cloisonnement des clubs au niveau de la base : filtre Doctrine sur toutes les entités d'un club, testé dans `ClubIsolationTest`.
- Droits par club : Planning, Pédagogie, Administration, Consultation en lecture seule.
- « Voir en tant que » réservé aux administrateurs, en lecture seule, limité à 1 h.
- Liens de partage :
  - durée limitée et révocables ;
  - code d'accès facultatif, avec blocage après plusieurs codes erronés ;
  - `noindex`.
- Anti-spam du formulaire public : champ piège, 3 demandes par e-mail et par jour, 50 par jour au total.
- **À faire par l'exploitant** :
  - sauvegardes chiffrées de la base, et tester leur restauration ;
  - mises à jour régulières (images Docker, dépendances) ;
  - accès SSH au serveur limité ;
  - procédure en cas de violation de données : notification à la CNIL sous 72 h (art. 33) et registre des violations.

## 6. Cookies et traceurs

Aucun cookie, aucune mesure d'audience, aucun service tiers chargé dans les pages.
Le stockage local du navigateur ne contient que ce qui est strictement nécessaire :

- jeton de connexion ;
- club choisi ;
- choix d'affichage ;
- cache de l'application (PWA).

Ces éléments sont exemptés de consentement (art. 82 de la loi Informatique et Libertés, lignes directrices CNIL) : **pas de bandeau cookies**.
Si vous ajoutez un outil de statistiques, choisissez-en un exempté (configuration CNIL) ou ajoutez un recueil du consentement.

## 7. Information des personnes : ce que le club doit faire

La politique de confidentialité (`/confidentialite`) informe les utilisateurs. Le club doit en plus :

1. **Informer ses adhérents** à l'inscription (bulletin d'adhésion ou règlement intérieur). Proposition de texte :

   > Le club utilise l'application Dive Training pour organiser les séances (planning, présences, directeurs de plongée)
   > et suivre la formation des plongeurs (évaluations, livret). Les données (identité, niveau, n° de licence, présences,
   > évaluations) sont accessibles aux encadrants du club et conservées 3 ans après la fin de votre activité au club.
   > Vous pouvez y accéder, les faire rectifier ou effacer en vous adressant au club : [contact du club].
   > Plus d'informations : [adresse de l'instance]/confidentialite.

2. **Pour les mineurs** :
   - remettre cette information aux représentants légaux et l'expliquer simplement au mineur ;
   - la base légale n'est pas le consentement, donc l'accord parental au titre de l'art. 8 n'est pas requis, mais l'information l'est ;
   - transmettre le livret par lien sur demande uniquement, de préférence avec un code d'accès.
3. **Former les encadrants** :
   - ne pas écrire de données de santé ni de jugement personnel dans les observations ;
   - ne pas diffuser les liens de partage au-delà des personnes concernées.
4. **Archiver** les stagiaires qui quittent le club, pour que la durée de conservation démarre.

## 8. Mentions légales (LCEN, art. 6 III et 19)

Renseigner les variables `LEGAL_*` dans `.env` (voir `.env.example`), puis redémarrer le backend :

- éditeur : nom, statut, adresse, contact ;
- directeur ou directrice de la publication ;
- hébergeur : nom, adresse, contact.

Tant qu'elles manquent, la page `/mentions-legales` affiche « à compléter » et un avertissement.

## 9. Liste de contrôle avant ouverture au public

- [ ] Variables `LEGAL_*` renseignées, pages relues
- [ ] Hébergeur dans l'UE ; contrat de l'hébergeur vérifié (clauses art. 28)
- [ ] Contrat de sous-traitance / conditions d'utilisation proposés aux clubs
- [ ] Registre de l'éditeur tenu (fiche 3 et traitements pour le compte des clubs)
- [ ] Sauvegardes chiffrées et testées ; procédure de violation de données écrite
- [ ] Purge planifiée si le backend ne redémarre pas régulièrement
- [ ] Texte d'information transmis aux clubs (§ 7)
- [ ] Super administrateurs limités au strict nécessaire
