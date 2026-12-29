'use strict';
// Valida telefone, tipo, tamanho e diretorio permitido para anexos (bloqueia path traversal e SSRF).
const fs = require('fs');
const path = require('path');

const ROOT_DIR = path.resolve(__dirname, '..');
const ALLOWED_DIRS = [
    path.resolve(ROOT_DIR, 'staging'),
    path.resolve(ROOT_DIR, 'files-received'),
];

const ALLOWED_EXTENSIONS = new Set([
    '.jpg', '.jpeg', '.png', '.webp', '.gif',
    '.pdf', '.doc', '.docx', '.xls', '.xlsx', '.csv', '.txt',
    '.mp3', '.ogg', '.wav', '.m4a', '.mp4',
]);

const MAX_BYTES = Math.max(1, Number(process.env.MAX_MEDIA_MB || 16)) * 1024 * 1024;

function normalizePhone(raw) {
    const digits = String(raw ?? '').replace(/\D/g, '');
    if (!/^\d{10,15}$/.test(digits)) {
        return null;
    }
    return digits;
}

function isRemoteOrUncPath(input) {
    const s = String(input || '').trim();
    if (/^(https?|ftp|file|data):/i.test(s)) {
        return true;
    }
    if (s.startsWith('\\\\') || s.startsWith('//')) {
        return true;
    }
    return false;
}

function ensurePathInsideAllowedDirs(resolvedPath) {
    const normalized = path.resolve(resolvedPath);
    for (const dir of ALLOWED_DIRS) {
        const dirWithSep = dir.endsWith(path.sep) ? dir : dir + path.sep;
        if (process.platform === 'win32') {
            if (normalized.toLowerCase().startsWith(dirWithSep.toLowerCase())) {
                return true;
            }
        } else if (normalized.startsWith(dirWithSep)) {
            return true;
        }
    }
    return false;
}

function validateMediaFile(inputPath) {
    if (typeof inputPath !== 'string' || inputPath.trim() === '') {
        return { ok: false, status: 400, error: 'Caminho do arquivo nao informado.' };
    }

    const raw = inputPath.trim();
    if (isRemoteOrUncPath(raw)) {
        return { ok: false, status: 403, error: 'URLs remotas e caminhos de rede sao bloqueados por seguranca. Envie o arquivo pelo staging local.' };
    }

    const candidate = path.isAbsolute(raw) ? path.resolve(raw) : path.resolve(ROOT_DIR, raw);
    if (!ensurePathInsideAllowedDirs(candidate)) {
        return { ok: false, status: 403, error: 'Caminho fora do diretorio de staging permitido.' };
    }

    if (!fs.existsSync(candidate)) {
        return { ok: false, status: 404, error: 'Arquivo de midia nao encontrado no staging.' };
    }

    let realPath;
    try {
        realPath = fs.realpathSync(candidate);
    } catch {
        return { ok: false, status: 400, error: 'Nao foi possivel resolver o caminho do arquivo.' };
    }

    if (!ensurePathInsideAllowedDirs(realPath)) {
        return { ok: false, status: 403, error: 'Acesso bloqueado: link simbolico fora do diretorio permitido.' };
    }

    let stat;
    try {
        stat = fs.statSync(realPath);
    } catch {
        return { ok: false, status: 400, error: 'Nao foi possivel inspecionar o arquivo.' };
    }

    if (!stat.isFile()) {
        return { ok: false, status: 400, error: 'O caminho informado nao e um arquivo valido.' };
    }

    if (stat.size <= 0 || stat.size > MAX_BYTES) {
        return { ok: false, status: 413, error: `Tamanho de midia invalido (limite: ${Math.round(MAX_BYTES / (1024 * 1024))} MB).` };
    }

    const ext = path.extname(realPath).toLowerCase();
    if (!ALLOWED_EXTENSIONS.has(ext)) {
        return { ok: false, status: 415, error: `Tipo de arquivo nao permitido (${ext || 'sem extensao'}).` };
    }

    return { ok: true, path: realPath, filename: path.basename(realPath), size: stat.size, ext };
}

function validateBase64Payload(base64Str) {
    if (typeof base64Str !== 'string' || base64Str.trim() === '') {
        return { ok: false, status: 400, error: 'Conteudo Base64 nao informado.' };
    }
    const approxBytes = Math.ceil((base64Str.length * 3) / 4);
    if (approxBytes > MAX_BYTES) {
        return { ok: false, status: 413, error: `Payload Base64 excede o limite de ${Math.round(MAX_BYTES / (1024 * 1024))} MB.` };
    }
    return { ok: true };
}

module.exports = {
    ALLOWED_DIRS,
    ALLOWED_EXTENSIONS,
    MAX_BYTES,
    normalizePhone,
    validateMediaFile,
    validateBase64Payload,
};
