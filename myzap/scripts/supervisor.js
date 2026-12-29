'use strict';
// Supervisor exclusivo da instancia MyZap do Amigo Bicho.
// Garante instancia unica via lock/PID, rotacao limitada de logs e encerramento controlado.
const fs = require('fs');
const path = require('path');
const { spawn } = require('child_process');
require('./gerar-env');
const api = require('./api');

const root = path.join(__dirname, '..');
const logDir = path.join(root, 'logs');
const logFile = path.join(logDir, 'myzap.log');
const supPidFile = path.join(logDir, 'supervisor.pid');
const childPidFile = path.join(logDir, 'myzap.pid');
const MAX_LOG_BYTES = 5 * 1024 * 1024;
const MAX_LOG_ARCHIVES = 3;

let failures = [];
let currentChild = null;
let shuttingDown = false;

function isPidAlive(pid) {
    if (!Number.isInteger(pid) || pid <= 0) return false;
    try {
        process.kill(pid, 0);
        return true;
    } catch {
        return false;
    }
}

function acquireSupervisorLock() {
    fs.mkdirSync(logDir, { recursive: true });
    if (fs.existsSync(supPidFile)) {
        const existingPid = Number(fs.readFileSync(supPidFile, 'utf8').trim());
        if (existingPid !== process.pid && isPidAlive(existingPid)) {
            console.log(`Supervisor MyZap ja em execucao (PID ${existingPid}).`);
            return false;
        }
    }
    fs.writeFileSync(supPidFile, String(process.pid), 'utf8');
    return true;
}

function releaseLocks() {
    for (const f of [supPidFile, childPidFile]) {
        try {
            if (!fs.existsSync(f)) continue;
            const val = Number(fs.readFileSync(f, 'utf8').trim());
            if (f === supPidFile && val !== process.pid) continue;
            if (f === childPidFile && currentChild && val !== currentChild.pid) continue;
            fs.unlinkSync(f);
        } catch {
            // ignora
        }
    }
}

function rotateLogs() {
    fs.mkdirSync(logDir, { recursive: true });
    if (!fs.existsSync(logFile)) return;
    try {
        if (fs.statSync(logFile).size < MAX_LOG_BYTES) return;
        for (let i = MAX_LOG_ARCHIVES; i >= 1; i--) {
            const src = i === 1 ? logFile : `${logFile}.${i - 1}`;
            const dst = `${logFile}.${i}`;
            if (fs.existsSync(src)) {
                if (i === MAX_LOG_ARCHIVES && fs.existsSync(dst)) {
                    fs.unlinkSync(dst);
                }
                fs.renameSync(src, dst);
            }
        }
    } catch {
        // ignora erro transitório de rotacao
    }
}

function startChild() {
    if (shuttingDown) return;
    rotateLogs();
    const fd = fs.openSync(logFile, 'a');
    const child = spawn(process.execPath, ['index.js'], {
        cwd: root,
        stdio: ['ignore', fd, fd],
        windowsHide: true
    });
    currentChild = child;
    try {
        fs.writeFileSync(childPidFile, String(child.pid), 'utf8');
    } catch {
        // ignora
    }

    child.on('exit', code => {
        try { fs.closeSync(fd); } catch { /* noop */ }
        currentChild = null;
        if (shuttingDown || code === 0 || code === 2) {
            releaseLocks();
            process.exit(code || 0);
        }
        if (code === 75) {
            return startChild();
        }
        const now = Date.now();
        failures = [...failures, now].filter(t => now - t < 120000);
        if (failures.length >= 5) {
            releaseLocks();
            process.exit(1);
        }
        const backoffMs = Math.min(30000, 3000 * failures.length);
        setTimeout(startChild, backoffMs);
    });
}

function handleStopSignal() {
    if (shuttingDown) return;
    shuttingDown = true;
    if (currentChild && isPidAlive(currentChild.pid)) {
        try { currentChild.kill('SIGTERM'); } catch { /* noop */ }
        setTimeout(() => {
            if (currentChild && isPidAlive(currentChild.pid)) {
                try { process.kill(currentChild.pid, 'SIGKILL'); } catch { /* noop */ }
            }
            releaseLocks();
            process.exit(0);
        }, 4000);
    } else {
        releaseLocks();
        process.exit(0);
    }
}

process.on('SIGINT', handleStopSignal);
process.on('SIGTERM', handleStopSignal);
process.on('exit', releaseLocks);

if (!acquireSupervisorLock()) {
    process.exit(0);
}

api('GET', '/health').then(
    res => {
        if (res && res.code === 200) {
            console.log('MyZap ja esta em execucao.');
            releaseLocks();
            process.exit(0);
        }
        startChild();
    },
    () => startChild()
);
