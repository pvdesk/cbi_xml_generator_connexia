# SEPA CBI Generator

> **Generatore di bonifici SEPA per il circuito CBI italiano**  
> **SEPA credit-transfer generator for the Italian CBI banking network**

Applicazione web PHP che genera file XML **CBIPaymentRequest** pronti per l'upload sul portale CBI della propria banca.  
Supporta sia i pagamenti stipendi (**STIP**) ai dipendenti sia i bonifici fornitori (**BONI**) con causale per riga.

---

## Indice / Table of Contents

1. [Requisiti / Requirements](#1-requisiti--requirements)
2. [Installazione / Installation](#2-installazione--installation)
3. [Primo avvio / First login](#3-primo-avvio--first-login)
4. [Configurazione profilo aziendale / Company profile setup](#4-configurazione-profilo-aziendale--company-profile-setup)
5. [Anagrafica dipendenti / Employee registry](#5-anagrafica-dipendenti--employee-registry)
6. [Anagrafica fornitori / Supplier registry](#6-anagrafica-fornitori--supplier-registry)
7. [Generazione XML / XML generation](#7-generazione-xml--xml-generation)
8. [Sicurezza / Security](#8-sicurezza--security)
9. [FAQ](#9-faq)
10. [Storico Pagamenti / Payment history](#10-storico-pagamenti--payment-history)

---

## 1. Requisiti / Requirements

| Componente | Versione minima |
| --- | --- |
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
git clone https://github.com/pvdesk/cbi_xml_generator.git
cd cbi_xml_generator
```

### 2.2 Installa le dipendenze Composer / Install Composer dependencies

```bash
composer install --no-dev
```

> Se non usi l'import XLS, puoi saltare questo passaggio. L'app funziona senza PhpSpreadsheet per la sola gestione manuale degli importi.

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

Apri nel browser:

```text
http://localhost/cbi_xml_generator/setup_db.php
```

Il setup crea le tabelle `dipendenti`, `profili_aziendali`, `utenti`, `activity_log` e l'utente amministratore con **password generata casualmente**.

La tabella `fornitori` viene creata automaticamente al primo accesso alla pagina Fornitori.

> ⚠️ **IMPORTANTE:** La password viene mostrata una sola volta. Annotarla subito.

Dopo il setup, **elimina il file** per sicurezza:

```bash
rm setup_db.php
```

### 2.6 Permessi cartella tmp

```bash
chmod 750 tmp/
```

---

## 3. Primo avvio / First login

Vai su `http://localhost/cbi_xml_generator/login.php` e accedi con:

- **Email:** `inthegra@inthegra.it`
- **Password:** quella generata al setup

Per cambiare la password:

```php
echo password_hash('NuovaPassword123!', PASSWORD_BCRYPT, ['cost' => 12]);
```

Poi aggiornare il campo `password_hash` nella tabella `utenti`.

---

## 4. Configurazione profilo aziendale / Company profile setup

Prima di generare il primo XML, configura i dati aziendali nel **profilo**.

| Campo | Descrizione | Esempio |
| --- | --- | --- |
| **Nome profilo** | Etichetta per il menu a tendina | UniCredit — Sede CT |
| **CUC** | Codice Univoco CBI (chiedi alla tua banca) | 0200800001 |
| **Ragione Sociale** | Ragione sociale dell'azienda | INTHEGRA SRL |
| **IBAN Aziendale** | IBAN del conto di addebito | IT60X054281... |
| **ABI** | Codice ABI banca (5 cifre) | 02008 |
| **Causale** | SALA = Stipendi, SUPP = Bonifici generici | SALA |
| **Descrizione** | Testo della causale sul c/c del beneficiario (max 70 car.) | Stipendio Maggio |
| **Indirizzo** | Via/Piazza dell'azienda (opzionale, usato nell'XML) | Via Roma, 1 |
| **Località** | Città dell'azienda (opzionale, usato nell'XML) | Milano |
| **Formato XML** | 00.04.01 (default) o 00.04.00 (legacy) | 00.04.01 |

> Il **CUC** e l'**ABI** vengono forniti dalla banca quando si attiva il servizio CBI.

---

## 5. Anagrafica dipendenti / Employee registry

URL: `anagrafica.php`

### Importa da file XLS

Vai su **Anagrafica Dipendenti** → clicca **"Importa XLS"** → carica il file esportato dal portale CBI.

Colonne rilevate automaticamente: `MATR. ANAG.` · `RAGIONE SOCIALE 1` · `IBAN`

### Inserisci manualmente

Clicca **"+ Aggiungi Dipendente"** e compila il form (campi obbligatori: Matricola, IBAN, Ragione Sociale).

### Gruppi

Puoi assegnare ogni dipendente a un **gruppo** (es. "SEDE PALERMO"). I gruppi permettono di generare XML separati per sede o di filtrare la distinta.

---

## 6. Anagrafica fornitori / Supplier registry

URL: `anagrafica_fornitori.php`

La gestione fornitori è analoga a quella dei dipendenti, ma senza importazione XLS (i fornitori si inseriscono manualmente).

| Campo | Note |
| --- | --- |
| **Codice Fornitore** | Codice univoco identificativo (es. F001) |
| **IBAN** | IBAN del fornitore |
| **Ragione Sociale** | Nome/ragione sociale |
| **Gruppo** | Raggruppamento facoltativo |
| **Cod. Prodotto** | Default: BONI |

---

## 7. Generazione XML / XML generation

### Step 1 — Tipo distinta + Parametri

Scegli il **tipo di distinta** in cima al pannello:

- **👥 Stipendi Dipendenti (STIP)** — bonifici stipendio verso dipendenti
- **🏢 Bonifici Fornitori (BONI)** — bonifici verso fornitori con causale per riga

Poi seleziona il profilo aziendale (o compila i campi) e imposta la data di esecuzione.

### Step 2 — Anagrafica DB

Il wizard mostra il conteggio della tabella corretta (dipendenti o fornitori) e segnala se è vuota.

### Step 3 — Importi

**Modalità STIP:**

| Colonna | Descrizione |
| --- | --- |
| MATR. | Matricola dipendente (deve corrispondere all'anagrafica) |
| RAGIONE SOCIALE | Opzionale — se vuoto usa il nome dall'anagrafica |
| IBAN | Precompilato dal DB (readonly) |
| IMPORTO | Importo del bonifico in EUR |

**Modalità BONI** — stesse colonne + **CAUSALE** (facoltativa per riga):

| Campo | Note |
| --- | --- |
| CAUSALE | Testo libero visibile sul c/c del fornitore (max 140 car.). Se lasciata vuota, nell'XML viene usata automaticamente la **Descrizione** impostata nello Step 1 seguita dal mese di competenza. |

**Formato CSV — STIP:**

```csv
MATR,RAGIONE_SOCIALE,IMPORTO
1,ROSSI MARIO,2500.00
2,BIANCHI LAURA,1800.50
```

**Formato CSV — BONI:**

```csv
MATR,RAGIONE_SOCIALE,IMPORTO,CAUSALE
F001,FORNITORE SRL,1200.00,Fattura n. 123/2026
F002,SERVIZI SNC,850.50,Fattura n. 124/2026
```

*(Il separatore può essere `,`, `;` o tab — rilevato automaticamente)*

### Step 3 — Importi (evidenziazione riga attiva)

Mentre compili gli importi nella tabella, la **riga su cui stai lavorando viene evidenziata** in verde chiaro non appena sposti il cursore su uno dei suoi campi (matricola, importo, causale). L'evidenziazione si rimuove automaticamente quando esci dalla riga.

### Step 4 — Genera XML

Controlla il riepilogo (inclusa la colonna CAUSALE per BONI) e clicca **"Prosegui alla Creazione XML"**. Il file viene scaricato automaticamente.

Le transazioni sono ordinate per **numero di matricola** (numericamente: 1, 2, …, 9, 10 — non 1, 10, 2). Ogni distinta generata viene salvata automaticamente nello [Storico Pagamenti](#10-storico-pagamenti--payment-history).

**Nome file scaricato:** `xml_{Descrizione}_{data-esecuzione}.xml`  
Esempio: `xml_Stipendio_Maggio_2026-05-28.xml`

#### Modalità ZIP (solo STIP con gruppi)

Se hai più gruppi, puoi scegliere **"Un file per gruppo"**: viene scaricato un archivio `.zip` con un XML separato per ogni gruppo.

---

## 8. Sicurezza / Security

| Misura | Implementazione |
| --- | --- |
| Autenticazione | Sessione PHP con bcrypt cost=12, HTTPOnly, SameSite=Strict |
| CSRF | Token 256-bit in ogni form e richiesta AJAX |
| Rate limiting | Max 5 tentativi login, blocco 15 min |
| SQL injection | Solo prepared statements PDO |
| XSS | `htmlspecialchars()` su ogni output HTML |
| File temporanei | Cartella `tmp/` protetta da `.htaccess` |
| Timeout sessione | 8 ore di inattività |
| Ruoli utente | `admin` (accesso totale) e `operatore` (accesso standard) |
| Gestione utenti | UI admin su `utenti.php` (solo per ruolo `admin`) |

---

## 9. FAQ

**Q: Quale formato XML devo usare?**  
A: Usa `00.04.01` (default) per tutte le banche italiane aggiornate (obbligatorio da marzo 2024). Usa `00.04.00` solo se la tua banca richiede ancora il vecchio formato.

**Q: Il file XML viene rifiutato dalla banca — cosa faccio?**  
A: Verifica che il CUC sia esattamente quello fornito dalla banca (case-sensitive), che l'IBAN aziendale sia corretto e che la data di esecuzione non sia nel passato. Puoi validare il file su <https://www.cbiservice.com/correttoresepa.php>

**Q: Posso usare la stessa distinta per stipendi e fornitori?**  
A: No. STIP e BONI sono distinte separate. Genera un XML per i dipendenti e uno separato per i fornitori.

**Q: La causale BONI è obbligatoria per ogni riga?**  
A: No, è facoltativa per riga. Se lasciata vuota, nell'XML viene automaticamente usata la **Descrizione** impostata nello Step 1 (campo "Causale Beneficiari") seguita dal mese di competenza. Puoi compilare la causale solo per le righe che richiedono un testo specifico (es. numero fattura).

**Q: Come aggiungo un nuovo utente?**  
A: Usa la pagina **Gestione Utenti** (`utenti.php`), accessibile solo con ruolo `admin`. Inserisci email e nome, il sistema genera una password casuale e la invia per email all'utente. In alternativa, direttamente nel database:

```sql
INSERT INTO utenti (email, nome, ruolo, password_hash, attivo)
VALUES (
  'nuovo@azienda.it', 'Nome Utente', 'operatore',
  -- genera con: php -r "echo password_hash('Password123!', PASSWORD_BCRYPT, ['cost'=>12]);"
  '$2y$12$...', 1
);
```

**Q: Come disabilito un utente?**  
A: Usa la pagina **Gestione Utenti** (`utenti.php`) → pulsante "Disabilita". Oppure via database: `UPDATE utenti SET attivo = 0 WHERE email = 'utente@azienda.it';`

**Q: Come cambio la mia password?**  
A: Usa la pagina **Cambia Password** (`cambia_password.php`), accessibile dal menu in alto. Richiede la password attuale e la nuova (minimo 8 caratteri).

**Q: Dove si trovano i log delle attività?**  
A: Nella tabella `activity_log`. Ogni azione (login, generazione XML, modifica anagrafica) viene registrata con timestamp e IP.

**Q: Come funziona lo storico delle distinte?**  
A: Ogni XML generato con successo viene salvato automaticamente nelle tabelle `storico_distinte` e `storico_righe`. La pagina **Storico** (`storico.php`) permette di consultarli, filtrarli e riesportarli.

**Q: Il timeout durante la generazione di XML con molti record — come lo risolvo?**  
A: Il file `.user.ini` nella root dell'applicazione imposta `max_execution_time = 120` e `max_input_vars = 3000`. Se il problema persiste, chiedere all'hosting di aumentare questi valori in `php.ini`.

**Q: L'export PDF richiede stampante installata?**  
A: No. Il PDF viene generato lato server con la libreria mPDF e scaricato direttamente come file. Non dipende da stampanti o plugin del browser.

---

## 10. Storico Pagamenti / Payment history

URL: `storico.php`

Ogni distinta generata viene salvata automaticamente dopo la generazione XML riuscita. La pagina Storico permette di:

- Consultare tutte le distinte passate con i relativi importi per beneficiario
- Filtrare per **mese**, **tipo** (Stipendi / Bonifici) e **azienda**
- Espandere ogni distinta per vedere il dettaglio delle singole righe (inclusa la colonna CAUSALE per le distinte BONI)
- Scaricare la singola distinta in **Excel (.xlsx)** o **PDF** con i pulsanti 📊 / 📄 su ogni card
- **Riutilizzare una distinta passata** con il pulsante **♻️ Riusa**: precompila automaticamente l'anagrafica e le causali del wizard con i dati della distinta storica, risparmiando la ridigitazione per pagamenti ricorrenti

### Filtri disponibili

| Filtro | Valori |
| --- | --- |
| Mese | Select con i mesi in cui è stata generata almeno una distinta |
| Tipo | Tutti / Stipendi (STIP) / Bonifici (BONI) |
| Azienda | Select con i profili aziendali registrati + aziende da distinte precedenti |

### Export per distinta

Ogni card mostra i pulsanti **📊 Excel** e **📄 PDF** per scaricare quella specifica distinta. Cliccando si apre il file direttamente senza toccare le altre distinte.

I record nel file esportato sono **ordinati per numero di matricola** (ordinamento numerico, non alfabetico).

### Tabelle coinvolte

| Tabella | Contenuto |
| --- | --- |
| `storico_distinte` | Una riga per distinta: tipo, azienda, mese, totale, data, causale SEPA, descr |
| `storico_righe` | Una riga per beneficiario: matr, nome, importo, causale riga |

Le tabelle vengono create automaticamente al primo accesso (migrazione idempotente).

### Dipendenze export

- **Excel**: PhpSpreadsheet (già installato con `composer install`)
- **PDF**: mPDF — installare con:

```bash
composer require mpdf/mpdf
```

---

## Licenza / License

Uso interno — software proprietario INTHEGRA Srl.  
Internal use only — proprietary software by INTHEGRA Srl.
