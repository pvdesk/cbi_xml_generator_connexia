<?php
/**
 * abbonamento-scaduto.php — Visualizzazione blocco per licenza scaduta/sospesa
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';
startSecureSession();
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abbonamento Scaduto o Sospeso — Connexia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --col-primario: #FF6B35;
            --col-primario-dark: #E55A28;
            --col-secondario: #004E89;
            --col-bg: #f8fafc;
            --col-testo: #1e293b;
            --col-testo-secondario: #64748b;
            --col-bordo: #e2e8f0;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background: radial-gradient(circle at 10% 20%, rgba(255, 107, 53, 0.05) 0%, transparent 45%),
                        radial-gradient(circle at 90% 80%, rgba(0, 78, 137, 0.04) 0%, transparent 45%),
                        linear-gradient(135deg, #f8fafc 0%, #edf2f7 100%);
            color: var(--col-testo);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .block-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.7);
            border-radius: 24px;
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.08);
            padding: 48px 40px;
            width: 100%;
            max-width: 520px;
            text-align: center;
            transition: transform 0.3s ease;
        }
        .orange-bar {
            height: 4px;
            background: linear-gradient(90deg, var(--col-primario), var(--col-primario-dark));
            position: absolute;
            top: 0; left: 0; right: 0;
            border-radius: 24px 24px 0 0;
        }
        .icon-wrap {
            width: 80px;
            height: 80px;
            background: rgba(255, 107, 53, 0.08);
            color: var(--col-primario);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            margin: 0 auto 24px;
        }
        h1 {
            font-size: 22px;
            font-weight: 700;
            color: var(--col-secondario);
            margin-bottom: 12px;
        }
        p {
            font-size: 14px;
            color: var(--col-testo-secondario);
            line-height: 1.6;
            margin-bottom: 32px;
        }
        .btn-logout {
            display: inline-block;
            background: linear-gradient(135deg, var(--col-primario), var(--col-primario-dark));
            color: #ffffff;
            text-decoration: none;
            border: none;
            border-radius: 12px;
            padding: 12px 28px;
            font-weight: 600;
            font-size: 0.95rem;
            box-shadow: 0 4px 15px rgba(255, 107, 53, 0.2);
            transition: all 0.3s ease;
        }
        .btn-logout:hover {
            box-shadow: 0 8px 25px rgba(255, 107, 53, 0.4);
            transform: translateY(-2px);
            color: #ffffff;
        }
        .footer {
            margin-top: 24px;
            font-size: 11px;
            color: var(--col-testo-secondario);
        }
    </style>
</head>
<body>
    <div class="block-card" style="position: relative;">
        <div class="orange-bar"></div>
        <div class="icon-wrap">
            🔒
        </div>
        <h1>Abbonamento Scaduto o Sospeso</h1>
        <p>
            Il servizio <strong>SEPA CBI Generator</strong> è temporaneamente non attivo per questa istanza.<br>
            Per ripristinare l'accesso, verifica lo stato dei pagamenti o contatta l'amministratore del portale master <strong>Connexia</strong>.
        </p>
        <a href="logout.php" class="btn-logout">Effettua il Logout</a>
    </div>
    <div class="footer">
        Connexia Platform · SEPA CBI Generator
    </div>
</body>
</html>
