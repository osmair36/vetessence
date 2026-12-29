'use strict';
// Webhooks ficam desativados por padrao (WEBHOOK_URL vazio).
// Se configurados futuramente, aceita somente destino loopback para evitar SSRF/vazamento.
const Sessions = require('../controllers/sessions');
const superagent = require('superagent');
require('superagent-queue');

function isAllowedLoopbackWebhook(rawUrl) {
    if (typeof rawUrl !== 'string' || rawUrl.trim() === '') {
        return false;
    }
    try {
        const parsed = new URL(rawUrl.trim());
        if (!['http:', 'https:'].includes(parsed.protocol)) {
            return false;
        }
        return ['127.0.0.1', 'localhost', '::1'].includes(parsed.hostname.toLowerCase());
    } catch {
        return false;
    }
}

module.exports = class Webhooks {
    static async wh_messages(session, response) {
        const data = Sessions.getSession(session);
        if (!data || !isAllowedLoopbackWebhook(data.wh_message)) return;
        try {
            await superagent.post(data.wh_message).send(response).queue('messages').end(() => {});
        } catch {
            console.error('[WEBHOOK] Falha ao entregar evento de mensagem.');
        }
    }

    static async wh_connect(session, response) {
        const data = Sessions.getSession(session);
        if (response === 'autocloseCalled' || response === 'desconnectedMobile') {
            Sessions.deleteSession(session);
        }
        if (!data || !isAllowedLoopbackWebhook(data.wh_connect)) return;
        try {
            await superagent
                .post(data.wh_connect)
                .send({ wook: 'STATUS_CONNECT', result: 200, session, status: response })
                .queue('connection')
                .end(() => {});
        } catch {
            console.error('[WEBHOOK] Falha ao entregar evento de conexao.');
        }
    }

    static async wh_status(session, response) {
        const data = Sessions.getSession(session);
        if (!data || !isAllowedLoopbackWebhook(data.wh_status)) return;
        try {
            await superagent.post(data.wh_status).send(response).queue('status').end(() => {});
        } catch {
            console.error('[WEBHOOK] Falha ao entregar evento de status.');
        }
    }

    static async wh_qrcode() {
        // Nunca envia QR Code por webhook para evitar vazamento de credencial temporaria de pareamento.
    }
};
