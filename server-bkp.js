require('dotenv').config();
const { Client, LocalAuth, MessageMedia } = require('whatsapp-web.js');
const qrcode = require('qrcode-terminal');
const express = require('express');
const bodyParser = require('body-parser');

const API_KEY = process.env.API_KEY || 'change_this_api_key';
const PORT = process.env.PORT || 3000;

const app = express();
app.use(bodyParser.json());

const client = new Client({
  authStrategy: new LocalAuth({ clientId: "whatsapp-session" }),
  puppeteer: {
    headless: true,
    args: ['--no-sandbox', '--disable-setuid-sandbox']
  }
});

client.on('qr', (qr) => {
  console.log('🔗 Scan this QR with your WhatsApp (one-time):');
  qrcode.generate(qr, { small: true });
});

client.on('ready', () => {
  console.log('✅ WhatsApp client ready');
});

client.on('auth_failure', msg => {
  console.error('Auth failure:', msg);
});

client.initialize();

function chatIdFromPhone(phone) {
  let n = (phone || '').replace(/\D/g, '');
  return `${n}@c.us`;
}

// --- Status route ---
app.get('/status', (req, res) => {
  res.json({ ready: client.info && client.info.me ? true : false, me: client.info?.me || null });
});

// --- Send single message (text or image) ---
app.post('/send', async (req, res) => {
  const token = req.headers['x-api-key'] || req.query.api_key;
  if (token !== API_KEY) return res.status(401).json({ error: 'unauthorized' });

  const { to, type, text, image, message } = req.body;
  if (!to) return res.status(400).json({ error: 'to required' });

  try {
    const chatId = chatIdFromPhone(to);
    let sent;

    if (type === 'image' && image?.url) {
      // --- Send image ---
      const media = await MessageMedia.fromUrl(image.url);
      sent = await client.sendMessage(chatId, media, { caption: image.caption || '' });
    } else if (type === 'text' && text?.body) {
      // --- Send text (preferred structure) ---
      sent = await client.sendMessage(chatId, text.body);
    } else if (message) {
      // --- Legacy fallback ---
      sent = await client.sendMessage(chatId, message);
    } else {
      return res.status(400).json({ error: 'invalid payload: need message or image/text' });
    }

    return res.json({ status: 'sent', id: sent.id?._serialized || null });
  } catch (err) {
    console.error('send error', err);
    return res.status(500).json({ error: err.message || String(err) });
  }
});

// --- Send batch sequentially ---
app.post('/send-batch', async (req, res) => {
  const token = req.headers['x-api-key'] || req.query.api_key;
  if (token !== API_KEY) return res.status(401).json({ error: 'unauthorized' });

  const { messages, delayMs = 3000 } = req.body;
  if (!Array.isArray(messages)) return res.status(400).json({ error: 'messages must be array' });

  const results = [];
  for (const m of messages) {
    try {
      const chatId = chatIdFromPhone(m.to);
      let sent;

      if (m.type === 'image' && m.image?.url) {
        const media = await MessageMedia.fromUrl(m.image.url);
        sent = await client.sendMessage(chatId, media, { caption: m.image.caption || '' });
      } else if (m.type === 'text' && m.text?.body) {
        sent = await client.sendMessage(chatId, m.text.body);
      } else if (m.message) {
        sent = await client.sendMessage(chatId, m.message);
      } else {
        throw new Error('invalid payload');
      }

      results.push({ to: m.to, status: 'sent', id: sent.id?._serialized || null });
    } catch (err) {
      results.push({ to: m.to, status: 'error', error: err.message || String(err) });
    }
    await new Promise(r => setTimeout(r, delayMs));
  }
  return res.json({ results });
});

app.listen(PORT, () => {
  console.log(`📡 WhatsApp bridge listening on http://localhost:${PORT}`);
});
