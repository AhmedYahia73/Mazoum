const path = require('path');
const fs = require('fs');
const axios = require('axios');
const pino = require('pino');
const QRCode = require('qrcode');
const {
    default: makeWASocket,
    useMultiFileAuthState,
    DisconnectReason,
    fetchLatestBaileysVersion,
} = require('@whiskeysockets/baileys');
const config = require('./config');

const logger = pino({ level: 'warn' });

const ACK_STATUS_MAP = {
    0: 'failed',
    1: 'pending',
    2: 'sent',
    3: 'delivered',
    4: 'read',
    5: 'read',
};

function normalizeJid(input) {
    if (!input) return '';
    if (input.includes('@')) return input;
    const digits = String(input).replace(/[^0-9]/g, '');
    return digits ? `${digits}@s.whatsapp.net` : '';
}

function extractMessageText(msg) {
    const m = msg?.message;
    if (!m) return { type: 'unknown', body: '' };
    if (m.conversation) return { type: 'text', body: m.conversation };
    if (m.extendedTextMessage?.text) return { type: 'text', body: m.extendedTextMessage.text };
    if (m.imageMessage) return { type: 'image', body: m.imageMessage.caption || '[image]' };
    if (m.videoMessage) return { type: 'video', body: m.videoMessage.caption || '[video]' };
    if (m.documentMessage) return { type: 'document', body: m.documentMessage.fileName || '[document]' };
    if (m.audioMessage) return { type: 'audio', body: '[audio]' };
    if (m.stickerMessage) return { type: 'sticker', body: '[sticker]' };
    if (m.buttonsResponseMessage) return { type: 'button', body: m.buttonsResponseMessage.selectedDisplayText || '' };
    if (m.listResponseMessage) return { type: 'interactive', body: m.listResponseMessage.title || '' };
    return { type: Object.keys(m)[0] || 'unknown', body: '' };
}

class SessionManager {
    constructor(io) {
        this.io = io;
        this.sessions = new Map();
        if (!fs.existsSync(config.sessionsDir)) {
            fs.mkdirSync(config.sessionsDir, { recursive: true });
        }
    }

    emitEvent(sessionId, event, payload) {
        if (this.io) {
            this.io.to(`session:${sessionId}`).emit(event, { sessionId, ...payload });
        }
        if (config.laravelWebhookUrl) {
            axios.post(
                config.laravelWebhookUrl,
                { session_key: sessionId, event, payload },
                {
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WA-SECRET': config.apiSecret,
                    },
                    timeout: 5000,
                }
            ).catch((err) => {
                console.error(`[Webhook error][${sessionId}][${event}]:`, err.message);
            });
        }
    }

    getOrCreateMeta(sessionId) {
        if (!this.sessions.has(sessionId)) {
            this.sessions.set(sessionId, {
                sock: null,
                state: 'disconnected',
                qrRaw: null,
                qrBase64: null,
                phone: null,
                name: null,
                chats: new Map(),
                messages: new Map(),
            });
        }
        return this.sessions.get(sessionId);
    }

    upsertChat(meta, chat) {
        if (!chat?.id) return;
        const existing = meta.chats.get(chat.id) || {};
        meta.chats.set(chat.id, {
            jid: chat.id,
            phone: chat.id.split('@')[0],
            name: chat.name || chat.notify || existing.name || chat.id.split('@')[0],
            unread_count: chat.unreadCount ?? existing.unread_count ?? 0,
            last_message: chat.last_message ?? existing.last_message ?? null,
            last_message_at: chat.conversationTimestamp
                ? Number(chat.conversationTimestamp)
                : (existing.last_message_at || null),
        });
    }

    pushMessage(meta, rawMsg) {
        const jid = rawMsg?.key?.remoteJid;
        if (!jid || jid === 'status@broadcast') return null;

        const { type, body } = extractMessageText(rawMsg);
        const timestamp = rawMsg.messageTimestamp ? Number(rawMsg.messageTimestamp) : Math.floor(Date.now() / 1000);
        const formatted = {
            message_id: rawMsg.key.id,
            jid,
            from_me: Boolean(rawMsg.key.fromMe),
            sender_phone: (rawMsg.key.participant || jid).split('@')[0],
            message_type: type,
            body,
            status: rawMsg.key.fromMe ? (ACK_STATUS_MAP[rawMsg.status] || 'sent') : 'received',
            timestamp,
        };

        if (!meta.messages.has(jid)) {
            meta.messages.set(jid, []);
        }
        const list = meta.messages.get(jid);
        const existingIdx = list.findIndex((m) => m.message_id === formatted.message_id);
        if (existingIdx >= 0) {
            list[existingIdx] = { ...list[existingIdx], ...formatted };
        } else {
            list.push(formatted);
            if (list.length > 500) list.shift();
        }

        this.upsertChat(meta, {
            id: jid,
            name: rawMsg.pushName,
            last_message: body,
            conversationTimestamp: timestamp,
        });

        return formatted;
    }

    async startSession(sessionId) {
        const meta = this.getOrCreateMeta(sessionId);
        if (meta.sock && (meta.state === 'connected' || meta.state === 'qr_ready' || meta.state === 'connecting')) {
            return this.getStatus(sessionId);
        }

        meta.state = 'connecting';
        const authDir = path.join(config.sessionsDir, `session_${sessionId}`);
        const { state, saveCreds } = await useMultiFileAuthState(authDir);
        const { version } = await fetchLatestBaileysVersion();

        const sock = makeWASocket({
            version,
            logger,
            auth: state,
            printQRInTerminal: false,
            syncFullHistory: true,
        });

        meta.sock = sock;

        sock.ev.on('creds.update', saveCreds);

        sock.ev.on('connection.update', async (update) => {
            const { connection, lastDisconnect, qr } = update;

            if (qr) {
                meta.state = 'qr_ready';
                meta.qrRaw = qr;
                meta.qrBase64 = await QRCode.toDataURL(qr);
                this.emitEvent(sessionId, 'qr', {
                    state: meta.state,
                    qr_raw: meta.qrRaw,
                    qr_base64: meta.qrBase64,
                });
            }

            if (connection === 'open') {
                meta.state = 'connected';
                meta.qrRaw = null;
                meta.qrBase64 = null;
                meta.phone = sock.user?.id ? sock.user.id.split(':')[0].split('@')[0] : null;
                meta.name = sock.user?.name || null;

                this.emitEvent(sessionId, 'connection.update', {
                    state: 'connected',
                    phone: meta.phone,
                    name: meta.name,
                });
            }

            if (connection === 'close') {
                const statusCode = lastDisconnect?.error?.output?.statusCode;
                const shouldReconnect = statusCode !== DisconnectReason.loggedOut;

                meta.state = 'disconnected';
                meta.sock = null;

                this.emitEvent(sessionId, 'connection.update', {
                    state: 'disconnected',
                    reason: statusCode || 'closed',
                });

                if (shouldReconnect) {
                    setTimeout(() => this.startSession(sessionId), 3000);
                } else if (fs.existsSync(authDir)) {
                    fs.rmSync(authDir, { recursive: true, force: true });
                }
            }
        });

        sock.ev.on('messaging-history.set', ({ chats, messages }) => {
            if (Array.isArray(chats)) {
                chats.forEach((c) => this.upsertChat(meta, c));
            }
            if (Array.isArray(messages)) {
                messages.forEach((m) => this.pushMessage(meta, m));
            }
            this.emitEvent(sessionId, 'history.synced', {
                chats_count: meta.chats.size,
            });
        });

        sock.ev.on('chats.upsert', (chats) => {
            chats.forEach((c) => this.upsertChat(meta, c));
            this.emitEvent(sessionId, 'chats.upsert', { chats: Array.from(meta.chats.values()) });
        });

        sock.ev.on('messages.upsert', ({ messages, type }) => {
            const parsed = [];
            for (const m of messages) {
                const item = this.pushMessage(meta, m);
                if (item) parsed.push(item);
            }
            if (parsed.length > 0) {
                this.emitEvent(sessionId, 'messages.upsert', { type, messages: parsed });
            }
        });

        sock.ev.on('messages.update', (updates) => {
            const mapped = [];
            for (const u of updates) {
                const jid = u.key?.remoteJid;
                const id = u.key?.id;
                const status = u.update?.status !== undefined ? ACK_STATUS_MAP[u.update.status] : null;
                if (!jid || !id || !status) continue;

                const list = meta.messages.get(jid) || [];
                const msg = list.find((m) => m.message_id === id);
                if (msg) msg.status = status;

                mapped.push({ jid, message_id: id, status });
            }
            if (mapped.length > 0) {
                this.emitEvent(sessionId, 'messages.update', { updates: mapped });
            }
        });

        sock.ev.on('call', (calls) => {
            this.emitEvent(sessionId, 'call', { calls });
        });

        return this.getStatus(sessionId);
    }

    getStatus(sessionId) {
        const meta = this.getOrCreateMeta(sessionId);
        return {
            session_key: sessionId,
            state: meta.state,
            phone: meta.phone,
            name: meta.name,
            qr_raw: meta.qrRaw,
            qr_base64: meta.qrBase64,
        };
    }

    async logoutSession(sessionId) {
        const meta = this.sessions.get(sessionId);
        if (meta?.sock) {
            await meta.sock.logout();
            meta.sock = null;
        }
        const authDir = path.join(config.sessionsDir, `session_${sessionId}`);
        if (fs.existsSync(authDir)) {
            fs.rmSync(authDir, { recursive: true, force: true });
        }
        this.sessions.delete(sessionId);
        return { session_key: sessionId, state: 'disconnected' };
    }

    getChats(sessionId) {
        const meta = this.getOrCreateMeta(sessionId);
        return Array.from(meta.chats.values()).sort(
            (a, b) => (b.last_message_at || 0) - (a.last_message_at || 0)
        );
    }

    getMessages(sessionId, jidOrPhone, limit = 50) {
        const meta = this.getOrCreateMeta(sessionId);
        const jid = normalizeJid(jidOrPhone);
        const list = meta.messages.get(jid) || [];
        return list.slice(-Math.max(1, Math.min(500, limit)));
    }

    async sendMessage(sessionId, { to, type = 'text', text = '', mediaUrl = '', caption = '', fileName = '' }) {
        const meta = this.sessions.get(sessionId);
        if (!meta?.sock || meta.state !== 'connected') {
            throw new Error('Session is not connected');
        }
        const jid = normalizeJid(to);
        if (!jid) throw new Error('Invalid recipient');

        let content;
        if (type === 'image' && mediaUrl) {
            content = { image: { url: mediaUrl }, caption: caption || text };
        } else if (type === 'video' && mediaUrl) {
            content = { video: { url: mediaUrl }, caption: caption || text };
        } else if (type === 'document' && mediaUrl) {
            content = { document: { url: mediaUrl }, fileName: fileName || 'file.pdf', caption: caption || text };
        } else {
            content = { text: text || '' };
        }

        const sent = await meta.sock.sendMessage(jid, content);
        return this.pushMessage(meta, sent);
    }

    async markRead(sessionId, jidOrPhone, messageIds = []) {
        const meta = this.sessions.get(sessionId);
        if (!meta?.sock || meta.state !== 'connected') {
            throw new Error('Session is not connected');
        }
        const jid = normalizeJid(jidOrPhone);
        const keys = messageIds.map((id) => ({ remoteJid: jid, id, fromMe: false }));
        if (keys.length > 0) {
            await meta.sock.readMessages(keys);
        }
        return { ok: true };
    }

    async rejectCall(sessionId, callId, callFrom) {
        const meta = this.sessions.get(sessionId);
        if (!meta?.sock || meta.state !== 'connected') {
            throw new Error('Session is not connected');
        }
        await meta.sock.rejectCall(callId, normalizeJid(callFrom));
        return { ok: true };
    }
}

module.exports = SessionManager;
