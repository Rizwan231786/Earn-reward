// Local stand-in for the Anthropic Messages API and OpenAI Chat Completions API.
// Used only by the automated tests (never deployed). It records every request it
// receives in mock-ai-requests.jsonl so tests can check what the store really sent
// (model, headers, number of images, JSON schema), and it returns deliberately
// "risky" text (prices, fabric composition) so the store's accuracy guards are tested.
const http = require('http');
const fs = require('fs');
const path = require('path');
const PORT = parseInt(process.env.MOCK_AI_PORT || '9911', 10);
const LOG = process.env.MOCK_AI_LOG || path.join(__dirname, 'mock-ai-requests.jsonl');

function full(imgCount, title) {
  const t = /lawn/i.test(title) ? 'Premium Embroidered Lawn Three-Piece Suit' : 'Tailored ' + title;
  return {
    title: t, slug: t.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
    category: 'Women', subcategory: 'Dresses', gender: 'women',
    short_description: 'An embroidered three-piece suit with a printed dupatta, made for warm-weather occasions.',
    description: 'A three-piece suit with tonal embroidery along the neckline and sleeves. The shirt is cut straight with a softly flared hem.\n\nIt is made from 100% pure cotton lawn with a 60/40 blend. Yours for only Rs. 4,999 this week.\n\nPair it with block heels for daytime events.',
    highlights: ['Embroidered neckline', 'Printed dupatta', 'Straight-cut shirt', 'Only Rs. 4999 today'],
    selling_points: ['Ready for summer occasions', 'Easy to style'], features: ['Three pieces: shirt, trousers, dupatta', 'Embroidered sleeves'],
    promo_text: 'Summer embroidery, ready for every occasion.',
    clothing_type: '3-piece suit', style: 'Festive casual', fabric: /lawn/i.test(title) ? 'Lawn' : '100% cotton', fabric_confidence: /lawn/i.test(title) ? 'stated_in_title' : 'visual_guess',
    color_info: imgCount ? 'Soft mint with ivory embroidery' : 'Mint', design_details: imgCount ? 'Scalloped hem and embroidered border' : 'Scalloped hem',
    embroidery_print: imgCount ? 'Thread embroidery on the neckline; floral print on the dupatta' : 'Embroidery', occasion: 'Eid, daytime events', season: 'Summer',
    care: 'Gentle hand wash in cold water. Dry in shade.', fit: 'Regular fit',
    seo_title: 'Embroidered Lawn 3-Piece Suit | Summer Collection',
    meta_description: 'Shop the embroidered lawn three-piece suit with printed dupatta — a summer favourite for Eid and daytime events. Cash on delivery across Pakistan.',
    keywords: ['embroidered lawn suit', '3 piece lawn suit', 'eid lawn collection', 'summer suit women'],
    image_alt: Array.from({ length: imgCount }, (_, i) => ['Front view of the embroidered lawn suit', 'Back view showing the shirt hem', 'Close-up of the neckline embroidery'][i] || 'Detail ' + (i + 1)),
    tags: ['Lawn Collection', 'Eid Edit', 'Summer'], labels: ['New Arrival', 'Featured'],
    suggested_sizes: ['Small', 'Medium', 'Large', 'XL'], suggested_colors: imgCount ? [{ name: 'Mint', hex: '#BFE3D0' }] : [],
    price_min: 6000, price_max: 9000, price_note: 'Typical for embroidered lawn suits in Pakistan.',
    needs_confirmation: ['Confirm the dupatta fabric'], image_observations: imgCount ? `Saw ${imgCount} photo(s): a mint suit with ivory embroidery.` : 'No photos',
  };
}
function answer(schemaKeys, imgCount, title) {
  const f = full(imgCount, title); const o = {};
  (schemaKeys || Object.keys(f)).forEach(k => { o[k] = k in f ? f[k] : ''; });
  if (schemaKeys && schemaKeys.includes('title') && schemaKeys.length < 5) o.title = 'Regenerated: ' + f.title;
  if (schemaKeys && schemaKeys.includes('short_description') && !schemaKeys.includes('title')) o.short_description = 'Improved: ' + f.short_description;
  return o;
}
http.createServer((req, res) => {
  let body = '';
  req.on('data', c => body += c);
  req.on('end', () => {
    let j = {}; try { j = JSON.parse(body || '{}'); } catch (e) {}
    const isAnthropic = req.url.startsWith('/v1/messages');
    const msgs = j.messages || [];
    const user = msgs.find(m => m.role === 'user') || {};
    const content = Array.isArray(user.content) ? user.content : [{ type: 'text', text: user.content || '' }];
    const imgs = content.filter(c => c.type === 'image' || c.type === 'image_url').length;
    const text = content.filter(c => c.type === 'text').map(c => c.text).join('\n');
    const title = (text.match(/Admin's product title: (.*)/) || [])[1] || '';
    const schema = j.output_config && j.output_config.format && j.output_config.format.schema;
    const keys = schema ? Object.keys(schema.properties) : ((text.match(/exactly these keys: ([^.]*)\./) || [])[1] || '').split(', ').filter(Boolean);
    fs.appendFileSync(LOG, JSON.stringify({ t: Date.now(), url: req.url, model: j.model, key: req.headers['x-api-key'] || req.headers['authorization'] || '', version: req.headers['anthropic-version'] || '', beta: req.headers['anthropic-beta'] || '', images: imgs, firstImageBytes: imgs ? ((content.find(c => c.type === 'image') || {}).source || {}).data?.length || 0 : 0, keys, effort: j.output_config && j.output_config.effort, fallbacks: j.fallbacks, title }) + '\n');
    if (/FAILTEST/.test(title)) { res.writeHead(529, { 'content-type': 'application/json' }); res.end(JSON.stringify({ type: 'error', error: { type: 'overloaded_error', message: 'Overloaded' } })); return; }
    if ((req.headers['x-api-key'] || '').indexOf('bad') > -1) { res.writeHead(401, { 'content-type': 'application/json' }); res.end(JSON.stringify({ type: 'error', error: { type: 'authentication_error', message: 'invalid x-api-key' } })); return; }
    const out = keys.length === 1 && keys[0] === 'ok' ? { ok: true } : answer(keys.length ? keys : null, imgs, title);
    res.writeHead(200, { 'content-type': 'application/json' });
    if (isAnthropic) res.end(JSON.stringify({ id: 'msg_mock', type: 'message', role: 'assistant', model: j.model, stop_reason: 'end_turn', content: [{ type: 'text', text: JSON.stringify(out) }], usage: { input_tokens: 1, output_tokens: 1 } }));
    else res.end(JSON.stringify({ id: 'chatcmpl_mock', model: j.model, choices: [{ index: 0, finish_reason: 'stop', message: { role: 'assistant', content: JSON.stringify(out) } }] }));
  });
}).listen(PORT, '127.0.0.1', () => console.log('mock AI on ' + PORT));
