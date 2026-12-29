'use strict';
const Sessions = require('../controllers/sessions');
const config = require('../config');
const { safeEqual } = require('../lib/auth');

const falha = (res, code, status, message) => res.status(code).json({ response: false, status, message });

const checkParams = async (req, res, next) => {
    const apiToken = typeof req.headers['apitoken'] === 'string' ? req.headers['apitoken'] : '';
    const sessionKey = typeof req.headers['sessionkey'] === 'string' ? req.headers['sessionkey'] : '';

    if (!safeEqual(apiToken, config.token)) {
        return falha(res, 401, 'Unauthorized', 'apitoken ausente ou incorreto.');
    }
    if (!safeEqual(sessionKey, config.sessionKey)) {
        return falha(res, 401, 'Unauthorized', 'sessionkey ausente ou incorreta.');
    }

    const session = typeof req.body?.session === 'string' ? req.body.session.trim() : '';
    if (!session || session !== config.sessionName) {
        return falha(res, 401, 'Unauthorized', 'Sessao nao informada ou invalida.');
    }

    const data = Sessions.getSession(session);
    if (!data || !data.client) {
        return falha(res, 503, 'Service Unavailable', 'WhatsApp nao conectado.');
    }

    let connected = false;
    try {
        connected = !!(await data.client.isConnected());
    } catch {
        connected = false;
    }
    if (!connected) {
        return falha(res, 503, 'Disconnected', 'A sessao do WhatsApp informada nao esta ativa.');
    }

    return next();
};

exports.checkParams = checkParams;
