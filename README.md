# SK Beauty — site vitrine + espace de réservation

## Contenu du dossier

| Dossier / fichier | Rôle |
|---|---|
| `index.html`, `galerie.html` | Site vitrine : salon, coiffures et prix, galerie, boutique, contact |
| `conditions.html`, `confidentialite.html` | Pages légales (passages surlignés à compléter) |
| `assets/js/config.js` | Prix affichés sur l'accueil et liens de paiement de la boutique |
| `espace/` | **Plateforme** (PHP + MySQL + Stripe) : espace cliente et espace salon |
| `boutique/` | Boutique en ligne : produits, panier, commande (retrait, livraison, au rendez-vous) |
| `blog/` | Articles publiés depuis l'espace salon |
| `.htaccess` | HTTPS, redirections des anciennes URL, cache, sécurité |
| `.cpanel.yml` | Déploiement automatique depuis Git Version Control (cPanel) |

## Réservation

Tout se passe dans `/espace/` :

- **Clientes** : créent leur espace, réservent sur les vrais créneaux libres, paient l'acompte (Stripe), reçoivent confirmation et rappel par courriel, puis reportent ou annulent elles-mêmes.
- **Salon** (`/espace/admin/`) : agenda, coiffeuses et horaires, blocages (congés, pauses), prestations et durées, produits, commandes, blog, fiches clientes, réglages.

Installation et mise en ligne : voir **`espace/README-INSTALLATION.md`**.

## Déploiement

cPanel > Git Version Control > SK Beauty > Gérer > Pull or Deploy > **Update from Remote**, puis **Deploy HEAD Commit**.

## À compléter

- [ ] Ville, code postal, heures d'ouverture : `index.html` (section Contact + bloc JSON-LD en haut)
- [ ] Carte Google Maps : remplacer l'`iframe` par le code « Intégrer une carte »
- [ ] Lien Instagram : `instagramUrl` dans `config.js`
- [ ] Textes des conditions et de la politique de confidentialité (Loi 25)
- [ ] Soumettre `sitemap.xml` dans Google Search Console
