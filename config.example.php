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

// Connessione SaaS Master e webhook (richiesti per integrazione Sito Connexia)
// SaaS Master connection and webhook (required for Sito Connexia integration)
define('SAAS_DB_HOST',      '127.0.0.1');
define('SAAS_DB_PORT',      '3306');
define('SAAS_DB_DATABASE',  'connexia');
define('SAAS_DB_USERNAME',  '');
define('SAAS_DB_PASSWORD',  '');
define('CONNEXIA_WEBHOOK_SECRET', 'signature_secret_key_here');

