// Configuracao do servico local (lida exclusivamente do myzap/.env)
const path = require('path');
require('dotenv').config({ path: path.join(__dirname, '.env'), override: true, quiet: true });
const assert = require('assert');

const { PORT, TOKEN, SESSION_NAME, SESSION_KEY, FORCE_CONNECTION_USE_HERE, WEBHOOK_URL } = process.env;

assert(TOKEN, 'TOKEN ausente no .env (rode: node scripts/gerar-env.js)');
assert(SESSION_KEY, 'SESSION_KEY ausente no .env (rode: node scripts/gerar-env.js)');

module.exports = {
    port: Number(PORT) || 3333,
    host: '127.0.0.1', // somente esta maquina
    token: TOKEN,
    sessionName: SESSION_NAME || 'AmigoBicho',
    sessionKey: SESSION_KEY,
    webhookUrl: WEBHOOK_URL || '',
    engine: '2', // WPPConnect
    useHere: FORCE_CONNECTION_USE_HERE || 'true'
};
