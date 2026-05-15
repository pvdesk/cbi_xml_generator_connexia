# SEPA CBI Generator

> **Generatore di bonifici SEPA per il circuito CBI italiano**  
> **SEPA credit-transfer generator for the Italian CBI banking network**

Applicazione web PHP che converte l'elenco degli stipendi in un file XML **CBIPaymentRequest** pronto per l'upload sul portale della propria banca CBI.  
PHP web application that converts a payroll list into a **CBIPaymentRequest** XML file ready for upload to your CBI bank portal.

---

## Indice / Table of Contents

1. [Requisiti / Requirements](#1-requisiti--requirements)
2. [Installazione / Installation](#2-installazione--installation)
3. [Primo avvio / First login](#3-primo-avvio--first-login)
4. [Configurazione profilo aziendale / Company profile setup](#4-configurazione-profilo-aziendale--company-profile-setup)
5. [Gestione anagrafica dipendenti / Employee registry](#5-gestione-anagrafica-dipendenti--employee-registry)
6. [Generazione XML / XML generation](#6-generazione-xml--xml-generation)
7. [Sicurezza / Security](#7-sicurezza--security)
8. [FAQ](#8-faq)

---

## 1. Requisiti / Requirements

| Componente | Versione minima |
|---|---|
| PHP | 8.1+ |
| MySQL / MariaDB | 5.7+ / 10.3+ |
| Web server | Apache 2.4+ (con mod_rewrite) o Nginx |
| Composer | 2.x |

**Estensioni PHP richieste / Required PHP extensions:**  
`pdo_mysql`, `mbstring`, `dom`, `zip`, `json`

---

## 2. Installazione / Installation

### 2.1 Clona il repository / Clone the repository

```bash
git clone https://github.com/TUO-UTENTE/sepa-cbi-generator.git
cd sepa-cbi-generator
```

### 2.2 Installa le dipendenze Composer / Install Composer dependencies

```bash
composer install --no-dev
```

> Se non usi l'import XLS, puoi saltare questo passaggio. L'app funziona senza PhpSpreadsheet per la sola gestione manuale degli importi.  
> If you don't use XLS import, you can skip this step. The app works without PhpSpreadsheet for manual amounts entry only.

### 2.3 Crea il file di configurazione / Create the config file

```bash
cp config.example.php config.php
```

Modifica `config.php` con le credenziali del database:

```php
define('DB_HOST',    'localhost');
define('DB_NAME',    'sepa_cbi');
define('DB_USER',    'tuo_utente');
define('DB_PASS',    'tua_password');
define('DB_CHARSET', 'utf8mb4');
```

### 2.4 Crea il database / Create the database

```sql
CREATE DATABASE sepa_cbi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2.5 Esegui il setup / Run the setup

Apri nel browser / Open in browser:

```
http://localhost/sepa-cbi-generator/setup_db.php
```

Il setup:
- Crea le tabelle `dipendenti`, `profili_aziendali`, `utenti`, `activity_log`
- Crea l'utente amministratore `inthegra@inthegra.it` con **password generata casualmente**

> ⚠️ **IMPORTANTE:** La password viene mostrata una sola volta. Annotarla subito.  
> ⚠️ **IMPORTANT:** The password is shown only once. Note it immediately.

Dopo il setup, **elimina il file** per sicurezza:

```bash
rm setup_db.php
```

### 2.6 Permessi cartella tmp / tmp folder permissions

```bash
chmod 750 tmp/
```

La cartella `tmp/` deve essere scrivibile dal web server.  
The `tmp/` folder must be writable by the web server.

---

## 3. Primo avvio / First login

Vai su / Go to:
```
http://localhost/sepa-cbi-generator/login.php
```

Accedi con:
- **Email:** `inthegra@inthegra.it`
- **Password:** quella generata al setup

> La password si cambia direttamente nel database. Non esiste una UI per la gestione utenti per motivi di sicurezza.  
> The password is changed directly in the database. There is no user management UI for security reasons.

Per cambiare la password dal database:
```sql
UPDATE utenti
SET password_hash = PASSWORD_HASH('NuovaPassword123!', 2, '{"cost":12}')
WHERE email = 'inthegra@inthegra.it';
```

Oppure con PHP:
```php
echo password_hash('NuovaPassword123!', PASSWORD_BCRYPT, ['cost' => 12]);
```

---

## 4. Configurazione profilo aziendale / Company profile setup

Prima di generare il primo XML, configura i dati aziendali.  
Before generating the first XML, set up your company data.

Clicca su **"Gestisci profili"** nell'header dell'applicazione.

I campi richiesti sono:

| Campo | Descrizione | Esempio |
|---|---|---|
| **Nome profilo** | Etichetta per il menu | UniCredit — Sede CT |
| **CUC** | Codice Univoco CBI (chiedi alla tua banca) | 02008 |
| **Ragione Sociale** | Ragione sociale dell'azienda | INTHEGRA SRL |
| **IBAN Aziendale** | IBAN del conto di addebito stipendi | IT60X054281... |
| **ABI** | Codice ABI banca (5 cifre) | 02008 |
| **Causale** | SALA = Stipendi, SUPP = Supplementi | SALA |
| **Descrizione** | Testo sulla causale bonifico | Stipendio |
| **Formato XML** | 00.04.01 (default) o 00.04.00 (legacy) | 00.04.01 |

> Il **CUC** e l'**ABI** vengono forniti dalla banca quando si attiva il servizio CBI.  
> The **CUC** and **ABI** are provided by the bank when activating the CBI service.

---

## 5. Gestione anagrafica dipendenti / Employee registry

### 5.1 Importa da file XLS / Import from XLS file

Vai su **Anagrafica** → clicca **"Importa XLS"** → carica il file esportato dal portale CBI.

Il file XLS deve avere le colonne (rilevate automaticamente):
- `MATR. ANAG.` — Matricola dipendente
- `RAGIONE SOCIALE 1` — Nome e cognome
- `IBAN` — IBAN bancario

### 5.2 Inserisci manualmente / Add manually

Vai su **Anagrafica** → clicca **"+ Nuovo"** → compila il form.

### 5.3 Gruppi / Groups

Puoi assegnare ogni dipendente a un **gruppo** (es. "SEDE PALERMO", "SEDE CATANIA"). I gruppi vengono usati nel wizard per generare distinte separate o un unico XML filtrato.  
You can assign each employee to a **group** (e.g. "PALERMO OFFICE", "CATANIA OFFICE"). Groups are used in the wizard to generate separate files or a single filtered XML.

---

## 6. Generazione XML / XML generation

### Step 1 — Configurazione

- Seleziona il profilo aziendale salvato (o compila i campi)
- Imposta la data di esecuzione del pagamento

### Step 2 — Selezione dipendenti

Scegli tra:
- **Tutti i dipendenti** — genera un XML unico
- **Selezione per gruppo** — filtra per uno o più gruppi

### Step 3 — Importi

Inserisci l'importo per ogni dipendente. Puoi:
- Compilare manualmente le righe dalla tabella a video
- Caricare un file CSV con formato `MATR;IMPORTO`
- Applicare un importo fisso a tutti

**Formato CSV accettato:**
```
MATR;RAGIONE_SOCIALE;IMPORTO
1;ROSSI MARIO;2500,00
2;BIANCHI LAURA;2300,50
```
*(il separatore può essere `;`, `,`, o tab — rilevato automaticamente)*

### Step 4 — Genera XML

Controlla il riepilogo e clicca **"Genera XML"**. Il file viene scaricato automaticamente.

#### Modalità multipla (ZIP)

Se hai selezionato più gruppi, puoi scegliere **"Un file per gruppo"**: viene scaricato un archivio `.zip` con un XML separato per ogni gruppo.

---

## 7. Sicurezza / Security

| Misura | Implementazione |
|---|---|
| Autenticazione | Sessione PHP con bcrypt, HTTPOnly, SameSite=Strict |
| CSRF | Token 256-bit in ogni form e richiesta AJAX |
| Rate limiting | Max 5 tentativi login, blocco 15 min |
| SQL injection | Solo prepared statements PDO |
| XSS | `htmlspecialchars()` su ogni output HTML |
| File temporanei | Cartella `tmp/` protetta da `.htaccess` |
| Timeout sessione | 8 ore di inattività |

---

## 8. FAQ

**Q: Quale formato XML devo usare?**  
A: Usa `00.04.01` (default) per tutte le banche italiane aggiornate (obbligatorio da marzo 2024). Usa `00.04.00` solo se la tua banca richiede ancora il vecchio formato.

**Q: Il file XML viene rifiutato dalla banca — cosa faccio?**  
A: Verifica che il CUC sia esattamente quello fornito dalla banca (case-sensitive), che l'IBAN aziendale sia corretto, e che la data di esecuzione non sia nel passato.

**Q: Come aggiungo un nuovo utente?**  
A: Direttamente nel database:
```sql
INSERT INTO utenti (email, nome, password_hash, attivo)
VALUES (
  'nuovo@azienda.it',
  'Nome Utente',
  -- genera con: php -r "echo password_hash('Password123!', PASSWORD_BCRYPT, ['cost'=>12]);"
  '$2y$12$...',
  1
);
```

**Q: Come disabilito un utente?**  
A: Imposta `attivo = 0` nella tabella `utenti`.

**Q: Dove si trovano i log delle attività?**  
A: Nella tabella `activity_log` del database. Ogni azione (login, generazione XML, modifica anagrafica) viene registrata con timestamp e IP.

---

## Licenza / License

Uso interno — software proprietario INTHEGRA Srl.  
Internal use only — proprietary software by INTHEGRA Srl.
