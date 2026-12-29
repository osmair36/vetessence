'use strict';
// Encerra SOMENTE o processo MyZap desta instalacao (via HTTP /shutdown e PID gravado).
// Nunca encerra processos node.exe genericos de outros aplicativos.
const fs = require('fs');
const path = require('path');
const api = require('./api');

const logDir = path.join(__dirname, '..', 'logs');
const childPidFile = path.join(logDir, 'myzap.pid');
const supPidFile = path.join(logDir, 'supervisor.pid');
const wait = ms => new Promise(r => setTimeout(r, ms));

function readPid(file) {
    try {
        if (!fs.existsSync(file)) return null;
        const pid = Number(fs.readFileSync(file, 'utf8').trim());
        return Number.isInteger(pid) && pid > 0 ? pid : null;
    } catch {
        return null;
    }
}

function isPidAlive(pid) {
    if (!pid) return false;
    try {
        process.kill(pid, 0);
        return true;
    } catch {
        return false;
    }
}

function killPidSafely(pid) {
    if (!pid || !isPidAlive(pid)) return;
    try {
        process.kill(pid, 'SIGTERM');
    } catch {
        // ignora
    }
}

function cleanFile(file) {
    try { if (fs.existsSync(file)) fs.unlinkSync(file); } catch { /* noop */ }
}

(async () => {
    const childPid = readPid(childPidFile);
    const supPid = readPid(supPidFile);

    try {
        const r = await api('POST', '/shutdown');
        if (r && r.code === 200) {
            console.log('Sinal de encerramento enviado ao MyZap.');
        }
    } catch {
        // servico pode ja estar parado ou sem responder
    }

    // Aguarda encerramento gracioso ate 6 segundos
    for (let i = 0; i < 12; i++) {
        const alive = isPidAlive(childPid) || isPidAlive(supPid);
        if (!alive) break;
        await wait(500);
    }

    // Fallback estritamente direcionado aos PIDs salvos desta instalacao
    if (isPidAlive(childPid)) killPidSafely(childPid);
    if (isPidAlive(supPid)) killPidSafely(supPid);

    await wait(500);
    if (!isPidAlive(childPid)) cleanFile(childPidFile);
    if (!isPidAlive(supPid)) cleanFile(supPidFile);

    console.log('MyZap encerrado.');
})();
