# Dive Training
Planning d'occupation des lignes d'eau du club de plongée : créneaux, plan habituel et exceptions par date, sections, suivi « qui fait bouteille ».

Stack : Symfony 7 (API JWT) · Vue 3 + Vite + Pinia · PostgreSQL · Docker · Traefik. Proposition détaillée : [docs/PROPOSITION.md](docs/PROPOSITION.md).

## Clubs
Plusieurs clubs indépendants partagent l'application (une seule adresse) : chacun a ses comptes, sections, bassins, créneaux, DP, stagiaires et **cursus** (copie des cursus de référence du MFT à la création du club, puis adaptés par le club).
- Un compte peut appartenir à **plusieurs clubs**, avec des droits différents dans chacun ; il change de club avec le sélecteur de l'en-tête (ou le menu « Plus » sur mobile).
- Le **super administrateur** (compte `ADMIN_EMAIL`) accède à tous les clubs avec tous les droits et gère les clubs (menu « Clubs ») : création avec son premier administrateur, renommage, archivage.
- Le niveau E1–E4, le TSI, le nom, l'e-mail et le mot de passe sont personnels ; un administrateur de club ne les modifie que pour un compte qui n'appartient qu'à son club.

## Site public, mentions légales et RGPD
- Pages publiques :
  - `/` : présentation, pour les visiteurs ; un compte connecté arrive sur sa page d'accueil ;
  - `/mentions-legales` ;
  - `/confidentialite` ;
  - `/demande-club` : formulaire de demande de création de club. Les demandes apparaissent dans le menu « Clubs » du super administrateur, qui crée le club à partir de la demande ou la refuse.
- Mentions légales : renseigner les variables `LEGAL_*` de `.env` (éditeur, directeur de publication, hébergeur, contact RGPD).
- Droits des personnes :
  - « Mon compte » : *Télécharger mes données*, *Supprimer mon compte* ;
  - fiche stagiaire : *Supprimer définitivement* (droit Pédagogie).
- Durées de conservation appliquées par `php bin/console app:rgpd:purge`, lancée à chaque démarrage (`--dry-run` pour simuler).
- Aucun cookie ni traceur : pas de bandeau de consentement.
- Registre des traitements, sous-traitance, information des adhérents et des mineurs, liste de contrôle : [docs/RGPD.md](docs/RGPD.md). **À faire relire** : ce n'est pas un avis juridique.

## Comptes et droits
Les encadrants ont un compte, ainsi que, si besoin, des comptes de **consultation** (bureau). Les élèves sont de simples fiches.

Droits dans l'application (cumulables) :
- **Encadrant** (tout compte, sans case cochée) : consulte le planning et les DP, gère les élèves de ses sections, évalue leurs stagiaires, note les bouteilles.
- **Planning** (`ROLE_PLANNING`) : créneaux, plan habituel, exceptions, cases du planning, bassins et lignes, directeurs de plongée (inscription, répartition), partage du planning, création des sections.
- **Pédagogie** (`ROLE_TRAINING`) : tous les stagiaires, encadrants et responsables des sections, cursus, examens, annulation d'une délivrance.
- **Administration** (`ROLE_ADMIN`) : comptes, import, « voir en tant que » ; et tous les autres droits.
- **Consultation** (`ROLE_VIEWER`) : lecture seule, exclusif des autres droits (président, secrétaire…).

Chaque section peut avoir un **responsable** (choisi par le droit Pédagogie) : il choisit les encadrants de sa section.
Indépendamment des droits : **qualifications FFESSM** (niveau E1 à E4, TSI, DP) et **fonction au club** (président ou délégué : délivre le N1).

**Premier compte** : renseignez `ADMIN_EMAIL` / `ADMIN_PASSWORD` dans `.env` ; au démarrage du backend, s'il n'existe aucun administrateur actif, ce compte est créé (ou, s'il existe déjà, promu administrateur sans changer son mot de passe). Ensuite tout se fait dans l'application.
L'e-mail de connexion ignore majuscules et espaces. Chacun peut changer son mot de passe (clic sur son nom).

En secours, en ligne de commande :
```
docker compose exec backend php bin/console app:user:create jean@club.fr "Jean" 'motdepasse' ROLE_PLANNING ROLE_TRAINING
docker compose exec backend php bin/console app:user:password jean@club.fr 'nouveaumotdepasse'
```

**Mon compte** (clic sur son nom) : nom, e-mail (avec le mot de passe actuel), téléphone, couleur de l'avatar ; préférences enregistrées sur le compte (page d'accueil, vue du planning Jour/Mois, « seulement mes accès ») ; mes sections ; mot de passe ; installation et version de l'application.

**Comptes** (administrateurs) : recherche et filtres, sections encadrées et dernière connexion de chacun, modification (nom, e-mail, téléphone, rôle), mot de passe généré automatiquement avec identifiants à copier, désactivation.

**L'administrateur n'arrive pas à se connecter ?**
```
docker compose logs backend | grep -i admin        # diagnostic affiché à chaque démarrage
docker compose exec backend php bin/console app:user:list
docker compose exec backend php bin/console app:admin:reset vous@club.fr 'nouveaumotdepasse'
```
`app:admin:reset` crée le compte s'il n'existe pas, sinon le réactive, lui donne le rôle administrateur et remplace son mot de passe (sans arguments : valeurs de `ADMIN_EMAIL` / `ADMIN_PASSWORD`). `ADMIN_PASSWORD` ne sert qu'à la création du tout premier compte ; un `$` dans `.env` doit être protégé par des apostrophes.

**Diagnostic** : `https://<DOMAIN>/api/health` doit renvoyer du JSON (`api`, `database`, `jwtKeys`, `hasUsers`). Une page HTML ou une erreur du front veut dire que Traefik n'envoie pas `/api` au backend.

## Le planning des lignes d'eau
L'application sert à **planifier l'occupation des lignes d'eau** : pour chaque créneau du club et chaque date, quelle section occupe quelle ligne. Les encadrants voient ainsi à quoi leurs sections ont accès.

- **Créneaux** (droit Planning) : jours et horaires où le club a la piscine (ex. lundi et mercredi 20:00–22:00), **bassins disponibles** (une case par bassin, puis les lignes à fermer si besoin), et **plan habituel** (ligne → section) valable à chaque occurrence.
- **Ligne partagée** : une ligne peut être attribuée à **deux sections** (« + partager… » dans le plan habituel et les exceptions, ou deux sections cochées dans le planning). Dans le planning, la case montre les deux sections l'une au-dessus de l'autre.
- **Exceptions** (droit Planning, dans Créneaux) : pour certaines dates le plan change.
  - Règle **chaque mois** (1er, 2e, 3e, 4e ou dernier lundi…, période facultative) ou **date précise** (l'emporte sur une règle mensuelle).
  - Créneau **annulé** ce jour-là, ou lignes **réattribuées** / **libérées** (« Tout le bassin → » pour aller vite).
  - Exemple : « le 1er lundi de chaque mois, Fosse → Apnée ».
- **Planning** (page d'accueil) : un tableau, une ligne par date de créneau, une colonne par ligne d'eau, la case à la couleur de la section ; vue **Mois** (par défaut, semaines séparées par un bandeau) ou **Semaine** ; « Mes lignes » résume les prochaines dates de vos sections.
  - **Droit Planning** : clic sur une case pour la changer **ce jour-là seulement** (une section, libre, ou « comme d'habitude » ; option « tout le bassin ») ; clic sur la date pour **annuler / rétablir** le créneau ce jour-là.
  - **Bouteilles** : clic sur une case de section (ou la colonne Bouteilles) : élèves de la section avec la case « bouteille » pour cette date. Modifiable par les encadrants de la section et le droit Planning ; consultable par tous.
- **Export PDF** : bouton « PDF » du planning (tous les comptes) : la semaine ou le mois affiché, en A4 paysage, aux couleurs des sections (un mois tient sur une page).
- **Lien de partage** (droit Planning, bouton « Partager ») : adresse publique `…/partage/<jeton>` pour consulter le planning **sans compte**, en lecture seule, sans élèves ni bouteilles, avec son propre bouton PDF. Nom et date d'expiration facultatifs ; « Révoquer » coupe l'accès immédiatement.
- **Sections** : nom (renommable avec le crayon ✎, ainsi que le niveau visé et la saison), couleur, encadrants, élèves, et **« utilise des bouteilles »** (oui par défaut). Une section sans bouteilles (apnée, nage…) n'apparaît pas dans la colonne Bouteilles du planning.
- Les heures sont celles du club (`APP_TIMEZONE`, Europe/Paris par défaut), heure d'été comprise.

## Application mobile (PWA)
L'application est une PWA : installable sur téléphone et ordinateur. Le bouton **Installer** (en-tête, page de connexion, menu « Plus » sur mobile, « Mon compte ») ouvre l'invite du navigateur quand elle existe (Chrome, Edge, Android), sinon une fenêtre explique la marche à suivre (iPhone : Safari → Partager → « Sur l'écran d'accueil »), interface adaptée au mobile avec barre d'onglets, fonctionne hors ligne pour l'affichage (les données nécessitent le réseau). Installation possible uniquement en HTTPS (mode production ou développement).

## Lancer (Docker + Traefik)
```
cp .env.example .env
docker compose up -d --build          # PRODUCTION (par défaut), branchée sur VOTRE Traefik
```
Traefik n'est pas fourni : renseignez dans `.env` le réseau (`TRAEFIK_NETWORK`), l'entrypoint (`TRAEFIK_ENTRYPOINT`) et le resolver (`CERT_RESOLVER`) de votre Traefik, ainsi que `DOMAIN`.

Mise à jour du serveur :
```
git pull
docker compose up -d --build
```

Mode développement (rechargement à chaud, erreurs détaillées) — à ne pas utiliser sur le serveur :
```
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build
```

## Développement sans Docker
```
cd backend && composer install && php bin/console doctrine:migrations:migrate && symfony server:start   # ou php -S localhost:8000 -t public
cd frontend && npm install && npm run dev
```
Tests backend : `cd backend && vendor/bin/phpunit` (SQLite, règles de conflit et rôles).

## API principale
`POST /api/login_check` · `GET|PUT /api/me` · `GET|POST /api/pools`, `PUT|DELETE /api/pools/{id}`, `PUT|DELETE /api/lanes/{id}` ·
`GET|POST /api/sections` (+ `/divers`, `/instructors`) · `GET|POST /api/divers` ·
`GET|POST|PUT|DELETE /api/slots` · `PUT /api/slots/{id}/allocations` (plan habituel) · `POST /api/slots/{id}/overrides`, `PUT|DELETE /api/overrides/{id}` (exceptions) ·
`PUT /api/slots/{id}/dates/{date}` (modification ponctuelle) · `GET /api/planning?from&to` · `GET /api/planning/pdf?from&to&title` · `GET|POST|DELETE /api/share-links` · `GET /api/public/{jeton}` (+ `/planning`, `/pdf`, sans compte) · `GET|PUT /api/presences` (bouteilles).
