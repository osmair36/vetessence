'use strict';
const Sessions = require('../../controllers/sessions');
const { validateMediaFile } = require('../../lib/media-guard');

module.exports = class Status {

    static async sendTextToStorie(req, res) {
        const data = Sessions.getSession(req.body.session);
        if (!req.body.text) {
            return res.status(400).json({ status: 400, error: 'Texto nao informado.' });
        }
        await data.client.sendText('status@broadcast', String(req.body.text));
        return res.status(200).json({ result: 200, status: 'SUCCESS' });
    }

    static async sendImageToStorie(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }
        try {
            const data = Sessions.getSession(req.body.session);
            await data.client.sendImage('status@broadcast', check.path, check.filename, String(req.body.caption || ''));
            return res.status(200).json({ result: 200, status: 'SUCCESS' });
        } catch {
            return res.status(500).json({ result: 500, error: 'Falha ao publicar imagem no status.' });
        }
    }

    static async sendVideoToStorie(req, res) {
        const check = validateMediaFile(req.body.path);
        if (!check.ok) {
            return res.status(check.status).json({ result: check.status, error: check.error });
        }
        try {
            const data = Sessions.getSession(req.body.session);
            await data.client.sendFile('status@broadcast', check.path, check.filename, String(req.body.caption || ''));
            return res.status(200).json({ result: 200, status: 'SUCCESS' });
        } catch {
            return res.status(500).json({ result: 500, error: 'Falha ao publicar video no status.' });
        }
    }
};
