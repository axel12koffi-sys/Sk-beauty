<?php
require __DIR__ . '/lib/bootstrap.php';
require_post_csrf();
logout_user();
start_session();
flash('success', 'Vous êtes déconnectée. À bientôt !');
redirect('/espace/connexion.php');
