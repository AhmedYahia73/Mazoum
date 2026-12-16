const path = require('path');
const fs = require('fs');
const config = require('./config');

// Baileys v7 is ESM-only; load it lazily from CommonJS modules.
let baileysPromise = null;
function loadBaileys() {
    if (!baileysPromise) {
        baileysPromise = import('baileys').then((mod) => ({
            makeWASocket: mod.default?.default || mod.default || mod.makeWASocket,
            useMultiFileAuthState: mod.useMultiFileAuthState,
            DisconnectReason: mod.DisconnectReason,
            fetchLatestBaileysVersion: mod.fetchLatestBaileysVersion,
            downloadMediaMessage: mod.downloadMediaMessage,
        }));
    }
    return baileysPromise;
}

const MIME_EXT_MAP = {
    'image/jpeg': 'jpg',
    'image/jpg': 'jpg',
    'image/png': 'png',
    'image/webp': 'webp',
    'image/gif': 'gif',
    'video/mp4': 'mp4',
    'video/3gpp': '3gp',
    'audio/ogg': 'ogg',
    'audio/ogg; codecs=opus': 'ogg',
    'audio/mpeg': 'mp3',
    'audio/mp4': 'm4a',
    'application/pdf': 'pdf',
};

const ACK_STATUS_MAP = {
    0: 'failed',
    1: 'pending',
    2: 'sent',
    3: 'delivered',
    4: 'read',
    5: 'read',
};

function unwrapMessageContent(msg) {
    let m = msg?.message;
    if (!m) return null;
    if (m.ephemeralMessage?.message) m = m.ephemeralMessage.message;
    if (m.viewOnceMessage?.message) m = m.viewOnceMessage.message;
    if (m.viewOnceMessageV2?.message) m = m.viewOnceMessageV2.message;
    if (m.documentWithCaptionMessage?.message) m = m.documentWithCaptionMessage.message;
    return m;
}

function parseVcardPhone(vcard) {
    if (!vcard || typeof vcard !== 'string') return '';
    const waidMatch = vcard.match(/waid=([0-9]+)/i);
    if (waidMatch) return waidMatch[1];
    const telMatch = vcard.match(/TEL[^:]*:([^\r\n]+)/i);
    if (telMatch) return telMatch[1].trim();
    return '';
}

function formatContactEntry(c) {
    const name = (c?.displayName || '').trim();
    const phone = parseVcardPhone(c?.vcard);
    if (name && phone) return `${name} (${phone})`;
    return name || phone || '[contact]';
}

function getMediaInfo(msg) {
    const m = unwrapMessageContent(msg);
    if (!m) return null;
    const node = m.imageMessage || m.videoMessage || m.audioMessage || m.documentMessage || m.stickerMessage;
    if (!node) return null;
    const mime = (node.mimetype || '').split(';')[0].trim().toLowerCase();
    let ext = MIME_EXT_MAP[node.mimetype?.toLowerCase()] || MIME_EXT_MAP[mime] || null;
    if (!ext && node.fileName && node.fileName.includes('.')) {
        ext = node.fileName.split('.').pop().replace(/[^a-zA-Z0-9]/g, '').toLowerCase();
    }
    if (!ext && mime.includes('/')) {
        ext = mime.split('/')[1].replace(/[^a-zA-Z0-9]/g, '');
    }
    return { ext: ext || 'bin' };
}

function extractPhoneFromJid(jid) {
    if (!jid || typeof jid !== 'string') return null;
    if (jid.endsWith('@s.whatsapp.net') || jid.endsWith('@c.us')) {
        const user = jid.split('@')[0].split(':')[0];
        const digits = user.replace(/[^0-9]/g, '');
        return digits || null;
    }
    return null;
}

function normalizeJid(input) {
    if (!input) return '';
    if (input.includes('@')) return input;
    const digits = String(input).replace(/[^0-9]/g, '');
    return digits ? `${digits}@s.whatsapp.net` : '';
}

function extractMessageText(msg) {
    const m = unwrapMessageContent(msg);
    if (!m) return { type: 'unknown', body: '' };
    if (m.conversation) return { type: 'text', body: m.conversation };
    if (m.extendedTextMessage?.text) return { type: 'text', body: m.extendedTextMessage.text };
    if (m.imageMessage) return { type: 'image', body: m.imageMessage.caption || '[image]' };
    if (m.videoMessage) return { type: 'video', body: m.videoMessage.caption || '[video]' };
    if (m.documentMessage) return { type: 'document', body: m.documentMessage.fileName || '[document]' };
    if (m.audioMessage) return { type: 'audio', body: '[audio]' };
    if (m.stickerMessage) return { type: 'sticker', body: '[sticker]' };
    if (m.contactMessage) return { type: 'contact', body: formatContactEntry(m.contactMessage) };
    if (m.contactsArrayMessage) {
        const list = (m.contactsArrayMessage.contacts || []).map(formatContactEntry).filter(Boolean);
        return { type: 'contacts', body: list.join(' | ') || '[contacts]' };
    }
    if (m.locationMessage || m.liveLocationMessage) {
        const loc = m.locationMessage || m.liveLocationMessage;
        const lat = loc.degreesLatitude;
        const lng = loc.degreesLongitude;
        const label = loc.name || loc.address || '';
        const url = (lat !== undefined && lng !== undefined) ? `https://maps.google.com/?q=${lat},${lng}` : '';
        return { type: 'location', body: [label, url].filter(Boolean).join(' - ') || '[location]' };
    }
    if (m.buttonsResponseMessage) return { type: 'button', body: m.buttonsResponseMessage.selectedDisplayText || '' };
    if (m.listResponseMessage) return { type: 'interactive', body: m.listResponseMessage.title || '' };
    return { type: Object.keys(m)[0] || 'unknown', body: '' };
}

async function downloadAndSaveMedia(sock, logger, rawMsg, messageId) {
    const info = getMediaInfo(rawMsg);
    if (!info) return null;
    try {
        const { downloadMediaMessage } = await loadBaileys();
        const buffer = await downloadMediaMessage(
            rawMsg,
            'buffer',
            {},
            { logger, reuploadRequest: sock?.updateMediaMessage }
        );
        if (!buffer || !Buffer.isBuffer(buffer)) return null;

        const safeId = String(messageId || Date.now()).replace(/[^a-zA-Z0-9_-]/g, '');
        const fileName = `wa_${safeId}.${info.ext}`;
        const relativePath = `uploads/wa_web/${fileName}`;
        const laravelPublicDir = path.resolve(__dirname, '../../public');

        if (fs.existsSync(laravelPublicDir)) {
            const targetDir = path.join(laravelPublicDir, 'uploads', 'wa_web');
            if (!fs.existsSync(targetDir)) {
                fs.mkdirSync(targetDir, { recursive: true });
            }
            fs.writeFileSync(path.join(targetDir, fileName), buffer);
            let mediaUrl = null;
            if (config.laravelWebhookUrl && config.laravelWebhookUrl.startsWith('http')) {
                try {
                    mediaUrl = `${new URL(config.laravelWebhookUrl).origin}/${relativePath}`;
                } catch (_) {}
            }
            return { media_path: relativePath, media_url: mediaUrl };
        }

        if (buffer.length <= 10 * 1024 * 1024) {
            return { media_base64: buffer.toString('base64'), media_ext: info.ext };
        }
    } catch (err) {
        console.error(`[Media download error][${messageId}]:`, err.message);
    }
    return null;
}

module.exports = {
    loadBaileys,
    ACK_STATUS_MAP,
    getMediaInfo,
    extractPhoneFromJid,
    normalizeJid,
    extractMessageText,
    downloadAndSaveMedia,
};
