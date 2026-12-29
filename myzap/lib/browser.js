'use strict';
// Localiza primeiro o Chromium/Chrome for Testing empacotado em myzap/runtime/browser.
// Apenas se ausente (ambiente dev sem bundle), faz fallback para CHROME_PATH ou navegador do sistema.
const fs = require('fs');
const path = require('path');

const bundledRoot = path.join(__dirname, '..', 'runtime', 'browser');

function findBundledBrowser() {
    const directCandidates = [
        path.join(bundledRoot, 'chrome-win64', 'chrome.exe'),
        path.join(bundledRoot, 'chrome.exe'),
        path.join(bundledRoot, 'chromium', 'chrome.exe'),
    ];

    for (const candidate of directCandidates) {
        if (fs.existsSync(candidate)) {
            return candidate;
        }
    }

    if (fs.existsSync(bundledRoot)) {
        try {
            const entries = fs.readdirSync(bundledRoot, { withFileTypes: true });
            for (const entry of entries) {
                if (!entry.isDirectory()) continue;
                const nested = path.join(bundledRoot, entry.name, 'chrome.exe');
                if (fs.existsSync(nested)) {
                    return nested;
                }
            }
        } catch {
            // ignora erro de leitura
        }
    }

    return null;
}

function findBrowser() {
    const bundled = findBundledBrowser();
    if (bundled) {
        return bundled;
    }

    const { CHROME_PATH, PROGRAMFILES, LOCALAPPDATA } = process.env;
    const bases = [PROGRAMFILES, process.env['PROGRAMFILES(X86)'], LOCALAPPDATA].filter(Boolean);
    const candidatos = [CHROME_PATH];

    for (const exe of ['Google/Chrome/Application/chrome.exe', 'Microsoft/Edge/Application/msedge.exe']) {
        for (const base of bases) {
            candidatos.push(path.join(base, exe));
        }
    }

    return candidatos.find(c => c && fs.existsSync(c)) || null;
}

function isBundledBrowser() {
    return Boolean(findBundledBrowser());
}

module.exports = { findBrowser, findBundledBrowser, isBundledBrowser };
