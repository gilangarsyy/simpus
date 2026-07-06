const WebSocket = require('ws');

const PORT = 8081;

// Buat server WebSocket
const wss = new WebSocket.Server({ port: PORT });

console.log(`🚀 WebSocket server running on ws://localhost:${PORT}`);

// Simpan semua client
wss.on('connection', (ws) => {
    console.log('🟢 Client connected');

    ws.on('message', (message) => {
        console.log('📩 Received:', message.toString());

        // Broadcast ke SEMUA client
        wss.clients.forEach((client) => {
            if (client.readyState === WebSocket.OPEN) {
                client.send(message.toString());
            }
        });
    });

    ws.on('close', () => {
        console.log('🔴 Client disconnected');
    });
});
