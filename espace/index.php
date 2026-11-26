<?php
require __DIR__ . '/lib/bootstrap.php';
$u = current_user();
redirect(!$u ? '/espace/connexion.php' : ($u['role'] === 'admin' ? '/espace/admin/' : '/espace/tableau-de-bord.php'));
