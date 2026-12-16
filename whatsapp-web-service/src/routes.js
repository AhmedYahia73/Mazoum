const express = require('express');
const config = require('./config');

function authMiddleware(req, res, next) {
    if (!config.apiSecret) return next();
    const provided = req.header('X-WA-SECRET') || '';
    if (provided !== config.apiSecret) {
        return res.status(401).json({ status: false, message: 'Unauthorized' });
    }
    return next();
}

module.exports = function createRouter(sessionManager) {
    const router = express.Router();
    router.use(authMiddleware);

    router.post('/sessions/:sessionId/start', async (req, res) => {
        try {
            const data = await sessionManager.startSession(req.params.sessionId);
            if (req.body?.phone) {
                const pairing = await sessionManager.requestPairingCode(req.params.sessionId, req.body.phone);
                return res.json({ status: true, data: { ...data, ...pairing } });
            }
            res.json({ status: true, data });
        } catch (err) {
            res.status(500).json({ status: false, message: err.message });
        }
    });

    router.post('/sessions/:sessionId/pairing-code', async (req, res) => {
        try {
            const data = await sessionManager.requestPairingCode(req.params.sessionId, req.body?.phone);
            res.json({ status: true, data });
        } catch (err) {
            res.status(400).json({ status: false, message: err.message });
        }
    });

    router.get('/sessions/:sessionId/status', (req, res) => {
        res.json({ status: true, data: sessionManager.getStatus(req.params.sessionId) });
    });

    router.post('/sessions/:sessionId/logout', async (req, res) => {
        try {
            const data = await sessionManager.logoutSession(req.params.sessionId);
            res.json({ status: true, data });
        } catch (err) {
            res.status(500).json({ status: false, message: err.message });
        }
    });

    router.get('/sessions/:sessionId/chats', async (req, res) => {
        try {
            const knownJids = typeof req.query.jids === 'string' && req.query.jids.trim() !== ''
                ? req.query.jids.split(',').map((j) => j.trim()).filter(Boolean)
                : [];
            const data = await sessionManager.getChats(req.params.sessionId, knownJids);
            res.json({ status: true, data });
        } catch (err) {
            res.status(500).json({ status: false, message: err.message });
        }
    });

    router.post('/sessions/:sessionId/chats/resolve', async (req, res) => {
        try {
            const knownJids = Array.isArray(req.body?.jids) ? req.body.jids.filter(Boolean) : [];
            const data = await sessionManager.getChats(req.params.sessionId, knownJids);
            res.json({ status: true, data });
        } catch (err) {
            res.status(500).json({ status: false, message: err.message });
        }
    });

    router.get('/sessions/:sessionId/chats/:jid/messages', (req, res) => {
        const limit = parseInt(req.query.limit || '50', 10);
        const data = sessionManager.getMessages(req.params.sessionId, req.params.jid, limit);
        res.json({ status: true, data });
    });

    router.post('/sessions/:sessionId/messages/send', async (req, res) => {
        try {
            const data = await sessionManager.sendMessage(req.params.sessionId, req.body);
            res.json({ status: true, data });
        } catch (err) {
            res.status(400).json({ status: false, message: err.message });
        }
    });

    router.post('/sessions/:sessionId/messages/read', async (req, res) => {
        try {
            const { jid, message_ids = [] } = req.body;
            const data = await sessionManager.markRead(req.params.sessionId, jid, message_ids);
            res.json({ status: true, data });
        } catch (err) {
            res.status(400).json({ status: false, message: err.message });
        }
    });

    router.post('/sessions/:sessionId/calls/link', async (req, res) => {
        try {
            const { to = '', type = 'audio', message = '', send = true } = req.body || {};
            const data = await sessionManager.createCallLink(req.params.sessionId, { to, type, message, send });
            res.json({ status: true, data });
        } catch (err) {
            res.status(400).json({ status: false, message: err.message });
        }
    });

    router.post('/sessions/:sessionId/calls/reject', async (req, res) => {
        try {
            const { call_id, call_from } = req.body;
            const data = await sessionManager.rejectCall(req.params.sessionId, call_id, call_from);
            res.json({ status: true, data });
        } catch (err) {
            res.status(400).json({ status: false, message: err.message });
        }
    });

    return router;
};
