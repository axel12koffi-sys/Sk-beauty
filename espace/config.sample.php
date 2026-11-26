<?php
/*
 * SK Beauty — Espace réservation : CONFIGURATION
 *
 * Copier ce fichier HORS du dossier public, à cet emplacement :
 *     /home/skbeauty/sk-espace-config.php
 * puis remplir les valeurs. Ce fichier contient des mots de passe :
 * il ne doit jamais être mis sur GitHub ni dans public_html.
 */
return [
    // Adresse du site, sans barre finale
    'base_url' => 'https://www.skbeautysalon.com',

    // Base de données (cPanel > Bases de données MySQL)
    'db_host' => 'localhost',
    'db_name' => 'skbeauty_espace',
    'db_user' => 'skbeauty_espace',
    'db_pass' => 'MOT_DE_PASSE_ICI',

    // Stripe (dashboard.stripe.com > Développeurs > Clés API)
    // Commencer avec les clés de TEST (sk_test_...), passer aux clés live ensuite.
    'stripe_secret_key'     => 'sk_test_...',
    'stripe_webhook_secret' => 'whsec_...',

    // Courriels
    'mail_from'      => 'noreply@skbeautysalon.com',   // à créer dans cPanel > Comptes de messagerie
    'mail_from_name' => 'SK Beauty',
    'salon_email'    => 'sikirouanrafathaaa@gmail.com', // reçoit les notifications du salon
    'salon_phone'    => '(819) 635-3783',

    // Dossier des photos d'inspiration (hors public_html)
    'storage_dir' => '/home/skbeauty/sk-espace-uploads',

    // Clé secrète pour lancer cron.php par URL si le cron CLI n'est pas possible
    'cron_key' => 'CHANGER_CETTE_CLE_LONGUE_ET_ALEATOIRE',
];
