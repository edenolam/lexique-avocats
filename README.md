# Lexique Avocats

Plateforme PHP native permettant de rechercher un avocat par spécialité et géolocalisation, consulter sa fiche et prendre rendez-vous en présentiel ou en visioconférence.

## Prérequis

- PHP 8.4.x avec PDO SQLite
- Composer 2

## Installation

```bash
composer install
cp .env.example .env
composer migrate
composer serve
```

L'API de contrôle est ensuite disponible sur `http://localhost:8000/health`.

L'interface web est disponible sur `http://localhost:8000/` ou `http://localhost:8000/app`. L'index technique des routes reste accessible sur `/api`.

Le script `public/index.php` sert de contrôleur frontal : toutes les URL qui ne correspondent pas à un fichier public lui sont transmises.

## Commandes

```bash
composer test
composer migrate
composer serve
```

## API d'identité

Les requêtes d'écriture acceptent un corps JSON. Exemple d'inscription :

```bash
curl -X POST http://localhost:8000/auth/register/client \
  -H 'Content-Type: application/json' \
  -d '{"email":"client@example.com","password":"MotDePasse123"}'
```

Routes disponibles :

- `POST /auth/register/client`
- `POST /auth/register/lawyer`
- `POST /auth/login`
- `POST /auth/logout`
- `GET /auth/me`

## Fiches avocats

- `GET /specialties` : référentiel des spécialités
- `PUT /lawyer/profile` : création ou modification de la fiche de l'avocat connecté
- `GET /lawyers/{id}` : consultation d'une fiche publiée, ou de son propre brouillon

Exemple de fiche :

```json
{
  "first_name": "Jeanne",
  "last_name": "Martin",
  "bar_name": "Barreau de Paris",
  "registration_number": "BAR-12345",
  "biography": "Avocate en droit de la famille.",
  "address_line": "1 rue de Paris",
  "postal_code": "75001",
  "city": "Paris",
  "latitude": 48.8566,
  "longitude": 2.3522,
  "accepts_video": true,
  "accepts_in_person": true,
  "specialty_ids": [1]
}
```

Une nouvelle fiche reste au statut `draft` jusqu'à sa soumission et sa validation administrative.

### Publication et recherche

- `POST /lawyer/profile/submit` : soumettre sa fiche complète
- `POST /admin/lawyers/{id}/approve` : publier une fiche
- `POST /admin/lawyers/{id}/reject` : rejeter avec un corps `{"reason":"..."}`
- `GET /lawyers` : rechercher les fiches publiées

Filtres de recherche disponibles : `city`, `specialty_id`, `latitude`, `longitude`, `radius_km`, `page` et `per_page`. Le rayon maximal est de 300 km et une page contient au maximum 50 résultats.

Exemple :

```text
GET /lawyers?specialty_id=1&latitude=48.8566&longitude=2.3522&radius_km=20
```

### Premier administrateur

Le rôle administrateur n'est jamais proposé par l'inscription publique. Après les migrations, créez-le en passant le mot de passe par une variable d'environnement :

```bash
ADMIN_PASSWORD='UnMotDePasseSolide123' composer create-admin -- admin@example.com
```

## Prestations et tarifs

Routes réservées à l'avocat connecté :

- `POST /lawyer/services` : créer une prestation
- `GET /lawyer/services` : lister toutes ses prestations
- `PUT /lawyer/services/{id}` : modifier une prestation
- `DELETE /lawyer/services/{id}` : désactiver une prestation
- `POST /lawyer/services/{id}/activate` : réactiver une prestation

Route publique :

- `GET /lawyers/{id}/services` : prestations actives d'une fiche publiée

Le tarif est transmis et enregistré en centimes d'euro. Les modes acceptés sont `video`, `in_person` et `both`.

```json
{
  "title": "Première consultation",
  "description": "Analyse initiale du dossier",
  "duration_minutes": 60,
  "price_cents": 15000,
  "mode": "both"
}
```

## Disponibilités

Routes réservées à l'avocat connecté :

- `PUT /lawyer/availability/weekly` : remplacer les plages hebdomadaires et le fuseau horaire
- `GET /lawyer/availability` : consulter son planning et ses absences
- `POST /lawyer/availability/time-off` : ajouter une absence au format ISO 8601
- `DELETE /lawyer/availability/time-off/{id}` : supprimer une absence

Route publique :

- `GET /lawyers/{id}/slots?service_id=1&from=2026-08-03&to=2026-08-10`

Les jours utilisent la norme ISO : `1` pour lundi et `7` pour dimanche. La génération est limitée à 31 jours et adapte les créneaux à la durée de la prestation.

```json
{
  "timezone": "Europe/Paris",
  "rules": [
    {"weekday": 1, "start_time": "09:00", "end_time": "12:00"},
    {"weekday": 1, "start_time": "14:00", "end_time": "18:00"}
  ]
}
```

## Rendez-vous

Routes accessibles selon le rôle et la propriété du rendez-vous :

- `POST /appointments` : réserver un créneau avec un compte client
- `GET /appointments` : agenda du client ou de l'avocat connecté
- `POST /appointments/{id}/cancel` : annuler avec un motif
- `PUT /appointments/{id}/reschedule` : reporter atomiquement le rendez-vous

```json
{
  "lawyer_id": 1,
  "service_id": 1,
  "mode": "video",
  "start_at": "2026-08-03T09:00:00+02:00"
}
```

Le tarif est figé au moment de la réservation. Les rendez-vous sont renvoyés en UTC, tandis que les créneaux publics conservent le fuseau horaire de l'avocat. Une transaction et une contrainte en base empêchent les doubles réservations.

## Sécurité HTTP et CSRF

Les routes `POST`, `PUT` et `DELETE` exigent l'en-tête `X-CSRF-Token`, à l'exception de la connexion et des inscriptions publiques. Le jeton et le cookie de session doivent provenir de la même requête :

```bash
curl -c cookies.txt http://localhost:8000/auth/csrf
curl -b cookies.txt \
  -H 'X-CSRF-Token: LE_JETON_RECU' \
  -X POST http://localhost:8000/auth/logout
```

La connexion est limitée à cinq échecs par couple adresse e-mail/adresse IP sur une fenêtre de quinze minutes. Une connexion réussie remet le compteur à zéro. Toutes les réponses comportent des en-têtes de sécurité et désactivent leur mise en cache.

## Notifications

- `GET /notifications` : consulter les 100 dernières notifications
- `GET /notifications?unread_only=true` : consulter uniquement les non-lues
- `POST /notifications/{id}/read` : marquer sa propre notification comme lue

Les confirmations, reports et annulations créent des notifications pour le client et l'avocat. Un rappel externe est programmé 24 heures avant le rendez-vous et automatiquement annulé lorsque le rendez-vous est annulé ou reporté.

Les événements externes utilisent une Outbox enregistrée dans la même transaction que le rendez-vous. Le worker de développement affiche les événements sur sa sortie standard :

```bash
composer notifications:dispatch
```

L'interface `NotificationSender` permettra de remplacer cet adaptateur par un fournisseur e-mail, SMS ou push sans modifier les cas d'utilisation.

## Visioconférence

- `POST /appointments/{id}/video-access` : générer un lien signé pour un participant
- `GET /video/join?token=...` : valider le lien et obtenir la salle autorisée

L'accès est réservé au client et à l'avocat du rendez-vous, uniquement pour un rendez-vous vidéo confirmé. La salle est accessible de 15 minutes avant le début à 30 minutes après la fin. Le jeton est signé, lié à l'utilisateur et expire à la fermeture de cette fenêtre.

Définissez impérativement un secret aléatoire d'au moins 32 caractères :

```dotenv
VIDEO_TOKEN_SECRET=un-secret-aleatoire-long-et-prive
```

L'adaptateur `LocalVideoRoomProvider` fournit actuellement des identifiants de salle opaques pour le développement. L'interface `VideoRoomProvider` est le point d'intégration prévu pour un fournisseur WebRTC réel. La configuration de production refuse de démarrer sans secret vidéo explicite.

## Paiements

- `POST /appointments/{id}/payment` avec `Idempotency-Key` : créer ou retrouver une intention
- `GET /appointments/{id}/payment` : consulter son paiement
- `POST /webhooks/payments/local` avec `X-Payment-Signature` : confirmer un paiement

Le montant provient exclusivement du tarif figé dans le rendez-vous. Une clé d'idempotence est obligatoire et un événement webhook ne peut être traité qu'une fois. Lorsqu'un rendez-vous payé est annulé, son paiement passe au statut `refunded` via le fournisseur abstrait.

```dotenv
PAYMENT_WEBHOOK_SECRET=un-secret-webhook-aleatoire-et-prive
```

`LocalPaymentGateway` sert au développement. L'interface `PaymentGateway` permet de brancher un prestataire réel. Les secrets vidéo et paiement sont obligatoires en production.

## Administration

Routes réservées au rôle `admin` :

- `GET /admin/dashboard` : volumes utilisateurs, modération, rendez-vous et chiffre d'affaires encaissé
- `GET /admin/users?role=client`
- `GET /admin/lawyers?status=pending_approval`
- `GET /admin/appointments?status=confirmed`
- `GET /admin/payments?status=succeeded`

Toutes les listes acceptent `page` et `per_page`, avec un maximum de 100 éléments. Les réponses ne contiennent ni mot de passe, ni référence fournisseur privée, ni clé d'idempotence.

## Qualité et observabilité

Le workflow [Tests et qualité PHP](.github/workflows/ci.yml) s’exécute à chaque push et à chaque pull request vers `main`. Il peut aussi être lancé manuellement depuis l’onglet Actions de GitHub. Sous PHP 8.4, il valide les fichiers Composer, installe les dépendances verrouillées puis exécute PHP_CodeSniffer, PHPStan et PHPUnit.

```bash
composer cs:check  # conformité PSR-12
composer cs:fix    # correction automatique
composer analyse   # PHPStan niveau 6
composer quality   # style, analyse et tests
```

Chaque réponse contient `X-Request-ID`. Un identifiant sûr fourni par le client est propagé ; sinon l'application en génère un. Les requêtes et erreurs sont journalisées en JSON sur `stderr`, sans corps HTTP, mot de passe, jeton ou signature. En production, les messages d'exception sont masqués dans les logs.

## Architecture

- `Domain` : règles métier et objets métier indépendants
- `Application` : cas d'utilisation
- `Infrastructure` : base de données et adaptateurs techniques
- `Presentation` : transport HTTP, requêtes, réponses et routage

Les dépendances vont de l'extérieur vers le domaine. Le domaine ne dépend ni de PDO ni du protocole HTTP.

## Déploiement Hostinger

Chaque push sur `main`, y compris une fusion, déclenche la publication après réussite de toute la matrice PHP. Les pull requests et les lancements manuels exécutent uniquement les contrôles. Les déploiements sont sérialisés. Une version dépassée est refusée par le serveur.

L’environnement GitHub `production` est limité à la branche `main`. Il contient la variable `HOSTINGER_TARGET` (utilisateur SSH et hôte) et le secret `HOSTINGER_DEPLOY_KEY`. La clé publique du serveur est épinglée dans `deploy/known_hosts`. La clé de déploiement est limitée par `restrict,command="..."` dans `authorized_keys` à l’exécution du script installé sur Hostinger. Lors d’une modification de `deploy/hostinger.sh`, contrôler et réinstaller ce script séparément dans `~/lexique-avocats/deploy.sh` avec le compte d’administration.

Le serveur récupère le commit public de `main` et crée une version privée dans `~/lexique-avocats/releases/`. Chaque version réutilise le fichier `.env` et le répertoire `var/` de `~/lexique-avocats/`. Le fichier `.htaccess` de production reste géré sur le serveur. Seuls le point d’entrée PHP et le répertoire `public/assets` sont publiés dans le dossier web.

Avant les migrations, le script sauvegarde SQLite, le point d’entrée et les ressources dans `~/lexique-avocats/backups/`. En cas d’échec des contrôles HTTP, il rétablit le code et les ressources précédents. La base active reste en place pour préserver les écritures. Prévoir des migrations rétrocompatibles et examiner tout échec de migration avant de relancer. Les sauvegardes et versions restent sur le serveur. Surveiller leur taille et conserver les versions référencées par les points d’entrée de production et de secours.

## Annuaire du Conseil national des barreaux

Les fiches publiques proviennent de l’[annuaire des avocats de France](https://www.data.gouv.fr/datasets/annuaire-des-avocats-de-france) (CNB, Licence Ouverte 2.0). Le fichier du 15 décembre 2026 contient 81 669 lignes. Une ligne avec un nom illisible a été écartée. Aucun compte ni créneau n’est créé.

Le workflow **Actualisation CNB** vérifie chaque jour à 03 h 37 UTC si le CNB a publié un nouvel export daté. On peut aussi le lancer depuis Actions sur `main`. Sur Hostinger, la commande SSH restreinte `refresh-cnb` exécute le script de la version active sous verrou. Le téléchargement est vérifié puis traité dans un répertoire privé temporaire. La publication remplace uniquement `var/database/cnb.sqlite`, avec une copie de secours `cnb.previous.sqlite`. Les fichiers utilisateurs et les secrets restent séparés.

Le traitement envoie les adresses professionnelles dédoublonnées au géocodeur IGN, sans les champs nom ni prénom. Une position est retenue pour une correspondance au numéro, de même code postal et de score au moins égal à 0,75. La mise à jour est bloquée si la couverture descend sous 80 %, si moins de 160 barreaux sont représentés, si le nombre de fiches sort de la plage de 95 à 115 % du précédent ou si SQLite échoue au contrôle d’intégrité. En cas d’échec, consulter le journal du workflow avant de relancer. Pour construire une base initiale, exécuter `python3 bin/build-directory.py fichier.csv AAAA-MM-JJ /tmp/cnb-nouveau.sqlite` avec le CSV original, sa date et un chemin libre.

La recherche `GET /lawyers?name=dupont&city=Paris` combine les termes du nom et du prénom dans les deux sens. Les fiches CNB indiquent la source, la date et les spécialités, sans identifiant de réservation. Les profils publiés restent prioritaires. Avec `latitude`, `longitude` et `radius_km`, seules les fiches localisées sont retournées, par distance dans chaque groupe.

## Carte des résultats

La carte couvre tous les résultats géolocalisés, indépendamment de la page de la liste. Une recherche sur `GET /lawyers?view=map` applique les mêmes filtres et renvoie `total` (y compris les fiches sans coordonnées) et `points` (triplets latitude, longitude, effectif). Les paramètres de pagination sont ignorés pour cette vue.

Le navigateur regroupe les positions proches à chaque zoom ou déplacement. Un clic sur un groupe rapproche la carte. Pour les cabinets partageant une position, les fiches sont chargées à la demande via `office_lat` et `office_lon` avec les mêmes filtres, par lots de 50. Une fiche sans coordonnées reste accessible dans la liste.

Leaflet est servi localement avec sa licence dans `public/assets/leaflet/`. Le navigateur demande les tuiles de la zone affichée à [OpenStreetMap](https://operations.osmfoundation.org/policies/tiles/). Les noms et les filtres de recherche ne sont pas transmis dans les requêtes de tuiles.

## Pages individuelles et référencement

Les résultats exposent `profile_url` pour ouvrir une page HTML rendue côté serveur sous `/avocats/{prenom-nom-ville-identifiant}`. La même adresse est accessible depuis l’aperçu d’un marqueur. Les brouillons et les identifiants absents renvoient une erreur 404. Un libellé obsolète associé à un identifiant valide redirige vers l’adresse canonique. Le domaine canonique est défini dans `LawyerUrl::ORIGIN` et dans `public/app.html`.

Le fichier `/robots.txt` déclare `/sitemap.xml`. Les sitemaps sont générés par lots de 5 000 fiches à partir de la version active du CNB et des seuls profils publiés sur la plateforme.

Pour une base CNB antérieure à cette évolution, exécuter `python3 bin/build-directory.py --index chemin-vers-copie.sqlite` sur une copie privée et inscriptible avant la mise en service. Vérifier les identifiants et remplacer le fichier actif sous verrou après sauvegarde. Lors des actualisations, le rapprochement utilise le barreau, le nom, le prénom et la date de serment, puis l’adresse pour distinguer les homonymes. Un changement d’identité, de barreau ou une correspondance ambiguë peut produire une nouvelle URL. Les identifiants internes ne sont pas des numéros officiels du CNB.

### Navigation dans l’annuaire

Depuis `/avocats/france`, les liens HTML mènent aux villes, spécialités et barreaux, puis aux fiches publiques. Les combinaisons comme `/avocats/paris/droit-du-travail` existent uniquement pour les spécialités renseignées. Les listes sont paginées par 50 avec `?page=2` et les URL canoniques figurent dans `/sitemap-pages.xml`.

Après `composer install`, la construction CNB appelle automatiquement PHP CLI pour préparer les tables de navigation. Pour mettre à niveau un ancien export, lancer `php bin/index-directory.php chemin/vers/copie.sqlite` sur une copie privée et inscriptible du fichier CNB. Contrôler son intégrité et la couverture des fiches avant de remplacer le fichier en lecture seule sous verrou de déploiement. Les profils locaux publiés sont ajoutés lors de la consultation.

### Coordonnées et revendications CNB

Exécuter `php bin/migrate.php` pour installer la migration 011. Pour le premier import, exécuter `python3 -B bin/contacts.py var/database` avec un annuaire CNB géocodé déjà présent. La tâche quotidienne `refresh-cnb.py` relance ensuite cet import même si l’export CNB est inchangé.

La requête Overpass télécharge les cabinets français identifiés par `office=lawyer` avec nom et coordonnées, sans transmettre les fiches CNB. Les données proviennent des [contributeurs OpenStreetMap sous ODbL](https://www.openstreetmap.org/copyright/fr). La recette de transformation est disponible dans `bin/contacts.py`. Seuls les noms complets normalisés identiques avec adresse et code postal identiques ou distance de 50 m au plus sont retenus, avec correspondance unique dans les deux sens. Le rapprochement peut comporter des erreurs. Le site affiche la source et sa date, sans déduire d’adresse e-mail. L’index privé `contacts.sqlite` est remplacé atomiquement. En cas d’échec du téléchargement, le dernier index reste disponible pour la même version CNB et la même adresse pendant 30 jours maximum.

1. Sur une fiche CNB, l’avocat ouvre « Revendiquer ou gérer ma fiche », se connecte ou crée un compte avocat, puis confirme sa demande. Un code privé apparaît dans son espace sur cette fiche.
2. Sur l’accueil, l’administrateur ouvre « Mon espace » puis « Ouvrir l’administration ». Il vérifie la fiche, le barreau et l’identité de l’avocat via un canal professionnel indépendant, par exemple un rappel au numéro confirmé auprès de l’ordre. Ne pas se fier aux coordonnées importées ni à l’adresse d’inscription seule. Confirmer avec l’avocat l’adresse du compte et lui faire lire son code pendant ce contrôle. Refuser en cas de doute.
3. « Valider » requiert ce code à usage unique. L’avocat peut alors publier ou effacer ses trois coordonnées sur sa fiche. Ces choix priment sur les imports. La révocation retire ses droits et ses données saisies. Les données automatiques peuvent alors réapparaître.
4. Traiter les signalements dans la même interface. « Masquer » bloque toutes les coordonnées, y compris lors des imports ultérieurs, jusqu’au rétablissement manuel. Les demandes sont consultées dans l’interface, sans notification par e-mail.

La revendication ne crée pas de deuxième fiche et n’active pas de créneau de rendez-vous.

### Retrait d’une fiche CNB après vérification de la demande

Le masquage des coordonnées laisse la fiche visible. Pour retirer toute la fiche publique, vérifier l’identité du demandeur et la fiche visée. Sur Hostinger, depuis la racine du déploiement, remplacer l’identifiant d’exemple par les 16 caractères hexadécimaux qui suivent le dernier `-c` de l’URL.

```bash
cd "$HOME/lexique-avocats"
python3 -B current/bin/build-directory.py --withdraw "$PWD" 0123456789abcdef
```

La commande prend le verrou du déploiement, reconstruit les index sur une copie et remplace l’annuaire. Contrôler ensuite le retour HTTP 404 de l’ancienne URL et l’absence dans la recherche. Vérifier séparément les comptes, coordonnées, demandes, sauvegardes et éventuelles copies indexées par les moteurs.

Conserver le registre privé `var/database/oppositions.sqlite` lors des migrations et sauvegardes. Une empreinte du nom, du prénom et de la date de serment (à défaut, du barreau) sert à filtrer les nouveaux imports avant géocodage. Une modification de ces données peut empêcher le rapprochement. En cas de correspondances multiples, le traitement s’arrête pour contrôle manuel. Après restauration, vérifier les oppositions avant remise en ligne. Pour une reconstruction hors du dossier habituel, fournir la base précédente comme quatrième argument du script afin de retrouver le registre.

### Coordonnées professionnelles des établissements

La migration `012_firm_contacts.sql` est appliquée par `php bin/migrate.php`. L’actualisation CNB existante reconstruit aussi les propositions de cabinets, même quand l’export national reste inchangé. Pour actualiser localement uniquement les coordonnées, lancer `python3 -B bin/contacts.py var/database` après la migration et l’import CNB. Le flux OpenStreetMap est téléchargé sans transmettre les fiches des avocats.

Dans **Mon espace → Ouvrir l’administration → Coordonnées des cabinets**, consulter le lieu, le SIREN, les coordonnées proposées et la source. Vérifier indépendamment le rattachement au lieu, l’usage collectif de chaque coordonnée, les droits de réutilisation et les obligations d’information avant de publier. Documenter ces vérifications dans le registre du responsable de traitement. En cas de doute, refuser la proposition. Aucun courriel n’est envoyé automatiquement.

- **Publier** autorise la version vérifiée sur le lieu concerné pendant 180 jours au maximum. Un changement des coordonnées ou de la source impose une nouvelle décision. Un relevé OpenStreetMap vieux de plus de 30 jours est écarté.
- **Refuser** ou **Retirer** écarte la proposition correspondante. **Bloquer** suspend les publications pour le même SIREN et lieu, même si les coordonnées changent. **Remettre en attente** lève le blocage sans publier.
- Traiter les oppositions reçues sur `contact@edenolam.com` en vérifiant aussi les éventuelles autres adresses, les fiches individuelles et les changements de SIRET. Le blocage porte sur le lieu identifié. Les revendications individuelles restent gérées séparément.

Les durées de visibilité sont des paramètres techniques. Elles ne déclenchent pas une suppression physique des sauvegardes ni du registre des décisions.
