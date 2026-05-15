<?php
// Rinomina questo file in config.php e inserisci le tue credenziali reali
define('DB_HOST',    'localhost');
define('DB_NAME',    'nome_database');
define('DB_USER',    'utente_db');
define('DB_PASS',    'password_db');
define('DB_CHARSET', 'utf8mb4');

// Imposta a true SOLO se l'app è dietro un reverse proxy fidato (Nginx, Apache mod_proxy)
// che imposta l'header X-Forwarded-For con l'IP reale del client.
// Set to true ONLY if the app runs behind a trusted reverse proxy that sets X-Forwarded-For.
define('TRUSTED_PROXY', false);
