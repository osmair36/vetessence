'use strict';
const crypto = require('crypto');
const config = require('../config');

function safeEqual(provided, expected) {
    if (typeof provided !== 'string' || typeof expected !== 'string' || expected.length === 0) {
        return false;
    }
    const bufA = Buffer.from(provided, 'utf8');
    const bufB = Buffer.from(expected, 'utf8');
    if (bufA.length !== bufB.length) {
        return false;
    }
    return crypto.timingSafeEqual(bufA, bufB);
}

function requireApiAndSessionKey(req, res, next) {
    const apiToken = typeof req.headers['apitoken'] === 'string' ? req.headers['apitoken'] : '';
    const sessionKey = typeof req.headers['sessionkey'] === 'string' ? req.headers['sessionkey'] : '';

    if (!safeEqual(apiToken, config.token)) {
        return res.status(401).json({ result: 401, status: 'FAIL', reason: 'apitoken ausente ou incorreto' });
    }
    if (!safeEqual(sessionKey, config.sessionKey)) {
        return res.status(401).json({ result: 401, status: 'FAIL', reason: 'sessionkey ausente ou incorreta' });
    }
    return next();
}

module.exports = { safeEqual, requireApiAndSessionKey };
