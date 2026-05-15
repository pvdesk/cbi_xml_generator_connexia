<?php
/**
 * logout.php — Termina la sessione utente e reindirizza al login
 *              Terminates the user session and redirects to login
 *
 * Operazioni eseguite / Steps performed:
 *   1. Avvia la sessione (se non già attiva) per poter leggere i dati utente
 *   2. Registra l'evento di logout nel log attività (con email/nome dalla sessione)
 *   3. Distrugge completamente la sessione (unset + destroy)
 *   4. Reindirizza a login.php
 *
 * Non richiede autenticazione: chiamare logout senza sessione attiva è innocuo.
 * Does not require authentication: calling logout without an active session is harmless.
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';
startSecureSession();
logActivity('logout', 'Sessione terminata');  // Logga prima di distruggere la sessione / Log before destroying session
session_unset();    // Rimuove tutte le variabili di sessione / Remove all session variables
session_destroy();  // Invalida il cookie di sessione lato server / Invalidate session cookie server-side
header('Location: login.php');
exit;
