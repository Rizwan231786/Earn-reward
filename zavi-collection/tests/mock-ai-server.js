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
// ---- Claude tool-use agent (admin side panel). Behaves like Claude: photos -> content -> answer.
const seen = []; // thinking signatures this mock produced, to verify history is sent back unchanged
function agent(j, req, res) {
  const msgs = j.messages, last = msgs[msgs.length - 1];
  const think = (n) => { const sig = 'sig-' + seen.length + '-' + n; seen.push(sig); return { type: 'thinking', thinking: '', signature: sig }; };
  // every earlier assistant turn must still contain the exact thinking block we produced
  const history = msgs.filter(m => m.role === 'assistant').map(m => (m.content.find(b => b.type === 'thinking') || {}).signature);
  const appendOnly = history.every(sig => seen.includes(sig));
  const reply = (content, stop) => { fs.appendFileSync(LOG, JSON.stringify({ t: Date.now(), url: '/agent', model: j.model, tools: j.tools.length, turns: msgs.length, appendOnly, stop, imagesInLastResult: imagesIn(last) }) + '\n');
    res.writeHead(200, { 'content-type': 'application/json' }); res.end(JSON.stringify({ id: 'msg_a', type: 'message', role: 'assistant', model: j.model, stop_reason: stop, content, usage: { input_tokens: 1, output_tokens: 1 } })); };
  const imagesIn = (m) => m.role === 'user' ? m.content.filter(b => b.type === 'tool_result').reduce((n, b) => n + (b.content || []).filter(c => c.type === 'image').length, 0) : 0;
  const tu = (name, input) => ({ type: 'tool_use', id: 'toolu_' + Date.now() + Math.random().toString(16).slice(2, 6), name, input });
  const textOf = (m) => (m.content || []).filter(b => b.type === 'text').map(b => b.text).join(' ');
  if (last.role === 'user' && last.content.some(b => b.type === 'text')) {
    const t = textOf(last), pid = +((t.match(/product:(\d+)/) || [])[1] || 0);
    if (/complete/i.test(t) && pid) return reply([think('a'), { type: 'text', text: 'Main photos dekh raha hoon.' }, tu('get_product_photos', { product_id: pid })], 'tool_use');
    if (/pending orders/i.test(t)) return reply([think('o'), tu('list_orders', { status: 'pending' })], 'tool_use');
    return reply([think('t'), { type: 'text', text: 'Ji, batayein kya karna hai?' }], 'end_turn');
  }
  const results = last.content.filter(b => b.type === 'tool_result');
  const prev = msgs[msgs.length - 2].content.filter(b => b.type === 'tool_use').map(b => b.name);
  if (prev.includes('get_product_photos')) {
    const pid = JSON.parse(results[0].content[0].text).product_id, n = imagesIn(last);
    return reply([think('w'), tu('write_product_content', { product_id: pid, saw_photos: n > 0, content: { title: 'Ignored Title', short_description: 'Embroidered lawn suit with a printed dupatta (' + n + ' photos seen).',
      description: 'Tonal embroidery on the neckline.\n\nOnly Rs. 3,999 today.', highlights: ['Embroidered neckline', 'Printed dupatta'], occasion: 'Eid', seo_title: 'Embroidered Lawn Suit', suggested_sizes: ['S', 'M'] } })], 'tool_use');
  }
  if (prev.includes('write_product_content')) return reply([think('d'), { type: 'text', text: '**Ho gaya.** Description, highlights aur SEO bhar diye.\n- Price kya rakhni hai?\n- Sizes aur stock?' }], 'end_turn');
  if (prev.includes('list_orders')) { const o = JSON.parse(results[0].content[0].text).orders; return reply([think('l'), { type: 'text', text: o.length + ' pending orders hain.' }], 'end_turn'); }
  return reply([think('x'), { type: 'text', text: 'OK' }], 'end_turn');
}
http.createServer((req, res) => {
  let body = '';
  req.on('data', c => body += c);
  req.on('end', () => {
    let j = {}; try { j = JSON.parse(body || '{}'); } catch (e) {}
    const isAnthropic = req.url.startsWith('/v1/messages');
    if (isAnthropic && Array.isArray(j.tools) && j.tools.length) return agent(j, req, res);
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
