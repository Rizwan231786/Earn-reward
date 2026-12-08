<?php
// ============================================================
//  ZAVI COLLECTION - clothing fields for the Germanyshop admin.
//  admin.php keeps its original New Post / Edit Post screens; this
//  file only adds the "Clothing Details" section (same look:
//  form-section / fg / fc classes), saves those fields with the
//  post, and helps the existing "AI Fill" button use the photos.
// ============================================================
if (defined('ZV_ADMIN_CLOTH')) return;
define('ZV_ADMIN_CLOTH', 1);

function zv_admin_sizes_default() { return array('XS', 'S', 'M', 'L', 'XL', 'XXL', 'Free Size', 'Unstitched'); }

// Save the clothing fields from $_POST into a post array (createPost / editPost)
function zv_admin_cloth_from_post(array &$p) {
    if (!isset($_POST['zv_cloth'])) return;
    $t = function ($k, $max = 255) { return isset($_POST[$k]) ? mb_substr(trim(strip_tags((string)$_POST[$k])), 0, $max) : ''; };
    $g = strtolower($t('gender', 10));
    $p['gender'] = in_array($g, array('women', 'men', 'teens', 'kids', 'unisex'), true) ? $g : '';
    $p['fabric'] = $t('fabric', 160);
    $p['design'] = $t('design');
    $p['embroidery'] = $t('embroidery');
    $p['care'] = $t('care');
    $p['colors'] = $t('colors', 500);
    $p['sku'] = $t('sku', 80);
    $p['tags'] = $t('tags', 500);
    $p['is_new'] = isset($_POST['is_new']) && $_POST['is_new'] === '1';
    $p['is_trending'] = isset($_POST['is_trending']) && $_POST['is_trending'] === '1';
    $sizes = json_decode(isset($_POST['sizes']) ? (string)$_POST['sizes'] : '[]', true);
    $clean = array();
    if (is_array($sizes)) foreach ($sizes as $s) { $s = mb_substr(trim(strip_tags((string)$s)), 0, 30); if ($s !== '' && !in_array($s, $clean, true)) $clean[] = $s; }
    $p['sizes'] = array_slice($clean, 0, 20);
    $ss = json_decode(isset($_POST['size_stock']) ? (string)$_POST['size_stock'] : '{}', true);
    $st = array();
    if (is_array($ss)) foreach ($ss as $k => $v) { if (in_array((string)$k, $p['sizes'], true) && $v !== '' && $v !== null && is_numeric($v)) $st[(string)$k] = max(0, (int)$v); }
    $p['size_stock'] = (object)$st;
    $stock = isset($_POST['stock']) ? trim((string)$_POST['stock']) : '';
    $p['stock'] = ($stock !== '' && is_numeric($stock)) ? max(0, (int)$stock) : '';
}

// ---------------------------------------------------------------- AI helpers (used by admin.php "AI Fill")
// AI endpoint URLs can be pointed at a local mock for testing with env ZV_GROQ_URL / ZV_GEMINI_URL / ZV_CLAUDE_URL.
function zv_ai_url($which, $default) { $e = getenv('ZV_' . strtoupper($which) . '_URL'); return $e ? $e : $default; }

// Photos sent by the browser (already resized): max 3 data URLs, jpeg/png/webp, max ~2 MB each
function zv_admin_ai_images() {
    $list = json_decode(isset($_POST['images']) ? (string)$_POST['images'] : '[]', true);
    $out = array();
    if (!is_array($list)) return $out;
    foreach (array_slice($list, 0, 3) as $u) {
        if (!is_string($u) || strlen($u) > 2800000) continue;
        if (!preg_match('~^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$~', $u, $m)) continue;
        $bin = base64_decode($m[2], true);
        if ($bin === false || @getimagesizefromstring($bin) === false) continue;
        $out[] = array('mime' => $m[1], 'b64' => $m[2], 'url' => $u);
    }
    return $out;
}

function zv_admin_ai_prompt($title, $roman, $desc, $nImages) {
    $set = function_exists('gsLoadSettings') ? gsLoadSettings() : array();
    $cats = isset($set['categories']) && is_array($set['categories']) ? array_values(array_filter(array_map('strval', $set['categories']))) : array();
    $info = '';
    if ($title !== '') $info .= "Title: " . $title . "\n";
    if ($roman !== '') $info .= "Owner notes (Roman Urdu or English): " . $roman . "\n";
    if ($desc !== '')  $info .= "Existing description: " . $desc . "\n";
    $photo = $nImages > 0 ? $nImages . " product photo(s) are attached. Look at them carefully and describe only what is clearly visible."
                          : "No photos are available - rely only on the title and notes.";
    return "You write product listings for ZAVI COLLECTION, a clothing brand in Pakistan.\n" . $info . $photo . "\n"
        . "Store categories (copy one exactly, or leave \"\"): " . json_encode($cats) . "\n\n"
        . "STRICT RULES:\n"
        . "- Describe only what the title/notes state or what is clearly visible in the photos. Never invent facts.\n"
        . "- fabric: fill ONLY if the title or owner notes name the fabric. If the photos only suggest a fabric, leave it \"\" and add a note to needs_confirmation.\n"
        . "- Never write prices, discounts, stock, available sizes, delivery promises, brand authenticity or country of origin anywhere.\n"
        . "- colors_seen: colour names clearly visible in the photos (suggestions only). suggested_sizes: usual sizes for this garment type (suggestions only, e.g. [\"S\",\"M\",\"L\",\"XL\"] or [\"Unstitched\"]).\n"
        . "- Polished, simple British English. No emojis. No hype words such as best, luxury, premium quality, 100%.\n"
        . "- If something is unknown, leave it \"\" (or leave the spec out) and add a short note to needs_confirmation.\n\n"
        . "Return ONLY this JSON (no markdown):\n"
        . '{"enhanced_title":"max 80 chars; keep the fabric and piece count the owner gave","description":"1-2 sentences",'
        . '"detail":"2-3 short paragraphs separated by \\n","specs":[{"emoji":"","key":"Pieces","value":""},{"emoji":"","key":"Design","value":""},{"emoji":"","key":"Work / Print","value":""},{"emoji":"","key":"Fit","value":""},{"emoji":"","key":"Occasion","value":""}],'
        . '"features":[{"emoji":"","text":""},{"emoji":"","text":""},{"emoji":"","text":""},{"emoji":"","text":""}],'
        . '"benefits":[{"emoji":"","title":"","desc":""},{"emoji":"","title":"","desc":""},{"emoji":"","title":"","desc":""}],'
        . '"category":"","subcategory":"","gender":"women|men|teens|kids|unisex or empty","fabric":"","design":"","embroidery":"","care":"",'
        . '"colors_seen":[],"suggested_sizes":[],"meta_title":"max 60 chars","meta_description":"140-160 chars","keywords":[],"tags":[],'
        . '"needs_confirmation":[],"legal_type":"ecommerce"}';
}

// Safety net on the AI answer: drop empty rows, remove price/discount talk, keep fabric only if the owner named it.
function zv_admin_ai_clean(array $d, $ownerText) {
    $priceRe = '~[^.!?\n]*(?:\b(?:rs|pkr|rupees?)\.?\s*\d[\d,]*|\d[\d,]*\s*(?:rs|pkr|rupees?)\b|\d+\s*%\s*off)[^.!?\n]*[.!?]?~i';
    foreach (array('enhanced_title', 'description', 'detail', 'meta_title', 'meta_description', 'design', 'embroidery') as $k) {
        if (isset($d[$k]) && is_string($d[$k])) $d[$k] = trim(preg_replace('/[ \t]{2,}/', ' ', preg_replace($priceRe, '', $d[$k])));
    }
    if (!empty($d['specs']) && is_array($d['specs'])) $d['specs'] = array_values(array_filter($d['specs'], function ($s) { return is_array($s) && trim((string)(isset($s['value']) ? $s['value'] : '')) !== '' && !preg_match('~\b(price|rs|pkr|stock|size)\b~i', (string)(isset($s['key']) ? $s['key'] : '')); }));
    if (!empty($d['features']) && is_array($d['features'])) $d['features'] = array_values(array_filter($d['features'], function ($f) { return is_array($f) && trim((string)(isset($f['text']) ? $f['text'] : '')) !== ''; }));
    if (!empty($d['benefits']) && is_array($d['benefits'])) $d['benefits'] = array_values(array_filter($d['benefits'], function ($b) { return is_array($b) && trim((string)(isset($b['title']) ? $b['title'] : '')) !== ''; }));
    $nc = isset($d['needs_confirmation']) && is_array($d['needs_confirmation']) ? $d['needs_confirmation'] : array();
    $fab = trim(isset($d['fabric']) ? (string)$d['fabric'] : '');
    if ($fab !== '') {
        $named = false;
        foreach (preg_split('/[\s,\/&-]+/', strtolower($fab)) as $w) if (strlen($w) >= 4 && stripos($ownerText, $w) !== false) $named = true;
        if (!$named) { $nc[] = 'Fabric looks like "' . $fab . '" - please confirm and type it in the Fabric field.'; $d['fabric'] = ''; }
    }
    $d['needs_confirmation'] = array_values(array_unique(array_filter(array_map('strval', $nc))));
    $d['legal_type'] = 'ecommerce';
    return $d;
}

// "Clothing Details" section - $x is the form prefix: 'p' (New Post) or 'e' (Edit Post)
function zv_admin_cloth_section($x) {
    $x = $x === 'e' ? 'e' : 'p'; ?>
    <!-- Clothing details (ZAVI) -->
    <div class="form-section zv-cloth" id="<?= $x ?>ClothSec">
      <div class="form-section-title"><i class="fas fa-shirt"></i> Clothing Details <span style="font-size:11px;font-weight:500;color:var(--tx2);text-transform:none">(website par dikhega)</span></div>
      <div class="fr2">
        <div class="fg"><label>For / Collection</label>
          <select class="fc" id="<?= $x ?>Gender"><option value="">- Select -</option><option value="women">Women</option><option value="men">Men</option><option value="teens">Teens</option><option value="kids">Kids</option><option value="unisex">Unisex</option></select></div>
        <div class="fg"><label>Fabric / Material</label><input type="text" class="fc" id="<?= $x ?>Fabric" list="zvFabricList" placeholder="e.g. Lawn, Khaddar, Cotton"></div>
      </div>
      <div class="fr2">
        <div class="fg"><label>Design / Style</label><input type="text" class="fc" id="<?= $x ?>Design" placeholder="e.g. Straight kurta, 3 piece"></div>
        <div class="fg"><label>Embroidery / Print</label><input type="text" class="fc" id="<?= $x ?>Embroidery" placeholder="e.g. Neckline embroidery, digital print"></div>
      </div>
      <div class="fg"><label>Colours available <span style="font-weight:400;text-transform:none;font-size:11px;color:var(--tx2)">(comma se alag - jo aap ke paas hain)</span></label>
        <input type="text" class="fc" id="<?= $x ?>Colors" placeholder="e.g. Black, Maroon, Sea Green"></div>
      <div class="fg"><label>Sizes available <span style="font-weight:400;text-transform:none;font-size:11px;color:var(--tx2)">(click karein)</span></label>
        <div class="zv-sizes" id="<?= $x ?>SizeChips"></div>
        <input type="text" class="fc zv-size-add" id="<?= $x ?>SizeAdd" placeholder="Aur size add karein (e.g. 28) aur Enter dabayein" style="margin-top:8px">
      </div>
      <div class="fg" id="<?= $x ?>SizeStockWrap" style="display:none"><label>Stock per size <span style="font-weight:400;text-transform:none;font-size:11px;color:var(--tx2)">(khali = limit nahi; 0 = sold out)</span></label>
        <div class="zv-sstock" id="<?= $x ?>SizeStock"></div></div>
      <div class="fr2">
        <div class="fg"><label>Total Stock <span style="font-weight:400;text-transform:none;font-size:11px;color:var(--tx2)">(sizes na hon to)</span></label><input type="number" min="0" class="fc" id="<?= $x ?>Stock" placeholder="khali = limit nahi"></div>
        <div class="fg"><label>SKU</label><input type="text" class="fc" id="<?= $x ?>Sku" placeholder="e.g. ZV-KT-101" style="font-family:monospace"></div>
      </div>
      <div class="fr2">
        <div class="fg"><label>Care</label><input type="text" class="fc" id="<?= $x ?>Care" placeholder="e.g. Gentle hand wash, iron on reverse"></div>
        <div class="fg"><label>Tags</label><input type="text" class="fc" id="<?= $x ?>Tags" placeholder="e.g. lawn, summer, 3 piece"></div>
      </div>
      <div class="zv-flags">
        <label><input type="checkbox" id="<?= $x ?>IsNew"> <b>NEW IN</b> label</label>
        <label><input type="checkbox" id="<?= $x ?>IsTrending"> <b>Trending</b> (homepage par)</label>
      </div>
      <div class="zv-ai-sug" id="<?= $x ?>AiSug" style="display:none"></div>
    </div>
<?php }

// CSS + JS (printed once, before </body>)
function zv_admin_cloth_assets() {
    $sizes = json_encode(zv_admin_sizes_default()); ?>
<datalist id="zvFabricList"><?php foreach (array('Lawn', 'Cambric', 'Cotton', 'Cotton Silk', 'Khaddar', 'Karandi', 'Linen', 'Marina', 'Viscose', 'Chiffon', 'Organza', 'Net', 'Raw Silk', 'Silk', 'Velvet', 'Jacquard', 'Crepe', 'Georgette', 'Wool', 'Denim', 'Jersey', 'Fleece') as $f) echo '<option value="' . $f . '">'; ?></datalist>
<style>
.zv-sizes{display:flex;flex-wrap:wrap;gap:6px}
.zv-sizes button{border:1.5px solid var(--bd);background:var(--sf);color:var(--tx);border-radius:8px;padding:7px 13px;font-weight:700;font-size:12.5px;cursor:pointer;font-family:inherit}
.zv-sizes button.on{border-color:var(--ac);background:var(--ac);color:#fff}
.zv-sstock{display:grid;grid-template-columns:repeat(auto-fill,minmax(92px,1fr));gap:8px}
.zv-sstock label{display:flex;flex-direction:column;gap:3px;font-size:11px;font-weight:800;color:var(--tx2)}
.zv-flags{display:flex;gap:18px;flex-wrap:wrap;margin-top:4px;font-size:13px}
.zv-flags label{display:flex;align-items:center;gap:7px;cursor:pointer}
.zv-flags input{width:17px;height:17px}
.zv-ai-sug{margin-top:12px;padding:12px;border-radius:10px;background:#fff7ed;border:1px solid #fed7aa;font-size:12.5px;color:#7c2d12}
.zv-ai-sug b{display:block;margin-bottom:6px}
.zv-ai-sug .zv-chip{display:inline-block;margin:3px 4px 3px 0;padding:4px 10px;border-radius:14px;border:1px solid #fdba74;background:#fff;cursor:pointer;font-size:12px;color:#7c2d12;font-family:inherit}
.zv-ai-sug ul{margin:6px 0 0 18px}
</style>
<script>
(function(){
  var DEF_SIZES = <?= $sizes ?>;
  function $(id){ return document.getElementById(id); }
  function sel(x){ var out=[]; var w=$(x+'SizeChips'); if(!w) return out; w.querySelectorAll('button.on').forEach(function(b){ out.push(b.getAttribute('data-s')); }); return out; }
  function drawStock(x, vals){
    var wrap=$(x+'SizeStockWrap'), box=$(x+'SizeStock'); if(!box) return;
    var old={}; box.querySelectorAll('input').forEach(function(i){ old[i.getAttribute('data-s')]=i.value; });
    vals = vals || old; var s=sel(x);
    box.innerHTML = s.map(function(z){ var v = vals[z]!==undefined && vals[z]!==null ? vals[z] : ''; return '<label>'+z.replace(/[<&]/g,'')+'<input type="number" min="0" class="fc" data-s="'+z.replace(/"/g,'&quot;')+'" value="'+String(v).replace(/"/g,'')+'" placeholder="-"></label>'; }).join('');
    wrap.style.display = s.length ? '' : 'none';
  }
  function chips(x, chosen){
    var w=$(x+'SizeChips'); if(!w) return;
    var all = DEF_SIZES.slice(); (chosen||[]).forEach(function(s){ if(all.indexOf(s)<0) all.push(s); });
    w.innerHTML = all.map(function(s){ return '<button type="button" data-s="'+s.replace(/"/g,'&quot;')+'"'+((chosen||[]).indexOf(s)>=0?' class="on"':'')+'>'+s.replace(/[<&]/g,'')+'</button>'; }).join('');
  }
  function bind(x){
    var w=$(x+'SizeChips'); if(!w || w._zv) return; w._zv=1;
    w.addEventListener('click', function(e){ var b=e.target.closest('button'); if(!b) return; b.classList.toggle('on'); drawStock(x); });
    var add=$(x+'SizeAdd');
    if(add) add.addEventListener('keydown', function(e){
      if(e.key!=='Enter') return; e.preventDefault();
      var v=add.value.trim().slice(0,30); if(!v) return;
      var s=sel(x); if(s.indexOf(v)<0) s.push(v);
      chips(x, s); drawStock(x); add.value='';
    });
  }
  window.zvClothFill = function(x, p){
    p = p || {}; bind(x);
    var set=function(id,v){ var e=$(x+id); if(e) e.value = (v===undefined||v===null) ? '' : v; };
    set('Gender', p.gender||''); set('Fabric', p.fabric); set('Design', p.design); set('Embroidery', p.embroidery);
    set('Colors', Array.isArray(p.colors) ? p.colors.map(function(c){ return c.name||c; }).join(', ') : p.colors);
    set('Stock', p.stock); set('Sku', p.sku); set('Care', p.care); set('Tags', Array.isArray(p.tags)?p.tags.join(', '):p.tags);
    if($(x+'IsNew')) $(x+'IsNew').checked = !!p.is_new;
    if($(x+'IsTrending')) $(x+'IsTrending').checked = !!p.is_trending;
    chips(x, Array.isArray(p.sizes) ? p.sizes : []);
    drawStock(x, p.size_stock || {});
    var sug=$(x+'AiSug'); if(sug){ sug.style.display='none'; sug.innerHTML=''; }
  };
  window.zvClothCollect = function(x, fd){
    var v=function(id){ var e=$(x+id); return e ? e.value.trim() : ''; };
    var ss={}; var box=$(x+'SizeStock'); if(box) box.querySelectorAll('input').forEach(function(i){ if(i.value!=='') ss[i.getAttribute('data-s')]=i.value; });
    fd.append('zv_cloth','1');
    fd.append('gender',v('Gender')); fd.append('fabric',v('Fabric')); fd.append('design',v('Design')); fd.append('embroidery',v('Embroidery'));
    fd.append('colors',v('Colors')); fd.append('sizes',JSON.stringify(sel(x))); fd.append('size_stock',JSON.stringify(ss));
    fd.append('stock',v('Stock')); fd.append('sku',v('Sku')); fd.append('care',v('Care')); fd.append('tags',v('Tags'));
    fd.append('is_new', $(x+'IsNew') && $(x+'IsNew').checked ? '1':'0'); fd.append('is_trending', $(x+'IsTrending') && $(x+'IsTrending').checked ? '1':'0');
  };

  // Photos for the AI: first 3 chosen product images, resized in the browser (no upload yet)
  window.zvAiImages = async function(inputId){
    var files=[], out=[];
    // New Post keeps chosen/edited photos in the admin's selF list (after the image editor)
    try { if (inputId==='pImgs' && typeof selF!=='undefined' && selF) files = selF.filter(Boolean); } catch(e){}
    if(!files.length){ var inp=$(inputId); if(inp && inp.files) files=Array.prototype.slice.call(inp.files); }
    files = files.slice(0, 3);
    for (var i=0;i<files.length;i++){
      if(files[i].type && !/^image\//.test(files[i].type)) continue;
      try {
        var url=URL.createObjectURL(files[i]);
        var img=await new Promise(function(ok,bad){ var im=new Image(); im.onload=function(){ ok(im); }; im.onerror=bad; im.src=url; });
        var k=Math.min(1, 1024/Math.max(img.naturalWidth,img.naturalHeight)), c=document.createElement('canvas');
        c.width=Math.round(img.naturalWidth*k); c.height=Math.round(img.naturalHeight*k);
        c.getContext('2d').drawImage(img,0,0,c.width,c.height); URL.revokeObjectURL(url);
        out.push(c.toDataURL('image/jpeg',0.82));
      } catch(e){}
    }
    return out;
  };

  // Fill clothing fields from the AI answer. Sizes/colours/price/stock are NOT filled -
  // they are shown as suggestions the admin can click (admin must confirm them).
  window.zvClothApplyAI = function(x, d){
    if(!d) return;
    var esc=function(s){ return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); };
    var put=function(id,v){ var e=$(x+id); if(e && v && !e.value.trim()) e.value=String(v).slice(0,255); };
    if(d.gender && $(x+'Gender') && !$(x+'Gender').value){ var g=String(d.gender).toLowerCase(); if(['women','men','teens','kids','unisex'].indexOf(g)>=0) $(x+'Gender').value=g; }
    put('Fabric', d.fabric); put('Design', d.design); put('Embroidery', d.embroidery); put('Care', d.care);
    if(d.tags) put('Tags', Array.isArray(d.tags)?d.tags.join(', '):d.tags);
    var cat=$(x+'Category');
    if(cat && d.category && !cat.value){ for(var i=0;i<cat.options.length;i++){ if(cat.options[i].value && cat.options[i].value.toLowerCase()===String(d.category).toLowerCase()){ cat.value=cat.options[i].value; break; } } }
    var sub=$(x+'Subcat'); if(sub && d.subcategory && !sub.value.trim()) sub.value=String(d.subcategory).slice(0,80);
    var mt=$(x+'MetaTitle'), md=$(x+'MetaDesc'), kw=$(x+'Keywords');
    if(mt && d.meta_title && !mt.value.trim()){ mt.value=String(d.meta_title).slice(0,70); mt.dispatchEvent(new Event('input')); }
    if(md && d.meta_description && !md.value.trim()){ md.value=String(d.meta_description).slice(0,170); md.dispatchEvent(new Event('input')); }
    if(kw && d.keywords && !kw.value.trim()) kw.value=Array.isArray(d.keywords)?d.keywords.join(', '):String(d.keywords);
    var sug=$(x+'AiSug'); if(!sug) return;
    var h='';
    var cs=Array.isArray(d.colors_seen)?d.colors_seen:[], sz=Array.isArray(d.suggested_sizes)?d.suggested_sizes:[];
    if(cs.length) h+='<div><b>AI ko photo mein ye rang nazar aaye (aap ke paas jo hain wahi chunein):</b>'+cs.map(function(c){ return '<button type="button" class="zv-chip" data-c="'+esc(c)+'">+ '+esc(c)+'</button>'; }).join('')+'</div>';
    if(sz.length) h+='<div style="margin-top:8px"><b>Size suggestions (confirm karein):</b>'+sz.map(function(s){ return '<button type="button" class="zv-chip" data-z="'+esc(s)+'">+ '+esc(s)+'</button>'; }).join('')+'</div>';
    var nc=Array.isArray(d.needs_confirmation)?d.needs_confirmation:[];
    if(nc.length) h+='<div style="margin-top:8px"><b>Aap confirm karein:</b><ul>'+nc.slice(0,6).map(function(n){ return '<li>'+esc(n)+'</li>'; }).join('')+'</ul></div>';
    if(d._images_used===false) h+='<div style="margin-top:8px">Note: photos AI ko nahi bheji ja sakin, is liye sirf title se likha gaya. Fabric/design khud check karein.</div>';
    h+='<div style="margin-top:8px">Price, stock, sizes aur colours AI nahi bharta - ye aap khud likhein.</div>';
    sug.innerHTML=h; sug.style.display='';
    sug.onclick=function(e){
      var c=e.target.closest('[data-c]'), z=e.target.closest('[data-z]');
      if(c){ var f=$(x+'Colors'), list=f.value.split(',').map(function(s){return s.trim();}).filter(Boolean); if(list.indexOf(c.getAttribute('data-c'))<0) list.push(c.getAttribute('data-c')); f.value=list.join(', '); c.remove(); }
      if(z){ var s=sel(x); if(s.indexOf(z.getAttribute('data-z'))<0) s.push(z.getAttribute('data-z')); chips(x,s); drawStock(x); z.remove(); }
    };
  };
  document.addEventListener('DOMContentLoaded', function(){ if($('pSizeChips')) zvClothFill('p', {}); bind('e'); });
})();
</script>
<?php }
