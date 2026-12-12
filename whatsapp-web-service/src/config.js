require('dotenv').config();

module.exports = {
    port: parseInt(process.env.PORT || '3001', 10),
    apiSecret: process.env.API_SECRET || '',
    laravelWebhookUrl: process.env.LARAVEL_WEBHOOK_URL || '',
    sessionsDir: process.env.SESSIONS_DIR || './sessions',
    corsOrigin: process.env.CORS_ORIGIN || '*',
};
