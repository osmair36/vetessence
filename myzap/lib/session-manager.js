'use strict';
// Controla a unica sessao de WhatsApp exclusiva desta instalacao.
const fs = require('fs');
const path = require('path');
const Sessions = require('../controllers/sessions');
const engine = require('../engines/WppConnect');
const config = require('../config');
const { findBrowser, isBundledBrowser } = require('./browser');

const name = config.sessionName;
const tokensDir = path.join(__dirname, '..', 'tokens');
const pairedFile = path.join(tokensDir, `${name}.paired`);
const resetFile = path.join(tokensDir, `${name}.reset`);
const QR_TTL_MS = 90 * 1000;
const io = { emit() {} };

function applyPendingReset() {
    if (!fs.existsSync(resetFile)) return;
    fs.rmSync(path.join(tokensDir, name), { recursive: true, force: true, maxRetries: 5, retryDelay: 500 });
    fs.rmSync(pairedFile, { force: true });
    fs.rmSync(resetFile, { force: true });
}

const isPaired = () => fs.existsSync(pairedFile);

function connect() {
    const atual = Sessions.getSession(name);
    if (atual && !atual.failed && atual.status !== 'disconnected') return;

    Sessions.checkAddUser(name);
    Sessions.addInfoSession(name, {
        failed: false,
        status: 'starting',
        qrCode: null,
        qrGeneratedAt: null,
        phone: null,
        pushname: null,
        apitoken: config.token,
        sessionkey: config.sessionKey,
        wh_message: config.webhookUrl
    });

    engine.start({ io }, null, name)
        .then(async () => {
            const sess = Sessions.getSession(name);
            if (sess?.client) {
                fs.mkdirSync(tokensDir, { recursive: true });
                fs.writeFileSync(pairedFile, new Date().toISOString());

                let phone = sess.phone || null;
                let pushname = sess.pushname || null;
                try {
                    const host = await sess.client.getHostDevice();
                    if (host) {
                        phone = host.id?.user || host.wid?.user || phone;
                        pushname = host.pushname || host.verifiedName || pushname;
                    }
                } catch {
                    // opcional
                }

                Sessions.addInfoSession(name, {
                    qrCode: null,
                    qrGeneratedAt: null,
                    phone,
                    pushname,
                    failed: false,
                    status: 'connected'
                });
            } else {
                Sessions.addInfoSession(name, { failed: true, qrCode: null, qrGeneratedAt: null });
            }
        })
        .catch(() => {
            console.error('[SESSAO] Falha ao iniciar sessao WhatsApp.');
            Sessions.addInfoSession(name, { failed: true, qrCode: null, qrGeneratedAt: null });
        });
}

async function status() {
    const data = Sessions.getSession(name);
    let connected = false;
    if (data && data.client) {
        try {
            connected = !!(await data.client.isConnected());
        } catch {
            connected = false;
        }
    }

    // Limpa QR Code automaticamente se conectado ou expirado (>90s)
    if (data && data.qrCode) {
        const expired = data.qrGeneratedAt && (Date.now() - data.qrGeneratedAt > QR_TTL_MS);
        if (connected || expired) {
            Sessions.addInfoSession(name, { qrCode: null, qrGeneratedAt: null });
            data.qrCode = null;
        }
    }

    let state = 'disconnected';
    if (connected) state = 'connected';
    else if (data && data.failed) state = 'error';
    else if (data && data.qrCode && !['qrReadSuccess', 'isLogged', 'inChat'].includes(data.status)) state = 'qrcode';
    else if (data && data.client) state = 'disconnected';
    else if (data && data.status === 'starting') state = 'starting';
    else if (data) state = 'starting';

    let phone = data?.phone || null;
    let pushname = data?.pushname || null;
    if (connected && !phone && data?.client) {
        try {
            const host = await data.client.getHostDevice();
            if (host) {
                phone = host.id?.user || host.wid?.user || null;
                pushname = host.pushname || host.verifiedName || null;
                Sessions.addInfoSession(name, { phone, pushname });
            }
        } catch {
            // ignora erro transitório
        }
    }

    return {
        session: name,
        connected,
        status: state,
        detail: data ? data.status : null,
        qrCode: state === 'qrcode' ? data.qrCode : null,
        paired: isPaired(),
        phone: connected ? phone : null,
        pushname: connected ? pushname : null,
        browser: Boolean(findBrowser()),
        bundledBrowser: isBundledBrowser()
    };
}

async function close() {
    const data = Sessions.getSession(name);
    if (!data) return;
    if (data.healthCheckInterval) clearInterval(data.healthCheckInterval);
    if (data.client) await data.client.close().catch(() => {});
}

async function logout() {
    const data = Sessions.getSession(name);
    fs.mkdirSync(tokensDir, { recursive: true });
    fs.writeFileSync(resetFile, '1');
    if (data && data.client) await data.client.logout().catch(() => {});
    await close();
    Sessions.addInfoSession(name, { qrCode: null, qrGeneratedAt: null, phone: null, pushname: null, status: 'disconnected' });
}

module.exports = { io, connect, status, close, logout, isPaired, applyPendingReset };
