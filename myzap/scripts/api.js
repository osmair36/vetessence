// Chamada HTTP ao servico local, usada pelos scripts
require('./gerar-env');
const path = require('path');
require('dotenv').config({ path: path.join(__dirname, '..', '.env'), override: true, quiet: true });

const base = `http://127.0.0.1:${process.env.PORT || 3333}`;

module.exports = async function api(method, route, body) {
    const response = await fetch(base + route, {
        method,
        headers: {
            'Content-Type': 'application/json',
            apitoken: process.env.TOKEN,
            sessionkey: process.env.SESSION_KEY
        },
        body: body ? JSON.stringify(body) : undefined,
        signal: AbortSignal.timeout(60000)
    });
    return { code: response.status, data: await response.json().catch(() => null) };
};
