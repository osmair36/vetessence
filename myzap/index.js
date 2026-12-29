'use strict';
// MyZap 2.0 - servico local exclusivo desta instalacao do Amigo Bicho (127.0.0.1)
process.chdir(__dirname);
const path = require('path');
require('dotenv').config({ path: path.join(__dirname, '.env'), override: true, quiet: true });

const fs = require('fs');
const { findBrowser, isBundledBrowser } = require('./lib/browser');
const browser = findBrowser();
if (browser) process.env.CHROME_PATH = browser;

const express = require('express');
const helmet = require('helmet');
const { rateLimit } = require('express-rate-limit');
const config = require('./config');
const session = require('./lib/session-manager');
const { requireApiAndSessionKey } = require('./lib/auth');
const router = require('./routers/WppConnect');

// Codigos de saida entendidos pelo scripts/supervisor.js
const EXIT_STOP = 0;
const EXIT_PORT_BUSY = 2;
const EXIT_RESTART = 75;

const logDir = path.join(__dirname, 'logs');
const pidFile = path.join(logDir, 'myzap.pid');

function writePid() {
    fs.mkdirSync(logDir, { recursive: true });
    fs.writeFileSync(pidFile, String(process.pid), 'utf8');
}

function clearPid() {
    try {
        if (fs.existsSync(pidFile) && fs.readFileSync(pidFile, 'utf8').trim() === String(process.pid)) {
            fs.unlinkSync(pidFile);
        }
    } catch {
        // ignora
    }
}

const app = express();
app.disable('x-powered-by');
app.use(helmet({ contentSecurityPolicy: false }));
app.use(rateLimit({
    windowMs: 60 * 1000,
    limit: 600,
    standardHeaders: true,
    legacyHeaders: false
}));

// Valida origem TCP real de loopback (nunca confia apenas no cabecalho Host)
app.use((req, res, next) => {
    const remote = String(req.socket?.remoteAddress || '').toLowerCase();
    const loopback = remote === '127.0.0.1' || remote === '::1' || remote === '::ffff:127.0.0.1';
    if (!loopback) {
        return res.status(403).json({ error: 'Acesso permitido somente em localhost.' });
    }
    req.io = session.io;
    return next();
});

app.use(express.json({ limit: '25mb' }));

// Health check minimo sem expor segredos ou QR Code
app.get('/health', async (req, res) => {
    try {
        const st = await session.status();
        return res.json({
            ok: true,
            service: 'myzap',
            status: st.status,
            connected: st.connected,
            browser: Boolean(browser),
            bundledBrowser: isBundledBrowser()
        });
    } catch {
        return res.json({
            ok: true,
            service: 'myzap',
            status: 'error',
            connected: false,
            browser: Boolean(browser),
            bundledBrowser: isBundledBrowser()
        });
    }
});

const exitSoon = code => setTimeout(() => {
    clearPid();
    process.exit(code);
}, 400);

app.get('/session/status', requireApiAndSessionKey, async (req, res) => {
    return res.json(await session.status());
});

app.post('/session/connect', requireApiAndSessionKey, async (req, res) => {
    if (!browser) {
        return res.status(500).json({ error: 'Navegador Chromium empacotado nao encontrado.' });
    }
    session.connect();
    return res.status(202).json(await session.status());
});

app.post('/session/restart', requireApiAndSessionKey, async (req, res) => {
    res.status(202).json({ restarting: true });
    await session.close();
    exitSoon(EXIT_RESTART);
});

app.post('/session/logout', requireApiAndSessionKey, async (req, res) => {
    await session.logout();
    res.status(202).json({ loggedOut: true });
    exitSoon(EXIT_RESTART);
});

app.post('/shutdown', requireApiAndSessionKey, async (req, res) => {
    res.json({ stopping: true });
    await session.close();
    exitSoon(EXIT_STOP);
});

app.use(router);

app.use((error, req, res, next) => {
    const status = Number(error?.status) || 500;
    console.error(`[ERRO] HTTP ${status}: ${error?.message || 'erro interno'}`);
    return res.status(status).json({ result: status, error: status >= 500 ? 'Erro interno no servico MyZap.' : error.message });
});

session.applyPendingReset();

const server = app.listen(config.port, config.host, () => {
    writePid();
    console.log(`MyZap ativo em http://${config.host}:${config.port} | browserEmpacotado=${isBundledBrowser()}`);
    if (browser && session.isPaired()) {
        session.connect();
    }
});

server.on('error', error => {
    console.error(`[BOOT] Falha ao iniciar servidor: ${error.code || error.message}`);
    clearPid();
    process.exit(error.code === 'EADDRINUSE' ? EXIT_PORT_BUSY : 1);
});

const stop = async () => {
    await session.close();
    clearPid();
    process.exit(EXIT_STOP);
};

process.on('SIGINT', stop);
process.on('SIGTERM', stop);
process.on('unhandledRejection', () => console.error('[PROMISE] Rejeicao nao tratada no servico MyZap.'));
process.on('uncaughtException', () => {
    console.error('[FATAL] Excecao nao tratada no servico MyZap.');
    clearPid();
    process.exit(1);
});
