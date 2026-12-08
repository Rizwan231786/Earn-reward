// Local stand-in for the Groq API, for tests only.  node tests/mock-ai.js 8097
// Start PHP with  ZV_GROQ_URL=http://127.0.0.1:8097/groq  so admin.php "AI Fill" talks to this.
// Every request is appended to tests/.mock-ai-log.json (model, number of photos, prompt start).
const http = require('http'), fs = require('fs'), path = require('path');
const LOG = path.join(__dirname, '.mock-ai-log.json');
const port = +(process.argv[2] || 8097);
const answer = {
  enhanced_title: 'Ivory Embroidered Lawn 3 Piece Suit',
  description: 'An ivory lawn three-piece suit with delicate embroidery at the neckline. Priced at Rs. 4,999 for a limited time.',
  detail: 'The shirt features fine embroidery around the neckline and a straight silhouette.\nIt is paired with a soft dupatta and matching trouser.\nA calm, easy choice for daytime events.',
  specs: [{ emoji: '', key: 'Pieces', value: '3 Piece' }, { emoji: '', key: 'Work / Print', value: 'Neckline embroidery' }, { emoji: '', key: 'Fit', value: '' }, { emoji: '', key: 'Price', value: 'Rs 4999' }],
  features: [{ emoji: '', text: 'Embroidered neckline' }, { emoji: '', text: 'Straight cut shirt' }, { emoji: '', text: '' }],
  benefits: [{ emoji: '', title: 'Easy to style', desc: 'Works for day events' }],
  category: '', subcategory: '3 Piece', gender: 'women', fabric: 'Lawn', design: 'Straight shirt with dupatta and trouser',
  embroidery: 'Neckline embroidery', care: 'Gentle hand wash', colors_seen: ['Ivory', 'Gold'], suggested_sizes: ['S', 'M', 'L'],
  meta_title: 'Ivory Embroidered Lawn 3 Piece Suit | ZAVI', meta_description: 'Ivory lawn three-piece suit with neckline embroidery, a straight shirt, soft dupatta and matching trouser. Cash on delivery across Pakistan.',
  keywords: ['lawn suit', '3 piece', 'embroidered'], tags: ['lawn', '3 piece'], needs_confirmation: ['Please confirm the dupatta fabric.'], legal_type: 'ecommerce',
};
http.createServer((req, res) => {
  let body = '';
  req.on('data', c => { body += c; });
  req.on('end', () => {
    let j = {}; try { j = JSON.parse(body); } catch (e) {}
    const msg = (j.messages && j.messages[0]) || {};
    const parts = Array.isArray(msg.content) ? msg.content : [{ type: 'text', text: msg.content || '' }];
    const entry = { url: req.url, model: j.model, images: parts.filter(p => p.type === 'image_url').length, prompt: String((parts.find(p => p.type === 'text') || {}).text || '').slice(0, 400) };
    let log = []; try { log = JSON.parse(fs.readFileSync(LOG)); } catch (e) {}
    log.push(entry); fs.writeFileSync(LOG, JSON.stringify(log, null, 1));
    res.writeHead(200, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({ choices: [{ message: { content: JSON.stringify(answer) } }] }));
  });
}).listen(port, '127.0.0.1', () => console.log('mock AI on ' + port));
