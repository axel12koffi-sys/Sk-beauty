<?php
/* Données de départ de la boutique (produits déjà vendus par le salon). */
declare(strict_types=1);

function seed_products(): void
{
    if ((int) q('SELECT COUNT(*) FROM products')->fetchColumn() > 0) {
        return;
    }
    $products = [
        ['huile-pour-cheveux', 'Huile pour cheveux', 'Nourrit et fait briller les cheveux afro et naturels.', 1350, '/assets/img/huile.jpg'],
        ['huile-pour-cheveux-extra', 'Huile pour cheveux Extra', 'Version renforcée pour les cheveux secs et les longueurs abîmées.', 1350, '/assets/img/huile.jpg'],
        ['chantilly-de-karite', 'Chantilly de karité', 'Beurre de karité fouetté : hydrate et assouplit les boucles.', 1950, '/assets/img/chantilly.jpg'],
        ['chantilly-de-karite-extra', 'Chantilly de karité Extra', 'Formule enrichie pour une hydratation longue durée.', 1950, '/assets/img/chantilly.jpg'],
    ];
    foreach ($products as $i => [$slug, $name, $short, $price, $img]) {
        q('INSERT INTO products (slug, name, short_desc, description, price_cents, image_url, sort) VALUES (?,?,?,?,?,?,?)',
            [$slug, $name, $short, $short, $price, $img, $i]);
    }
}
