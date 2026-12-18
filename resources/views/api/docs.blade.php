<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>JAGARA API Docs</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        :root {
            --jagara-teal: #0f766e;
            --jagara-ink: #0f172a;
        }
        body { margin: 0; background: #f8fafc; }
        .topbar { display: none !important; }
        .jagara-banner {
            background: linear-gradient(120deg, #0f172a 0%, #0f766e 100%);
            color: #f8fafc;
            padding: 16px 24px;
            font-family: ui-sans-serif, system-ui, sans-serif;
        }
        .jagara-banner h1 {
            margin: 0;
            font-size: 1.2rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .jagara-banner p {
            margin: 6px 0 0;
            opacity: 0.85;
            font-size: 0.875rem;
            line-height: 1.45;
        }
        .jagara-banner a { color: #99f6e4; }
        .jagara-banner code {
            background: rgba(255,255,255,0.12);
            padding: 1px 6px;
            border-radius: 4px;
            font-size: 0.8rem;
        }
        .swagger-ui .info .title { color: var(--jagara-ink); }
        .swagger-ui .btn.authorize { border-color: var(--jagara-teal); color: var(--jagara-teal); }
        .swagger-ui .btn.authorize svg { fill: var(--jagara-teal); }
    </style>
</head>
<body>
    <div class="jagara-banner">
        <h1>JAGARA API Documentation</h1>
        <p>
            Jaga raga. Jaga warga. Siap saat darurat. · Swagger UI di
            <code>/api/v1/docs</code> ·
            Spec: <a href="{{ url('/api/v1/docs/openapi.json') }}">/api/v1/docs/openapi.json</a> ·
            Markdown: <code>docs/API.md</code>
        </p>
        <p>
            Authorize dengan Bearer token dari <code>POST /auth/login</code>.
            Attribution gempa: BMKG / InaTEWS.
        </p>
    </div>
    <div id="swagger-ui"></div>

    <script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
    <script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-standalone-preset.js"></script>
    <script>
        window.ui = SwaggerUIBundle({
            url: @json(url('/api/v1/docs/openapi.json')),
            dom_id: '#swagger-ui',
            deepLinking: true,
            presets: [
                SwaggerUIBundle.presets.apis,
                SwaggerUIStandalonePreset
            ],
            layout: 'StandaloneLayout',
            persistAuthorization: true,
            tryItOutEnabled: true,
            docExpansion: 'list',
            filter: true,
            requestInterceptor: (req) => {
                req.headers['Accept'] = 'application/json';
                return req;
            },
        });
    </script>
</body>
</html>
