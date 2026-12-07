<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#123d32">
    <meta name="description" content="Paquetería Los Pinos está realizando mantenimiento. Volveremos pronto.">
    <title>Sitio en mantenimiento | Paquetería Los Pinos</title>
    <style>
        :root {
            color-scheme: light;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #f4f7f5;
            color: #19332c;
        }

        * { box-sizing: border-box; }

        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            place-items: center;
            padding: 24px;
            background: radial-gradient(circle at 50% 0%, #e1eee7 0, #f4f7f5 52%);
        }

        main {
            width: min(100%, 620px);
            padding: clamp(32px, 7vw, 64px);
            text-align: center;
            background: #fff;
            border: 1px solid #e2ebe6;
            border-radius: 24px;
            box-shadow: 0 24px 70px rgba(18, 61, 50, .10);
        }

        .mark {
            width: 72px;
            height: 72px;
            display: grid;
            place-items: center;
            margin: 0 auto 28px;
            border-radius: 22px;
            background: #e8f2ec;
            color: #23684f;
            font-size: 34px;
        }

        .brand {
            margin: 0 0 36px;
            color: #23684f;
            font-size: 13px;
            font-weight: 750;
            letter-spacing: .13em;
            text-transform: uppercase;
        }

        .eyebrow {
            margin: 0 0 12px;
            color: #658176;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .16em;
            text-transform: uppercase;
        }

        h1 {
            margin: 0;
            color: #163b30;
            font-size: clamp(34px, 7vw, 52px);
            line-height: 1.08;
            letter-spacing: -.04em;
        }

        .message {
            max-width: 420px;
            margin: 20px auto 0;
            color: #62746d;
            font-size: 16px;
            line-height: 1.7;
        }

        .status {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-top: 32px;
            padding: 10px 15px;
            border-radius: 999px;
            background: #f1f6f3;
            color: #426457;
            font-size: 13px;
            font-weight: 650;
        }

        .status::before {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #52a77b;
            content: "";
        }

        @media (prefers-reduced-motion: no-preference) {
            .status::before { animation: pulse 1.8s ease-in-out infinite; }
            @keyframes pulse { 50% { opacity: .4; } }
        }
    </style>
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true">🌲</div>
        <p class="brand">Paquetería Los Pinos</p>
        <p class="eyebrow">Estamos mejorando para ti</p>
        <h1>Sitio en mantenimiento</h1>
        <p class="message">En este momento estamos realizando algunos ajustes. Vuelve a visitarnos pronto, estaremos de regreso.</p>
        <div class="status">Volvemos pronto</div>
    </main>
</body>
</html>
