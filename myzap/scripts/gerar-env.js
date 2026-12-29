'use strict';
// Cria o .env exclusivo desta instalacao com segredos CSPRNG, se ainda nao existir.
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');

const file = path.join(__dirname, '..', '.env');
const secret = (bytes = 24) => crypto.randomBytes(bytes).toString('hex');

if (!fs.existsSync(file)) {
    const sessionSuffix = secret(4);
    const content = [
        'PORT=3333',
        `TOKEN=${secret(24)}`,
        `SESSION_NAME=AmigoBicho_${sessionSuffix}`,
        `SESSION_KEY=${secret(24)}`,
        'FORCE_CONNECTION_USE_HERE=true',
        'LOG_LEVEL=info',
        'SAVE_MEDIA=false',
        'WEBHOOK_URL=',
        'CHROME_PATH=',
        'MAX_MEDIA_MB=16',
        ''
    ].join('\r\n');

    fs.writeFileSync(file, content, { mode: 0o600 });
    console.log('.env criado com segredos exclusivos desta instalacao.');
}
