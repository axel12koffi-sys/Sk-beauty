#!/bin/bash
# Retire la plateforme sur mesure de public_html et remet WordPress en service.
# Rien n'est supprimé : tout est déplacé dans ~/sauvegarde-plateforme-<date>.
# Usage (Terminal cPanel) : bash ~/repositories/sk-beauty/outils/retour-wordpress.sh
set -u
WEB="${WEB:-$HOME/public_html}"
REPO="${REPO:-$HOME/repositories/sk-beauty}"
BK="${BK:-$HOME/sauvegarde-plateforme-$(date +%Y%m%d-%H%M%S)}"

cd "$WEB" || { echo "ERREUR : dossier $WEB introuvable."; exit 1; }
if [ ! -f wp-config.php ] || ! grep -q "wp-blog-header" index.php 2>/dev/null; then
  echo "ERREUR : WordPress introuvable dans $WEB (wp-config.php ou index.php manquant). Rien n'a été modifié."
  exit 1
fi
mkdir -p "$BK" || exit 1
echo "Sauvegarde dans : $BK"

# 1. Fichiers et dossiers de la plateforme
for f in index.html galerie.html conditions.html confidentialite.html maintenance.html robots.txt sitemap.xml SUSPENDU espace boutique blog medias; do
  if [ -e "$f" ]; then mv "$f" "$BK/" && echo "  déplacé : $f"; fi
done

# 2. Dossier assets : seulement les fichiers de la plateforme (un éventuel fichier d'origine reste en place)
if [ -d assets ]; then
  ours=$(git -C "$REPO" ls-files assets 2>/dev/null)
  extra=$(find assets -type f | grep -vxF "$ours" || true)
  if [ -z "$extra" ]; then
    mv assets "$BK/" && echo "  déplacé : assets"
  else
    echo "$ours" | while read -r f; do
      [ -n "$f" ] && [ -f "$f" ] && mkdir -p "$BK/$(dirname "$f")" && mv "$f" "$BK/$f"
    done
    find assets -type d -empty -delete 2>/dev/null
    echo "  déplacé : fichiers de la plateforme dans assets (fichiers d'origine conservés :"; echo "$extra" | sed 's/^/    /'; echo "  )"
  fi
fi

# 3. .htaccess : celui de WordPress (copie d'origine si elle existe, sinon les règles standard)
if [ -f .htaccess ]; then mv .htaccess "$BK/.htaccess" && echo "  déplacé : .htaccess (plateforme)"; fi
orig=""
for c in .htaccess.wp .htaccess.bak .htaccess.orig .htaccess.old .htaccess_backup "$HOME/.htaccess.wp"; do
  if [ -f "$c" ] && grep -q "BEGIN WordPress" "$c"; then orig="$c"; break; fi
done
if [ -n "$orig" ]; then
  cp "$orig" .htaccess && echo "  .htaccess WordPress restauré depuis $orig"
else
  cat > .htaccess <<'HT'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HT
  echo "  .htaccess WordPress standard écrit"
fi
chmod 644 .htaccess

# 4. Tâche automatique de la plateforme
if crontab -l 2>/dev/null | grep -q "espace/cron.php"; then
  crontab -l 2>/dev/null | grep -v "espace/cron.php" | crontab - && echo "  tâche cron de la plateforme retirée"
fi

echo
echo "Terminé. WordPress est de nouveau le site principal."
echo "Pour annuler : mv $BK/* $BK/.htaccess $WEB/  (après avoir retiré le .htaccess WordPress)"
