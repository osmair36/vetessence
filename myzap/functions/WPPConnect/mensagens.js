'use strict';
const Sessions = require('../../controllers/sessions');
const { validateMediaFile, validateBase64Payload } = require('../../lib/media-guard');

const MAX_TEXT_LENGTH = 8192;

function sanitizeFilename(name, fallback = 'arquivo') {
    const base = String(name || fallback).replace(/[^a-zA-Z0-9._-]/g, '_');
    return base.slice(0, 120) || fallback;
}

module.exports = class Mensagens {

    static async sendText(req, res) {
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';
        const text = typeof req.body.text === 'string' ? req.body.text : '';

        if (!text.trim()) {
            return res.status(400).json({ result: 400, error: 'Texto da mensagem nao informado.' });
        }
        if (text.length > MAX_TEXT_LENGTH) {
            return res.status(413).json({ result: 413, error: `Texto excede o limite de ${MAX_TEXT_LENGTH} caracteres.` });
        }

        try {
            const response = await data.client.sendText(number, text);
            const messageId = response?.id || response?._serialized || null;
            return res.status(200).json({
                result: 200,
                type: 'text',
                session: req.body.session,
                messageId,
                to: req.body.number
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar mensagem de texto.');
            return res.status(500).json({
                result: 500,
                error: 'Falha ao enviar mensagem de texto pelo WhatsApp.'
            });
        }
    }

    static async sendImage(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const caption = typeof req.body.caption === 'string' ? req.body.caption.slice(0, MAX_TEXT_LENGTH) : '';
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';

        try {
            const response = await data.client.sendImage(
                number,
                check.path,
                sanitizeFilename(req.body.filename || check.filename, 'imagem' + check.ext),
                caption
            );
            return res.status(200).json({
                result: 200,
                type: 'image',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session,
                to: req.body.number
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar imagem.');
            return res.status(500).json({ result: 500, error: 'Falha ao enviar imagem pelo WhatsApp.' });
        }
    }

    static async sendVideo(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const caption = typeof req.body.caption === 'string' ? req.body.caption.slice(0, MAX_TEXT_LENGTH) : '';
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';

        try {
            const response = await data.client.sendFile(
                number,
                check.path,
                sanitizeFilename(req.body.filename || check.filename, 'video' + check.ext),
                caption
            );
            return res.status(200).json({
                result: 200,
                type: 'video',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session,
                file: check.filename
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar video.');
            return res.status(500).json({ result: 500, error: 'Falha ao enviar video pelo WhatsApp.' });
        }
    }

    static async sendSticker(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';

        try {
            const response = await data.client.sendImageAsSticker(number, check.path);
            return res.status(200).json({
                result: 200,
                type: 'sticker',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session,
                file: check.filename
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar figurinha.');
            return res.status(500).json({ result: 500, error: 'Falha ao enviar figurinha pelo WhatsApp.' });
        }
    }

    static async sendFile(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const caption = typeof req.body.caption === 'string' ? req.body.caption.slice(0, MAX_TEXT_LENGTH) : '';
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';
        const filename = sanitizeFilename(req.body.filename || check.filename, 'arquivo' + check.ext);

        try {
            const response = await data.client.sendFile(number, check.path, filename, caption);
            return res.status(200).json({
                result: 200,
                type: 'file',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session,
                file: filename
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar arquivo.');
            return res.status(500).json({ result: 500, status: 'FAIL', error: 'Falha ao enviar arquivo pelo WhatsApp.' });
        }
    }

    static async sendFile64(req, res) {
        const check = validateBase64Payload(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';
        const filename = sanitizeFilename(req.body.filename || 'arquivo');
        const caption = typeof req.body.caption === 'string' ? req.body.caption.slice(0, MAX_TEXT_LENGTH) : '';

        try {
            const response = await data.client.sendFileFromBase64(number, req.body.path, filename, caption);
            return res.status(200).json({
                result: 200,
                type: 'file',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session,
                file: filename
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar arquivo Base64.');
            return res.status(500).json({ result: 500, status: 'FAIL', error: 'Falha ao enviar arquivo Base64.' });
        }
    }

    static async sendAudio(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';

        try {
            const response = await data.client.sendVoice(number, check.path);
            return res.status(200).json({
                result: 200,
                type: 'audio',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar audio.');
            return res.status(500).json({ result: 500, error: 'Falha ao enviar audio pelo WhatsApp.' });
        }
    }

    static async sendVoiceBase64(req, res) {
        const check = validateBase64Payload(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }

        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';

        try {
            const response = await data.client.sendVoiceBase64(number, req.body.path);
            return res.status(200).json({
                result: 200,
                type: 'audio',
                messageId: response?.id || response?._serialized || null,
                session: req.body.session
            });
        } catch {
            console.error('[WPPConnect] Falha ao enviar audio Base64.');
            return res.status(500).json({ result: 500, error: 'Falha ao enviar audio Base64.' });
        }
    }

    static async sendLink(req, res) {
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';
        const url = typeof req.body.url === 'string' ? req.body.url.trim() : '';
        if (!/^https?:\/\//i.test(url)) {
            return res.status(400).json({ result: 400, error: 'URL invalida.' });
        }
        try {
            const response = await data.client.sendLinkPreview(number, url, String(req.body.text || '').slice(0, MAX_TEXT_LENGTH));
            return res.status(200).json({ result: 200, type: 'link', messageId: response?.id || null });
        } catch {
            return res.status(500).json({ result: 500, error: 'Falha ao enviar link.' });
        }
    }

    static async sendContact(req, res) {
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';
        try {
            const response = await data.client.sendContactVcard(number, req.body.contact, req.body.name || 'Contato');
            return res.status(200).json({ result: 200, type: 'contact', messageId: response?.id || null });
        } catch {
            return res.status(500).json({ result: 500, error: 'Falha ao enviar contato.' });
        }
    }

    static async sendLocation(req, res) {
        const data = Sessions.getSession(req.body.session);
        const number = req.body.number + '@c.us';
        try {
            const response = await data.client.sendLocation(number, req.body.lat, req.body.log, req.body.title || '');
            return res.status(200).json({ result: 200, type: 'location', messageId: response?.id || null });
        } catch {
            return res.status(500).json({ result: 500, error: 'Falha ao enviar localizacao.' });
        }
    }

    static async reply(req, res) {
        return res.status(501).json({ result: 501, error: 'Operacao nao habilitada nesta instalacao local.' });
    }

    static async forwardMessages(req, res) {
        return res.status(501).json({ result: 501, error: 'Operacao nao habilitada nesta instalacao local.' });
    }

    static async getOrderbyMsg(req, res) {
        return res.status(501).json({ result: 501, error: 'Operacao nao habilitada nesta instalacao local.' });
    }
};
