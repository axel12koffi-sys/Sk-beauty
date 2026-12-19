# Espace réservation SK Beauty — installation sur Obambu

Durée : environ 30 minutes, une seule fois. Faire d'abord tout le parcours avec les **clés Stripe de test**.

## 1. Base de données (cPanel > Bases de données MySQL)

1. Créer une base : `skbeauty_espace` (cPanel ajoute le préfixe : le nom réel sera `skbeauty_skbeauty_espace` ou similaire — noter le nom exact).
2. Créer un utilisateur MySQL avec un mot de passe fort (le noter).
3. « Ajouter un utilisateur à la base » → cocher **Tous les privilèges**.

## 2. Stripe (dashboard.stripe.com)

1. Créer le compte Stripe du salon (au nom de l'entreprise, compte bancaire canadien).
2. **Développeurs > Clés API** : copier la clé secrète **de test** `sk_test_…`.
3. **Développeurs > Webhooks > Ajouter un endpoint** :
   - URL : `https://www.skbeautysalon.com/espace/stripe-webhook.php`
   - Événements : `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.expired`
   - Copier le **secret de signature** `whsec_…`.

## 3. Fichier de configuration (hors du site public)

1. Gestionnaire de fichiers → dossier **`/home/skbeauty`** (au-dessus de `public_html`).
2. Créer le fichier **`sk-espace-config.php`** et y coller le contenu de `espace/config.sample.php` (sur GitHub).
3. Remplir : nom de la base, utilisateur, mot de passe, clés Stripe, `cron_key` (une longue suite de caractères au hasard).
4. Permissions du fichier : **600**.

Ce fichier contient des mots de passe : il ne va jamais sur GitHub ni dans `public_html`.

## 4. Courriels

1. cPanel > Comptes de messagerie : créer **noreply@skbeautysalon.com**.
2. cPanel > Délivrabilité des courriels : réparer SPF et DKIM s'ils sont signalés (sinon les courriels partent en indésirables).

## 5. Déployer et installer

1. cPanel > Git Version Control > Gérer > **Update from Remote** puis **Deploy HEAD Commit**.
2. Ouvrir **https://www.skbeautysalon.com/espace/installer.php** : clé d'installation (la valeur de `cron_key`), prénom, courriel et mot de passe de la propriétaire, nom de la première coiffeuse.
   La page se verrouille ensuite toute seule.
3. Dans l'espace salon :
   - **Disponibilités** : horaires réels de chaque coiffeuse, ajout des autres coiffeuses.
   - **Prestations** : vérifier les **durées** (elles déterminent les créneaux proposés).
   - **Réglages** : acompte (20 $), délai d'annulation (48 h), etc.

## 6. Tâche planifiée (rappels + libération des créneaux non payés)

cPanel > **Tâches cron** > ajouter, toutes les 15 minutes (`*/15 * * * *`) :

```
php -q /home/skbeauty/public_html/espace/cron.php
```

## 7. Tester puis passer en production

1. Créer un compte cliente test, réserver, payer avec la carte de test **4242 4242 4242 4242** (date future, CVC au choix).
2. Vérifier : rendez-vous « Confirmé », courriels reçus (cliente + salon), agenda du salon, report, annulation avec remboursement.
3. Remplacer dans `sk-espace-config.php` les clés de test par les clés **live** (`sk_live_…`) et recréer le webhook en mode live (nouveau `whsec_…`).

## Boutique et blog

Ils fonctionnent dès l'installation (les 4 produits actuels sont déjà créés avec leurs photos) :

- **Espace salon > Produits** : prix, stock (vide = illimité), photo, description, mise en vente.
- **Espace salon > Commandes** : commandes payées à préparer → « Prête » (retrait au salon ou lors du rendez-vous) ou « Expédiée » avec numéro de suivi ; la cliente est prévenue par courriel. Annulation avec remboursement automatique.
- **Espace salon > Réglages** : modes de récupération proposés, frais de livraison, livraison offerte à partir d'un montant, **taxes** (0 % par défaut ; mettre 14,975 si le salon est inscrit à la TPS et à la TVQ — à confirmer avec le comptable).
- **Espace salon > Blog** : écrire, enregistrer en brouillon, publier. Mise en forme simple (titres, gras, listes, liens) et image de couverture.

Les photos envoyées sont rangées dans `public_html/medias/` (créé automatiquement, jamais écrasé par un déploiement).
Sur une installation existante, les nouvelles tables se créent toutes seules à la première connexion du compte salon.

## Fonctionnement

| Situation | Ce qui se passe |
|---|---|
| Réservation | Créneau gardé 30 min pendant le paiement Stripe, puis confirmé ; courriels à la cliente et au salon |
| Paiement abandonné | Créneau libéré automatiquement (cron) |
| Report par la cliente | Possible jusqu'à 48 h avant, acompte conservé pour la nouvelle date |
| Annulation par la cliente | Avant 48 h : acompte remboursé automatiquement. Après : acompte conservé |
| Annulation par le salon | Remboursement au choix, courriel à la cliente |
| RDV par téléphone | Espace salon > Nouveau RDV (bloque le créneau en ligne) |
| Rappel | Courriel automatique 24 h avant |
| Commande boutique | Paiement Stripe, stock mis à jour, courriels à la cliente et au salon |
| Produit à récupérer au rendez-vous | La cliente choisit son rendez-vous à la commande ; il apparaît sur la fiche du RDV |

Sécurité : mots de passe chiffrés, protection CSRF sur tous les formulaires, limitation des tentatives de connexion, chaque cliente ne voit que ses rendez-vous, photos stockées hors du site public, aucune donnée de carte sur le serveur (tout passe par Stripe).

## Mise en ligne automatique (GitHub Actions)

Chaque `git push` sur `main` déclenche le workflow **Mise en ligne** (`.github/workflows/deploy.yml`) :
récupération du commit par cPanel, déploiement (`.cpanel.yml`), puis vérification que le site répond.
Le résultat s'affiche dans l'onglet **Actions** du dépôt GitHub.

Mise en place, une seule fois :

1. cPanel > **Sécurité** > **Manage API Tokens** > créer un jeton `github-deploy` (sans date d'expiration, ou à renouveler).
2. GitHub > dépôt > **Settings** > **Secrets and variables** > **Actions** > **New repository secret** :
   nom `CPANEL_TOKEN`, valeur = le jeton. Ne jamais le coller ailleurs.

Sans ce secret, le workflow ne fait rien (avertissement seulement). Ne modifiez jamais les fichiers de
`~/repositories/sk-beauty` à la main sur le serveur : cPanel refuserait ensuite de mettre à jour.

## Suspendre le site (non-paiement)

Réservé à OXO Digital, selon la clause de suspension de la facture ou de l'entente.

- **Suspendre** : créer un fichier vide `SUSPENDU` à la racine du dépôt, `git add SUSPENDU`, commit, push.
- **Rétablir** : `git rm SUSPENDU`, commit, push.

Pendant la suspension, le site public, la boutique, le blog, les nouvelles réservations et l'espace salon
affichent `maintenance.html` (code HTTP 503, temporaire pour Google). Restent ouverts pour ne pas pénaliser
les clientes du salon : le webhook et le retour de paiement Stripe, la connexion, le tableau de bord, les
rendez-vous et commandes existants (consultation, annulation). Les rappels automatiques continuent.
