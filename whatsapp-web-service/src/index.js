if (!globalThis.crypto) {
    globalThis.crypto = require('crypto').webcrypto;
}

const http = require('http');
const express = require('express');
const cors = require('cors');
const { Server } = require('socket.io');
const config = require('./config');
const SessionManager = require('./sessionManager');
const createRouter = require('./routes');

const app = express();
app.use(cors({ origin: config.corsOrigin }));
app.use(express.json({ limit: '10mb' }));

const server = http.createServer(app);
const io = new Server(server, {
    cors: { origin: config.corsOrigin, methods: ['GET', 'POST'] },
});

io.on('connection', (socket) => {
    socket.on('join_session', (sessionId) => {
        if (sessionId) socket.join(`session:${sessionId}`);
    });
});

const sessionManager = new SessionManager(io);

app.get('/health', (_req, res) => res.json({ status: 'ok' }));
app.use('/', createRouter(sessionManager));

server.listen(config.port, () => {
    console.log(`Mazoum WhatsApp Web Service listening on port ${config.port}`);
});
