'use strict';
const Sessions = require('../controllers/sessions');
const { normalizePhone } = require('../lib/media-guard');

const checkNumber = async (req, res, next) => {
    const normalized = normalizePhone(req.body?.number);
    if (!normalized) {
        return res.status(400).json({
            response: false,
            status: 'error',
            message: 'Telefone ausente ou em formato invalido (esperado 10 a 15 digitos).'
        });
    }
    req.body.number = normalized;

    const data = Sessions.getSession(req.body.session);
    if (!data || !data.client) {
        return res.status(503).json({
            response: false,
            status: 'error',
            message: 'WhatsApp nao conectado.'
        });
    }

    try {
        const profile = await data.client.checkNumberStatus(normalized + '@c.us');
        if (!profile || !profile.numberExists) {
            return res.status(400).json({
                response: false,
                status: 'error',
                message: 'O telefone informado nao esta registrado no WhatsApp.'
            });
        }
        return next();
    } catch {
        return res.status(502).json({
            response: false,
            status: 'error',
            message: 'Nao foi possivel validar o numero no WhatsApp neste momento.'
        });
    }
};

exports.checkNumber = checkNumber;
