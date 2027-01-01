const path = require('path');
const fs = require('fs');
const axios = require('axios');
const pino = require('pino');
const QRCode = require('qrcode');
const config = require('./config');
const {
    loadBaileys,
    ACK_STATUS_MAP,
    extractPhoneFromJid,
    normalizeJid,
    extractMessageText,
    downloadAndSaveMedia,
} = require('./helpers');

const logger = pino({ level: 'warn' });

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

    getSessionAuthDir(sessionId) {
        return path.join(config.sessionsDir, `session_${sessionId}`);
    }

    loadLidMappingsFromAuthDir(sessionId, meta) {
        const authDir = this.getSessionAuthDir(sessionId);
        if (!fs.existsSync(authDir)) return;
        try {
            const files = fs.readdirSync(authDir);
            for (const file of files) {
                const match = file.match(/^lid-mapping-(.+)_reverse\.json$/);
                if (!match) continue;
                const lidUser = match[1];
                try {
                    const raw = fs.readFileSync(path.join(authDir, file), 'utf8');
                    const pn = JSON.parse(raw);
                    if (typeof pn === 'string' && /^\d+$/.test(pn)) {
                        meta.lidToPhone.set(`${lidUser}@lid`, pn);
                    }
                } catch (_) {
                    // Ignore malformed mapping file
                }
            }
        } catch (_) {
            // Ignore directory read error
        }
    }

    loadStore(sessionId, meta) {
        const storePath = path.join(this.getSessionAuthDir(sessionId), 'store.json');
        if (fs.existsSync(storePath)) {
            try {
                const data = JSON.parse(fs.readFileSync(storePath, 'utf8'));
                if (data.lidToPhone && typeof data.lidToPhone === 'object') {
                    for (const [lid, phone] of Object.entries(data.lidToPhone)) {
                        if (phone) meta.lidToPhone.set(lid, phone);
                    }
                }
                if (data.contacts && typeof data.contacts === 'object') {
                    for (const [jid, c] of Object.entries(data.contacts)) {
                        meta.contacts.set(jid, c);
                    }
                }
                if (data.chats && typeof data.chats === 'object') {
                    for (const [jid, chat] of Object.entries(data.chats)) {
                        meta.chats.set(jid, chat);
                    }
                }
            } catch (_) {
                // Ignore corrupt store.json
            }
        }
        this.loadLidMappingsFromAuthDir(sessionId, meta);
    }

    scheduleSaveStore(sessionId, meta) {
        if (meta.saveTimer) clearTimeout(meta.saveTimer);
        meta.saveTimer = setTimeout(() => {
            const authDir = this.getSessionAuthDir(sessionId);
            if (!fs.existsSync(authDir)) return;
            try {
                const payload = {
                    lidToPhone: Object.fromEntries(meta.lidToPhone),
                    contacts: Object.fromEntries(meta.contacts),
                    chats: Object.fromEntries(meta.chats),
                };
                fs.writeFileSync(path.join(authDir, 'store.json'), JSON.stringify(payload), 'utf8');
            } catch (_) {
                // Ignore write error
            }
        }, 1000);
    }

    getOrCreateMeta(sessionId) {
        if (!this.sessions.has(sessionId)) {
            const meta = {
                sessionId,
                sock: null,
                authKeys: null,
                state: 'disconnected',
                qrRaw: null,
                qrBase64: null,
                pairingCode: null,
                phone: null,
                name: null,
                chats: new Map(),
                messages: new Map(),
                contacts: new Map(),
                lidToPhone: new Map(),
                appStateSynced: false,
                saveTimer: null,
            };
            this.loadStore(sessionId, meta);
            this.sessions.set(sessionId, meta);
        }
        return this.sessions.get(sessionId);
    }

    isPlaceholderName(name, jid, phone) {
        if (!name) return true;
        const jidUser = jid ? jid.split('@')[0].split(':')[0] : '';
        return name === jidUser || (phone && name === phone);
    }

    recordContact(meta, contact) {
        if (!contact) return;
        const id = contact.id || null;
        const lid = contact.lid || (id && id.endsWith('@lid') ? id : null);
        const pnJid = contact.pnJid || (typeof contact.phoneNumber === 'string' && contact.phoneNumber.includes('@') ? contact.phoneNumber : null);
        const rawPhoneDigits = typeof contact.phoneNumber === 'string' && !contact.phoneNumber.includes('@')
            ? contact.phoneNumber.replace(/[^0-9]/g, '')
            : null;

        const phone = extractPhoneFromJid(id)
            || extractPhoneFromJid(pnJid)
            || (rawPhoneDigits || null);

        if (lid && phone) {
            meta.lidToPhone.set(lid, phone);
        }

        const keys = [id, lid, pnJid, phone ? `${phone}@s.whatsapp.net` : null].filter(Boolean);
        for (const key of keys) {
            const prev = meta.contacts.get(key) || {};
            meta.contacts.set(key, {
                name: contact.name || prev.name || null,
                notify: contact.notify || prev.notify || null,
                verifiedName: contact.verifiedName || prev.verifiedName || null,
                phone: phone || prev.phone || null,
            });
        }

        for (const key of keys) {
            const existingChat = meta.chats.get(key);
            if (!existingChat) continue;
            const contactInfo = meta.contacts.get(key);
            const bestName = contactInfo?.name || contactInfo?.verifiedName || contactInfo?.notify || null;
            if (phone && !existingChat.phone) {
                existingChat.phone = phone;
            }
            if (bestName && (this.isPlaceholderName(existingChat.name, key, existingChat.phone) || contactInfo?.name)) {
                existingChat.name = bestName;
            }
        }
        if (meta.sessionId) {
            this.scheduleSaveStore(meta.sessionId, meta);
        }
    }

    resolvePhone(meta, jid, pnJid = null) {
        if (!jid) return null;
        const direct = extractPhoneFromJid(jid) || extractPhoneFromJid(pnJid);
        if (direct) return direct;
        if (meta.lidToPhone.has(jid)) return meta.lidToPhone.get(jid);
        const contact = meta.contacts.get(jid);
        if (contact?.phone) return contact.phone;
        return null;
    }

    upsertChat(meta, chat) {
        if (!chat?.id || chat.id === 'status@broadcast') return;
        const jid = chat.id;
        const existing = meta.chats.get(jid) || {};

        let phone = this.resolvePhone(meta, jid, chat.pnJid);
        if (!phone && existing.phone && existing.phone !== jid.split('@')[0]) {
            phone = existing.phone;
        }
        if (jid.endsWith('@lid') && phone && chat.pnJid) {
            meta.lidToPhone.set(jid, phone);
        }

        const contact = meta.contacts.get(jid)
            || (phone ? meta.contacts.get(`${phone}@s.whatsapp.net`) : null);

        const candidateName = chat.name
            || chat.subject
            || chat.verifiedName
            || chat.notify
            || contact?.name
            || contact?.verifiedName
            || contact?.notify
            || null;

        let name = existing.name || null;
        if (this.isPlaceholderName(name, jid, phone)) {
            name = null;
        }
        if (candidateName && (!name || chat.name || contact?.name)) {
            name = candidateName;
        }

        const nextUnread = chat.unreadCount ?? existing.unread_count ?? 0;
        if (chat.unreadCount === 0) {
            for (const rJid of this.getRelatedJids(meta, jid)) {
                const rChat = meta.chats.get(rJid);
                if (rChat && rChat.unread_count !== 0) {
                    rChat.unread_count = 0;
                }
            }
        }

        meta.chats.set(jid, {
            jid,
            phone: phone || null,
            name: name || null,
            unread_count: nextUnread,
            last_message: chat.last_message ?? existing.last_message ?? null,
            last_message_at: chat.conversationTimestamp
                ? Number(chat.conversationTimestamp)
                : (existing.last_message_at || null),
        });
        if (meta.sessionId) {
            this.scheduleSaveStore(meta.sessionId, meta);
        }
    }

    async pushMessage(meta, rawMsg, { isLive = false, mediaUrl = null } = {}) {
        const jid = rawMsg?.key?.remoteJid;
        if (!jid || jid === 'status@broadcast') return null;

        if (jid.endsWith('@lid') && rawMsg?.key?.remoteJidAlt) {
            const altPhone = extractPhoneFromJid(rawMsg.key.remoteJidAlt);
            if (altPhone) meta.lidToPhone.set(jid, altPhone);
        }
        const participant = rawMsg?.key?.participant;
        if (participant && participant.endsWith('@lid') && rawMsg?.key?.participantAlt) {
            const altPartPhone = extractPhoneFromJid(rawMsg.key.participantAlt);
            if (altPartPhone) meta.lidToPhone.set(participant, altPartPhone);
        }

        const senderJid = participant || jid;
        const senderPhone = this.resolvePhone(meta, senderJid, rawMsg?.key?.remoteJidAlt || rawMsg?.key?.participantAlt);

        const { type, body } = extractMessageText(rawMsg);
        const timestamp = rawMsg.messageTimestamp ? Number(rawMsg.messageTimestamp) : Math.floor(Date.now() / 1000);
        const fromMe = Boolean(rawMsg.key.fromMe);
        const chatPushName = !fromMe && rawMsg.pushName ? rawMsg.pushName : null;

        if (chatPushName) {
            this.recordContact(meta, { id: senderJid, notify: chatPushName, pnJid: rawMsg?.key?.remoteJidAlt });
        }

        if (!meta.messages.has(jid)) {
            meta.messages.set(jid, []);
        }
        const list = meta.messages.get(jid);
        const existingIdx = list.findIndex((m) => m.message_id === rawMsg.key.id);
        const isNewMessage = existingIdx < 0;

        let unreadCountOverride;
        if (isLive && isNewMessage) {
            if (fromMe) {
                unreadCountOverride = 0;
                for (const rJid of this.getRelatedJids(meta, jid)) {
                    const rChat = meta.chats.get(rJid);
                    if (rChat && rChat.unread_count !== 0) {
                        rChat.unread_count = 0;
                    }
                }
            } else {
                const prevUnread = meta.chats.get(jid)?.unread_count || 0;
                unreadCountOverride = prevUnread + 1;
            }
        }

        this.upsertChat(meta, {
            id: jid,
            pnJid: rawMsg?.key?.remoteJidAlt || null,
            notify: chatPushName,
            unreadCount: unreadCountOverride,
            last_message: body,
            conversationTimestamp: timestamp,
        });

        const updatedChat = meta.chats.get(jid);
        const existingMediaUrl = existingIdx >= 0 ? (list[existingIdx]?.media_url || null) : null;
        const existingMediaPath = existingIdx >= 0 ? (list[existingIdx]?.media_path || null) : null;
        let mediaFields = {};
        if (mediaUrl) {
            mediaFields.media_url = mediaUrl;
        } else if (existingMediaUrl) {
            mediaFields.media_url = existingMediaUrl;
            if (existingMediaPath) mediaFields.media_path = existingMediaPath;
        } else if (isLive && ['image', 'video', 'audio', 'document', 'sticker'].includes(type)) {
            const downloaded = await downloadAndSaveMedia(meta.sock, logger, rawMsg, rawMsg.key.id);
            if (downloaded) {
                mediaFields = downloaded;
            }
        }

        const formatted = {
            message_id: rawMsg.key.id,
            jid,
            from_me: fromMe,
            sender_phone: senderPhone,
            chat_name: updatedChat?.name || chatPushName || null,
            message_type: type,
            body,
            media_url: mediaFields.media_url || null,
            ...(mediaFields.media_path ? { media_path: mediaFields.media_path } : {}),
            ...(mediaFields.media_base64 ? { media_base64: mediaFields.media_base64, media_ext: mediaFields.media_ext } : {}),
            status: fromMe ? (ACK_STATUS_MAP[rawMsg.status] || 'sent') : 'received',
            timestamp,
        };

        if (existingIdx >= 0) {
            list[existingIdx] = { ...list[existingIdx], ...formatted };
        } else {
            list.push(formatted);
            if (list.length > 500) list.shift();
        }

        return formatted;
    }

    async startSession(sessionId) {
        const meta = this.getOrCreateMeta(sessionId);
        if (meta.sock && (meta.state === 'connected' || meta.state === 'qr_ready' || meta.state === 'connecting')) {
            return this.getStatus(sessionId);
        }

        meta.state = 'connecting';
        const {
            makeWASocket,
            useMultiFileAuthState,
            DisconnectReason,
            fetchLatestBaileysVersion,
        } = await loadBaileys();
        const authDir = this.getSessionAuthDir(sessionId);
        const { state, saveCreds } = await useMultiFileAuthState(authDir);
        const { version } = await fetchLatestBaileysVersion();
        meta.authKeys = state.keys;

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
                meta.pairingCode = null;
                meta.phone = sock.user?.id ? sock.user.id.split(':')[0].split('@')[0] : null;
                meta.name = sock.user?.name || null;

                this.emitEvent(sessionId, 'connection.update', {
                    state: 'connected',
                    phone: meta.phone,
                    name: meta.name,
                });

                // Re-download address-book contacts (names + LID/PN pairs) once per process.
                if (!meta.appStateSynced) {
                    meta.appStateSynced = true;
                    setTimeout(() => {
                        sock.resyncAppState(['critical_unblock_low', 'regular_high', 'regular_low'], true)
                            .catch((err) => console.error(`[resyncAppState][${sessionId}]:`, err.message));
                    }, 5000);
                }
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

        sock.ev.on('lid-mapping.update', (update) => {
            const list = Array.isArray(update) ? update : [update];
            for (const item of list) {
                const phone = extractPhoneFromJid(item?.pn);
                if (item?.lid && phone) {
                    this.recordContact(meta, { id: item.lid, lid: item.lid, phoneNumber: item.pn });
                }
            }
        });

        sock.ev.on('messaging-history.set', ({ chats, contacts, messages, lidPnMappings }) => {
            if (Array.isArray(lidPnMappings)) {
                lidPnMappings.forEach((m) => {
                    if (m?.lid && m?.pn) {
                        this.recordContact(meta, { id: m.lid, lid: m.lid, phoneNumber: m.pn });
                    }
                });
            }
            if (Array.isArray(contacts)) {
                contacts.forEach((c) => this.recordContact(meta, c));
            }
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

        sock.ev.on('contacts.upsert', (contacts) => {
            if (Array.isArray(contacts)) {
                contacts.forEach((c) => this.recordContact(meta, c));
            }
        });

        sock.ev.on('contacts.update', (updates) => {
            if (Array.isArray(updates)) {
                updates.forEach((c) => this.recordContact(meta, c));
            }
        });

        sock.ev.on('chats.upsert', (chats) => {
            chats.forEach((c) => this.upsertChat(meta, c));
            this.emitEvent(sessionId, 'chats.upsert', { chats: Array.from(meta.chats.values()) });
        });

        sock.ev.on('chats.update', (updates) => {
            updates.forEach((c) => this.upsertChat(meta, c));
            this.emitEvent(sessionId, 'chats.upsert', { chats: Array.from(meta.chats.values()) });
        });

        sock.ev.on('messages.upsert', async ({ messages, type }) => {
            const shouldProcessMediaAndChat = type === 'notify' || type === 'append';
            const parsed = [];
            const touchedChats = new Map();
            for (const m of messages) {
                const item = await this.pushMessage(meta, m, { isLive: shouldProcessMediaAndChat });
                if (item) {
                    parsed.push(item);
                    for (const rJid of this.getRelatedJids(meta, item.jid)) {
                        const c = meta.chats.get(rJid);
                        if (c) touchedChats.set(rJid, c);
                    }
                }
            }
            if (parsed.length > 0) {
                this.emitEvent(sessionId, 'messages.upsert', { type, messages: parsed });
            }
            if (shouldProcessMediaAndChat && touchedChats.size > 0) {
                this.emitEvent(sessionId, 'chats.upsert', { chats: Array.from(touchedChats.values()) });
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
            pairing_code: meta.pairingCode,
        };
    }

    async requestPairingCode(sessionId, phoneNumber) {
        const digits = String(phoneNumber || '').replace(/[^0-9]/g, '');
        if (!digits || digits.length < 8) {
            throw new Error('Valid phone number with country code is required');
        }

        const meta = this.getOrCreateMeta(sessionId);
        if (meta.state === 'connected') {
            throw new Error('Session is already connected');
        }

        if (!meta.sock) {
            await this.startSession(sessionId);
        }

        // Wait briefly for the socket to finish connecting to WA servers (indicated by qr_ready or ~2s)
        const deadline = Date.now() + 12000;
        while (Date.now() < deadline) {
            if (meta.state === 'connected') {
                throw new Error('Session is already connected');
            }
            if (meta.sock && (meta.state === 'qr_ready' || meta.qrRaw)) {
                break;
            }
            await new Promise((r) => setTimeout(r, 400));
        }

        if (!meta.sock) {
            throw new Error('Socket is not initialized');
        }

        const code = await meta.sock.requestPairingCode(digits);
        meta.pairingCode = code;

        this.emitEvent(sessionId, 'pairing_code', {
            state: meta.state,
            phone: digits,
            pairing_code: code,
        });

        return {
            session_key: sessionId,
            state: meta.state,
            phone: digits,
            pairing_code: code,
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

    async resolveLidPhone(meta, sessionId, lidJid, allowRemoteQuery = true) {
        if (!lidJid || !lidJid.endsWith('@lid')) return null;
        if (meta.lidToPhone.has(lidJid)) return meta.lidToPhone.get(lidJid);

        const lidUser = lidJid.split('@')[0].split(':')[0];

        const lidMapping = meta.sock?.signalRepository?.lidMapping;
        if (lidMapping && typeof lidMapping.getPNForLID === 'function') {
            try {
                const pnJid = await lidMapping.getPNForLID(lidJid);
                const phone = extractPhoneFromJid(pnJid);
                if (phone) {
                    meta.lidToPhone.set(lidJid, phone);
                    return phone;
                }
            } catch (_) {
                // Ignore
            }
        }

        if (meta.authKeys && typeof meta.authKeys.get === 'function') {
            try {
                const res = await meta.authKeys.get('lid-mapping', [`${lidUser}_reverse`]);
                const pn = res?.[`${lidUser}_reverse`];
                if (typeof pn === 'string' && /^\d+$/.test(pn)) {
                    meta.lidToPhone.set(lidJid, pn);
                    return pn;
                }
            } catch (_) {
                // Ignore
            }
        }

        this.loadLidMappingsFromAuthDir(sessionId, meta);
        if (meta.lidToPhone.has(lidJid)) return meta.lidToPhone.get(lidJid);

        if (allowRemoteQuery && meta.sock && meta.state === 'connected' && typeof meta.sock.onWhatsApp === 'function') {
            try {
                const [info] = await meta.sock.onWhatsApp(lidJid);
                const phone = extractPhoneFromJid(info?.jid);
                if (phone) {
                    meta.lidToPhone.set(lidJid, phone);
                    return phone;
                }
            } catch (_) {
                // Ignore
            }
        }

        return null;
    }

    async getChats(sessionId, knownJids = []) {
        const meta = this.getOrCreateMeta(sessionId);

        for (const jid of knownJids) {
            if (jid && !meta.chats.has(jid)) {
                this.upsertChat(meta, { id: jid });
            }
        }

        let updated = false;
        const unresolvedLids = [];
        for (const chat of meta.chats.values()) {
            if (!chat.phone && chat.jid.endsWith('@lid')) {
                const phone = await this.resolveLidPhone(meta, sessionId, chat.jid, false);
                if (phone) {
                    chat.phone = phone;
                    updated = true;
                } else {
                    unresolvedLids.push(chat.jid);
                }
            }
            if (!chat.name) {
                const contact = meta.contacts.get(chat.jid)
                    || (chat.phone ? meta.contacts.get(`${chat.phone}@s.whatsapp.net`) : null);
                const bestName = contact?.name || contact?.verifiedName || contact?.notify || null;
                if (bestName) {
                    chat.name = bestName;
                    updated = true;
                }
            }
        }

        // Batch-query a small slice of unresolved LIDs via onWhatsApp without timing out
        if (unresolvedLids.length > 0 && meta.sock && meta.state === 'connected' && typeof meta.sock.onWhatsApp === 'function') {
            try {
                const batch = unresolvedLids.slice(0, 25);
                const results = await meta.sock.onWhatsApp(...batch);
                if (Array.isArray(results)) {
                    for (const info of results) {
                        const phone = extractPhoneFromJid(info?.jid);
                        const lid = info?.lid;
                        if (phone && lid) {
                            meta.lidToPhone.set(lid, phone);
                            const chat = meta.chats.get(lid);
                            if (chat) {
                                chat.phone = phone;
                                const contact = meta.contacts.get(`${phone}@s.whatsapp.net`);
                                if (!chat.name && contact) {
                                    chat.name = contact.name || contact.verifiedName || contact.notify || null;
                                }
                                updated = true;
                            }
                        }
                    }
                }
            } catch (_) {
                // Ignore batch lookup error
            }
        }

        if (updated) {
            this.scheduleSaveStore(sessionId, meta);
        }

        return Array.from(meta.chats.values()).sort(
            (a, b) => (b.last_message_at || 0) - (a.last_message_at || 0)
        );
    }

    getRelatedJids(meta, jid) {
        const related = new Set([jid]);
        const phone = this.resolvePhone(meta, jid);
        if (phone) {
            related.add(`${phone}@s.whatsapp.net`);
            for (const [lid, mappedPhone] of meta.lidToPhone.entries()) {
                if (mappedPhone === phone) related.add(lid);
            }
            for (const chat of meta.chats.values()) {
                if (chat.phone === phone) related.add(chat.jid);
            }
        }
        return Array.from(related);
    }

    getMessages(sessionId, jidOrPhone, limit = 50) {
        const meta = this.getOrCreateMeta(sessionId);
        const jid = normalizeJid(jidOrPhone);
        const relatedJids = this.getRelatedJids(meta, jid);

        const byId = new Map();
        for (const rJid of relatedJids) {
            for (const msg of meta.messages.get(rJid) || []) {
                byId.set(msg.message_id, msg);
            }
        }

        const list = Array.from(byId.values()).sort((a, b) => (a.timestamp || 0) - (b.timestamp || 0));
        return list.slice(-Math.max(1, Math.min(500, limit)));
    }

    async sendMessage(sessionId, { to, type = 'text', text = '', mediaUrl = '', caption = '', fileName = '', mimeType = '', ptt = true }) {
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
        } else if (type === 'audio' && mediaUrl) {
            const lower = mediaUrl.toLowerCase();
            let audioMime = mimeType;
            if (!audioMime) {
                if (lower.endsWith('.ogg') || lower.endsWith('.opus')) audioMime = 'audio/ogg; codecs=opus';
                else if (lower.endsWith('.mp3')) audioMime = 'audio/mpeg';
                else if (lower.endsWith('.webm')) audioMime = 'audio/webm';
                else audioMime = 'audio/mp4';
            }
            content = { audio: { url: mediaUrl }, mimetype: audioMime, ptt: ptt !== false };
        } else if (type === 'document' && mediaUrl) {
            content = { document: { url: mediaUrl }, fileName: fileName || 'file.pdf', caption: caption || text };
        } else {
            content = { text: text || '' };
        }

        const sent = await meta.sock.sendMessage(jid, content);
        const formatted = await this.pushMessage(meta, sent, { isLive: true, mediaUrl: mediaUrl || null });
        if (formatted) {
            this.emitEvent(sessionId, 'messages.upsert', { type: 'notify', messages: [formatted] });
            const touchedChats = [];
            for (const rJid of this.getRelatedJids(meta, formatted.jid)) {
                const c = meta.chats.get(rJid);
                if (c) touchedChats.push(c);
            }
            if (touchedChats.length > 0) {
                this.emitEvent(sessionId, 'chats.upsert', { chats: touchedChats });
            }
        }
        return formatted;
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
        const resetChats = [];
        for (const rJid of this.getRelatedJids(meta, jid)) {
            const chat = meta.chats.get(rJid);
            if (chat) {
                chat.unread_count = 0;
                resetChats.push(chat);
            }
        }
        if (resetChats.length > 0) {
            this.scheduleSaveStore(sessionId, meta);
            this.emitEvent(sessionId, 'chats.upsert', { chats: resetChats });
        }
        return { ok: true };
    }

    async createCallLink(sessionId, { to = '', type = 'audio', message = '', send = true } = {}) {
        const meta = this.sessions.get(sessionId);
        if (!meta?.sock || meta.state !== 'connected') {
            throw new Error('Session is not connected');
        }
        const media = type === 'video' ? 'video' : 'audio';

        const token = await meta.sock.createCallLink(media);
        if (!token) {
            throw new Error('WhatsApp did not return a call link token');
        }
        const link = `https://call.whatsapp.com/${media === 'video' ? 'video' : 'voice'}/${token}`;

        let sentMessage = null;
        if (send && to) {
            const text = message ? `${message}\n${link}` : link;
            sentMessage = await this.sendMessage(sessionId, { to, type: 'text', text });
        }

        return {
            session_key: sessionId,
            type: media,
            token,
            link,
            to: to ? normalizeJid(to) : null,
            message: sentMessage,
        };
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
