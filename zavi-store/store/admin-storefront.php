<?php
// ============================================================
//  ZAVI COLLECTION - website (index.php) editor inside the
//  Germanyshop admin "Homepage" panel. Same admin look (sh / st /
//  fc / btn-new classes). Saves to clothing_store_db (zv_content).
// ============================================================
if (defined('ZV_ADMIN_STORE')) return;
define('ZV_ADMIN_STORE', 1);
require_once __DIR__ . '/lib.php';

function zv_store_sections() {
    return array('hero' => 'Hero banner', 'cats' => 'Shop by Category', 'video' => 'Video campaign', 'trending' => 'Trending products',
        'promo2' => 'Promo banners (2)', 'fits' => 'Trending Fits', 'promo3' => 'Promo banners (3)', 'locator' => 'Store locator / Our story', 'newsletter' => 'Newsletter');
}

// Clean incoming JSON against the shape of the defaults (only known keys, strings trimmed/limited)
function zv_store_clean($in, $def, $key = '') {
    if (is_array($def) && $def !== array() && array_keys($def) === range(0, count($def) - 1)) {   // list
        if (!is_array($in)) return $def;
        $out = array();
        $shape = $def[0];
        foreach (array_slice(array_values($in), 0, 24) as $row) {
            if (is_array($shape)) { if (is_array($row)) $out[] = zv_store_clean($row, $shape, $key); }
            else $out[] = mb_substr(trim((string)$row), 0, 300);
        }
        return $out;
    }
    if (is_array($def)) {                                                                             // object
        $out = array();
        foreach ($def as $k => $dv) {
            if (!is_array($in) || !array_key_exists($k, $in)) { $out[$k] = $dv; continue; }
            $out[$k] = zv_store_clean($in[$k], $dv, $k);
        }
        return $out;
    }
    if (is_int($def)) return max(0, (int)$in);
    $max = in_array($key, array('body', 'size_guide', 'cities', 'note', 'text'), true) ? 8000 : 500;
    return mb_substr(trim(str_replace("\r", '', (string)$in)), 0, $max);
}

function zv_admin_store_handle($loggedIn, $role) {
    $act = isset($_POST['zv_store_action']) ? $_POST['zv_store_action'] : (isset($_GET['zv_store_action']) ? $_GET['zv_store_action'] : '');
    if ($act === '') return;
    if ($act === 'newsletter_csv' && $loggedIn && $role === 'admin') {
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="zavi-newsletter.csv"');
        $o = fopen('php://output', 'w'); fputcsv($o, array('email', 'subscribed_at'));
        foreach (zv_db()->query('SELECT email, created_at FROM zv_newsletter ORDER BY id DESC') as $r) fputcsv($o, array($r['email'], $r['created_at']));
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    if (!$loggedIn || $role !== 'admin') { echo json_encode(array('ok' => false, 'msg' => 'Sirf main admin website edit kar sakta hai')); exit; }
    try {
        if ($act === 'save') {
            $in = json_decode(isset($_POST['data']) ? (string)$_POST['data'] : '', true);
            if (!is_array($in)) { echo json_encode(array('ok' => false, 'msg' => 'Data theek nahi')); exit; }
            $def = zv_content_defaults();
            $clean = zv_store_clean($in, $def);
            $known = array_keys(zv_store_sections());
            $clean['sections'] = array_values(array_unique(array_filter(isset($in['sections']) && is_array($in['sections']) ? array_map('strval', $in['sections']) : $def['sections'], function ($s) use ($known) { return in_array($s, $known, true); })));
            foreach ($known as $k) if (!in_array($k, $clean['sections'], true)) $clean['sections'][] = $k;
            $clean['hidden'] = array_values(array_intersect(isset($in['hidden']) && is_array($in['hidden']) ? array_map('strval', $in['hidden']) : array(), $known));
            $clean['payments'] = array_values(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 40); }, isset($in['payments']) && is_array($in['payments']) ? $in['payments'] : array('Cash on Delivery'))));
            if (!in_array($clean['locator']['mode'], array('story', 'locator', 'off'), true)) $clean['locator']['mode'] = 'story';
            if (!in_array($clean['hero']['pos'], array('left', 'center', 'right'), true)) $clean['hero']['pos'] = 'center';
            zv_content_save($clean);
            echo json_encode(array('ok' => true, 'msg' => 'Website save ho gayi - index.php par live')); exit;
        }
        if ($act === 'upload') {
            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $e = isset($_FILES['file']) ? $_FILES['file']['error'] : -1;
                echo json_encode(array('ok' => false, 'msg' => $e === UPLOAD_ERR_INI_SIZE || $e === UPLOAD_ERR_FORM_SIZE ? 'File bohat bari hai (server limit ' . ini_get('upload_max_filesize') . ')' : 'Upload nahi hua')); exit;
            }
            $f = $_FILES['file']; $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $img = array('jpg', 'jpeg', 'png', 'webp', 'gif'); $vid = array('mp4', 'webm');
            if (in_array($ext, $img, true)) {
                if ($f['size'] > 8 * 1048576 || @getimagesize($f['tmp_name']) === false) { echo json_encode(array('ok' => false, 'msg' => 'Sirf image (max 8 MB)')); exit; }
            } elseif (in_array($ext, $vid, true)) {
                $mime = function_exists('finfo_open') ? finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : 'video/' . $ext;
                if ($f['size'] > 80 * 1048576 || strpos((string)$mime, 'video/') !== 0) { echo json_encode(array('ok' => false, 'msg' => 'Sirf MP4/WebM video (max 80 MB)')); exit; }
            } else { echo json_encode(array('ok' => false, 'msg' => 'JPG/PNG/WebP image ya MP4/WebM video chunein')); exit; }
            $dir = ZV_ROOT . '/uploads/store'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $fn = 'zv_' . date('ymd') . '_' . bin2hex(random_bytes(5)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
            if (!@move_uploaded_file($f['tmp_name'], $dir . '/' . $fn)) { echo json_encode(array('ok' => false, 'msg' => 'Upload folder writable nahi (uploads/store)')); exit; }
            echo json_encode(array('ok' => true, 'path' => 'uploads/store/' . $fn)); exit;
        }
    } catch (Exception $e) {
        error_log('ZAVI store admin: ' . $e->getMessage());
        echo json_encode(array('ok' => false, 'msg' => 'Database se connect nahi ho saka - store/config.php check karein')); exit;
    }
    echo json_encode(array('ok' => false, 'msg' => 'Unknown action')); exit;
}

function zv_admin_store_panel() {
    try {
        $C = zv_content(); zv_sync_products();
        $cats = array(); foreach (zv_categories() as $c) $cats[] = array('n' => $c['name'], 's' => $c['slug']);
        $stats = array(
            'products' => (int)zv_db()->query('SELECT COUNT(*) FROM zv_products WHERE active=1')->fetchColumn(),
            'customers' => (int)zv_db()->query('SELECT COUNT(*) FROM zv_customers')->fetchColumn(),
            'orders' => (int)zv_db()->query('SELECT COUNT(*) FROM zv_orders')->fetchColumn(),
            'news' => (int)zv_db()->query('SELECT COUNT(*) FROM zv_newsletter')->fetchColumn(),
        );
    } catch (Exception $e) {
        echo '<div style="background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;border-radius:12px;padding:14px;margin-bottom:24px"><b>ZAVI website database se connect nahi ho saka.</b> File Manager mein store/config.local.php ki details check karein - ya woh file delete karke admin.php dobara kholein, Setup page dobara aayega.</div>';
        return;
    } ?>
<div id="zvStore">
  <div class="sh"><div class="st"><i class="fas fa-store"></i> ZAVI Website (index.php) - Storefront</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn-new" href="index.php" target="_blank" rel="noopener" style="background:var(--sf2);border:1px solid var(--bd);color:var(--tx);text-decoration:none"><i class="fas fa-up-right-from-square"></i> Website dekhein</a>
      <button class="btn-new" type="button" style="background:linear-gradient(135deg,var(--gr),#00b894)" onclick="zvStoreSave()"><i class="fas fa-save"></i> Save Website</button>
    </div>
  </div>
  <div class="zvs-stats">
    <div><b><?= $stats['products'] ?></b><span>Products live</span></div><div><b><?= $stats['orders'] ?></b><span>Website orders</span></div>
    <div><b><?= $stats['customers'] ?></b><span>Customer accounts</span></div><div><b><?= $stats['news'] ?></b><span>Newsletter <a href="admin.php?zv_store_action=newsletter_csv">CSV</a></span></div>
  </div>
  <div style="font-size:12px;color:var(--tx2);margin:6px 0 14px"><i class="fas fa-info-circle"></i> Website ka har hissa yahan se badlein - images upload karein, text likhein, sections ka order/visibility set karein, phir <b>Save Website</b>. Products "New Post" se aate hain.</div>
  <div id="zvsBody"></div>
  <div style="margin:18px 0 34px;display:flex;justify-content:flex-end"><button class="btn-new" type="button" style="background:linear-gradient(135deg,var(--gr),#00b894)" onclick="zvStoreSave()"><i class="fas fa-save"></i> Save Website</button></div>
</div>
<datalist id="zvLinks">
  <option value="?c=new">New Arrivals</option><option value="?c=trending">Trending</option><option value="?c=sale">Sale</option><option value="?c=all">All products</option>
  <option value="?g=women">Women</option><option value="?g=men">Men</option><option value="?g=teens">Teens</option><option value="?g=kids">Kids</option>
  <?php foreach ($cats as $c) echo '<option value="?c=' . zv_h($c['s']) . '">' . zv_h($c['n']) . '</option>'; ?>
  <option value="?page=about">About Us</option><option value="?page=contact">Contact</option><option value="?track=1">Track order</option>
</datalist>
<style>
#zvStore .zvs-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:6px}
#zvStore .zvs-stats div{background:var(--sf);border:1px solid var(--bd);border-radius:12px;padding:12px}
#zvStore .zvs-stats b{display:block;font-size:20px;color:var(--tx)}
#zvStore .zvs-stats span{font-size:11.5px;color:var(--tx2)}
#zvStore .zvs-stats a{color:var(--ac);font-weight:700}
.zvs-card{background:var(--sf);border:1px solid var(--bd);border-radius:12px;margin-bottom:12px;overflow:hidden}
.zvs-card>summary{list-style:none;cursor:pointer;padding:13px 16px;font-weight:800;font-size:13.5px;display:flex;align-items:center;gap:9px;color:var(--tx)}
.zvs-card>summary::-webkit-details-marker{display:none}
.zvs-card>summary i{color:var(--ac);width:18px;text-align:center}
.zvs-card>summary::after{content:"\f078";font-family:"Font Awesome 6 Free";font-weight:900;margin-left:auto;font-size:11px;color:var(--tx2)}
.zvs-card[open]>summary::after{content:"\f077"}
.zvs-in{padding:4px 16px 16px;border-top:1px solid var(--bd)}
.zvs-g{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.zvs-in .fg{margin:10px 0 0}
.zvs-in label{font-size:11px;font-weight:800;color:var(--tx2);text-transform:uppercase;letter-spacing:.3px;display:block;margin-bottom:5px}
.zvs-img{display:flex;gap:10px;align-items:center}
.zvs-img .pv{width:74px;height:56px;border-radius:8px;border:1px solid var(--bd);background:var(--sf2) center/cover no-repeat;flex:none}
.zvs-img .fc{flex:1;min-width:0}
.zvs-up{display:inline-flex;align-items:center;gap:6px;padding:9px 12px;background:var(--ac);color:#fff;border-radius:8px;cursor:pointer;font-weight:700;font-size:12px;white-space:nowrap}
.zvs-up input{display:none}
#zvStore .zvs-in label.zvs-up{color:#fff;text-transform:none;letter-spacing:0;font-size:12px;margin:0}
.zvs-row{border:1px dashed var(--bd);border-radius:10px;padding:10px 12px 12px;margin-top:10px;position:relative}
.zvs-row-t{display:flex;justify-content:space-between;align-items:center;font-size:12px;font-weight:800;color:var(--tx2)}
.zvs-row-t button{border:1px solid var(--bd);background:var(--sf);color:var(--tx);border-radius:7px;padding:4px 8px;cursor:pointer;margin-left:4px;font-size:11px}
.zvs-add{margin-top:10px;border:1px dashed var(--ac);background:transparent;color:var(--ac);border-radius:9px;padding:9px 14px;font-weight:800;cursor:pointer;font-family:inherit}
.zvs-sec{display:flex;align-items:center;gap:10px;padding:9px 10px;border:1px solid var(--bd);border-radius:9px;margin-top:8px;background:var(--sf2)}
.zvs-sec b{flex:1;font-size:13px}
.zvs-sec button{border:1px solid var(--bd);background:var(--sf);color:var(--tx);border-radius:7px;padding:5px 9px;cursor:pointer}
.zvs-sec label{display:flex;align-items:center;gap:6px;font-size:12px;text-transform:none;margin:0;color:var(--tx)}
@media(max-width:700px){.zvs-g{grid-template-columns:1fr}#zvStore .zvs-stats{grid-template-columns:repeat(2,1fr)}}
</style>
<script>
(function(){
  var ST = <?= json_encode($C, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var SECS = <?= json_encode(zv_store_sections()) ?>;
  var CATS = <?= json_encode($cats, JSON_HEX_TAG) ?>;
  var SRC = [['new','New In'],['trending','Trending (tick in post)'],['sale','Sale'],['all','All products'],['g:women','Women'],['g:men','Men'],['g:teens','Teens'],['g:kids','Kids']].concat(CATS.map(function(c){ return ['c:'+c.n, 'Category: '+c.n]; }));
  function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
  function get(path){ return path.split('.').reduce(function(o,k){ return o==null?undefined:o[k]; }, ST); }
  function set(path,v){ var ks=path.split('.'), o=ST; for(var i=0;i<ks.length-1;i++){ if(o[ks[i]]==null) o[ks[i]]={}; o=o[ks[i]]; } o[ks[ks.length-1]]=v; }
  function inp(label,path,o){ o=o||{}; var v=get(path); v=v==null?'':v;
    var ctl = o.area ? '<textarea class="fc" data-p="'+path+'" rows="'+(o.rows||3)+'">'+esc(v)+'</textarea>'
      : o.sel ? '<select class="fc" data-p="'+path+'">'+o.sel.map(function(x){ return '<option value="'+esc(x[0])+'"'+(String(v)===String(x[0])?' selected':'')+'>'+esc(x[1])+'</option>'; }).join('')+'</select>'
      : '<input class="fc" data-p="'+path+'" value="'+esc(v)+'"'+(o.num?' type="number" min="0"':'')+(o.link?' list="zvLinks"':'')+(o.ph?' placeholder="'+esc(o.ph)+'"':'')+'>';
    return '<div class="fg"><label>'+esc(label)+'</label>'+ctl+'</div>'; }
  function media(label,path,vid){ var v=get(path)||'';
    return '<div class="fg"><label>'+esc(label)+'</label><div class="zvs-img">'+(vid?'':'<span class="pv" data-pv="'+path+'" style="background-image:url(\''+esc(v)+'\')"></span>')+
      '<input class="fc" data-p="'+path+'" value="'+esc(v)+'" placeholder="'+(vid?'uploads/store/video.mp4 ya link':'Image upload karein ya link')+'">'+
      '<label class="zvs-up"><i class="fas fa-upload"></i> Upload<input type="file" accept="'+(vid?'video/mp4,video/webm':'image/*')+'" data-up="'+path+'"></label></div></div>'; }
  function list(title,path,fields,blank){ var arr=get(path)||[];
    var h=arr.map(function(row,i){ return '<div class="zvs-row"><div class="zvs-row-t"><span>'+esc(title)+' '+(i+1)+'</span><span>'+
      '<button type="button" data-mv="'+path+'|'+i+'|-1" title="Upar">&#8593;</button><button type="button" data-mv="'+path+'|'+i+'|1" title="Neeche">&#8595;</button><button type="button" data-rm="'+path+'|'+i+'" title="Hatao">&#10005;</button></span></div>'+
      '<div class="zvs-g">'+fields.map(function(f){ var p=path+'.'+i+'.'+f[1]; return f[2]==='img'?media(f[0],p):f[2]==='src'?inp(f[0],p,{sel:SRC}):inp(f[0],p,{link:f[2]==='link'}); }).join('')+'</div></div>'; }).join('');
    return h+'<button type="button" class="zvs-add" data-add="'+path+'" data-blank="'+esc(JSON.stringify(blank))+'"><i class="fas fa-plus"></i> '+esc(title)+' add karein</button>'; }
  function card(icon,title,body,open){ return '<details class="zvs-card"'+(open?' open':'')+'><summary><i class="fas fa-'+icon+'"></i> '+esc(title)+'</summary><div class="zvs-in">'+body+'</div></details>'; }

  function render(){
    var openSet = {}; document.querySelectorAll('#zvsBody details').forEach(function(d,i){ if(d.open) openSet[i]=1; });
    var secRows = ST.sections.map(function(s,i){ return '<div class="zvs-sec"><b>'+esc(SECS[s]||s)+'</b><label><input type="checkbox" data-show="'+s+'"'+(ST.hidden.indexOf(s)<0?' checked':'')+'> Dikhayein</label>'+
      '<button type="button" data-smv="'+i+'|-1">&#8593;</button><button type="button" data-smv="'+i+'|1">&#8595;</button></div>'; }).join('');
    var h = '';
    h += card('heading','Header & category bar',
      '<div class="zvs-g">'+inp('Logo text','logo_text')+inp('Logo chhota text','logo_sub')+'</div>'+media('Logo image (optional - text ki jagah)','logo_img')+
      '<div class="fg"><label>Gender links - mobile top bar + desktop left (WOMEN | MEN | TEENS)</label></div>'+list('Link','topnav',[['Label','label'],['Link','url','link']],{label:'',url:''})+
      '<div class="fg" style="margin-top:16px"><label>Category row - desktop 2nd row + mobile menu (NEW IN | READY TO WEAR ...)</label></div>'+list('Category link','catnav',[['Label','label'],['Link','url','link']],{label:'',url:''}), true);
    h += card('layer-group','Sections - order aur show/hide', secRows);
    h += card('image','Hero banner', media('Desktop image (wide)','hero.img')+media('Mobile image (lambi / portrait)','hero.img_m')+
      '<div class="zvs-g">'+inp('Script heading (e.g. Curated)','hero.script')+inp('Heading','hero.title')+inp('Chhota text','hero.text')+inp('Button text','hero.btn')+inp('Link','hero.url',{link:1})+
      inp('Text position (desktop)','hero.pos',{sel:[['left','Left'],['center','Center'],['right','Right']]})+'</div>');
    h += card('grip','Shop by Category', inp('Heading','cats_title')+list('Category','cats',[['Title','title'],['Link','url','link'],['Image','img','img']],{title:'',img:'',url:''}));
    h += card('video','Video campaign', media('Video (MP4 - muted autoplay)','video.src',true)+media('Poster image (video na ho to yahi dikhegi)','video.poster')+
      '<div class="zvs-g">'+inp('Chhota text','video.kicker')+inp('Bara title','video.title')+inp('Button text','video.btn')+inp('Link','video.url',{link:1})+'</div>');
    h += card('fire','Trending products', inp('Heading','trending_title')+list('Tab','trending_tabs',[['Tab name','label'],['Products','src','src']],{label:'',src:'new'}));
    h += card('table-columns','Promo banners (2 bari images)', list('Banner','promo2',[['Title','title'],['Chhota text','sub'],['Link','url','link'],['Image','img','img']],{title:'',sub:'',img:'',url:''}));
    h += card('shirt','Trending Fits', '<div class="zvs-g">'+inp('Heading','fits_title')+inp('Products','fits_src',{sel:SRC})+'</div>');
    h += card('table-cells','Promo banners (3 images)', list('Banner','promo3',[['Title','title'],['Link','url','link'],['Image','img','img']],{title:'',img:'',url:''}));
    h += card('location-dot','Store locator / Our story', inp('Type','locator.mode',{sel:[['story','Brand story / campaign'],['locator','Store locator'],['off','Band (hide)']]})+media('Image','locator.img')+
      '<div class="zvs-g">'+inp('Title','locator.title')+inp('Link','locator.url',{link:1})+'</div>'+inp('Text','locator.text',{area:1,rows:2}));
    h += card('envelope','Newsletter', inp('Heading','newsletter.title')+inp('Note','newsletter.note',{area:1,rows:2}));
    h += card('address-card','Footer - contact, social, payments',
      '<div class="zvs-g">'+inp('Phone','contact.phone')+inp('Timings','contact.hours')+inp('Email','contact.email')+inp('WhatsApp number','contact.whatsapp')+
      inp('Facebook link','social.facebook')+inp('Instagram link','social.instagram')+inp('YouTube link','social.youtube')+inp('TikTok link','social.tiktok')+'</div>'+
      '<div class="fg"><label>Payment methods (comma se alag)</label><input class="fc" data-pay value="'+esc((ST.payments||[]).join(', '))+'"></div>');
    h += card('truck','Delivery & checkout', '<div class="zvs-g">'+inp('Delivery charges (PKR, 0 = free)','delivery.fee',{num:1})+inp('Free delivery above (PKR, 0 = hamesha)','delivery.free_over',{num:1})+inp('Delivery time','delivery.eta')+'</div>'+
      inp('Cities (checkout list, comma se alag)','cities',{area:1,rows:3})+inp('Size guide (har line: Size | Chest | Length ...)','size_guide',{area:1,rows:6}));
    var pg=''; Object.keys(ST.pages).forEach(function(k){ pg+='<div class="zvs-row"><div class="zvs-row-t"><span>?page='+esc(k)+'</span></div>'+inp('Title','pages.'+k+'.title')+inp('Text','pages.'+k+'.body',{area:1,rows:4})+'</div>'; });
    h += card('file-lines','Pages (About, Delivery, Returns, Privacy ...)', pg);
    var body=document.getElementById('zvsBody'); body.innerHTML=h;
    body.querySelectorAll('details').forEach(function(d,i){ if(openSet[i]) d.open=true; });
  }
  document.addEventListener('input', function(e){
    var t=e.target; if(!t.closest || !t.closest('#zvStore')) return;
    if(t.hasAttribute('data-p')){ var p=t.getAttribute('data-p'); set(p, t.type==='number' ? (parseInt(t.value,10)||0) : t.value); var pv=document.querySelector('[data-pv="'+p+'"]'); if(pv) pv.style.backgroundImage='url("'+t.value.replace(/"/g,'')+'")'; }
    if(t.hasAttribute('data-pay')) ST.payments=t.value.split(',').map(function(x){return x.trim();}).filter(Boolean);
  });
  document.addEventListener('change', function(e){
    var t=e.target; if(!t.closest || !t.closest('#zvStore')) return;
    if(t.tagName==='SELECT' && t.hasAttribute('data-p')) set(t.getAttribute('data-p'), t.value);
    if(t.hasAttribute('data-show')){ var s=t.getAttribute('data-show'); ST.hidden=ST.hidden.filter(function(x){return x!==s;}); if(!t.checked) ST.hidden.push(s); }
    if(t.hasAttribute('data-up') && t.files[0]){
      var path=t.getAttribute('data-up'), fd=new FormData(); fd.append('zv_store_action','upload'); fd.append('file',t.files[0]);
      toast('Upload ho raha hai...');
      fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){
        if(!d.ok){ toast(d.msg||'Upload fail',true); return; }
        set(path,d.path); var i=document.querySelector('#zvStore [data-p="'+path+'"]'); if(i) i.value=d.path;
        var pv=document.querySelector('[data-pv="'+path+'"]'); if(pv) pv.style.backgroundImage='url("'+d.path+'")';
        toast('Upload ho gaya - Save Website dabayein');
      }).catch(function(){ toast('Upload fail',true); });
    }
  });
  document.addEventListener('click', function(e){
    var b=e.target.closest && e.target.closest('#zvStore [data-add],#zvStore [data-rm],#zvStore [data-mv],#zvStore [data-smv]'); if(!b) return;
    if(b.hasAttribute('data-add')){ var arr=get(b.getAttribute('data-add'))||[]; arr.push(JSON.parse(b.getAttribute('data-blank'))); set(b.getAttribute('data-add'),arr); }
    if(b.hasAttribute('data-rm')){ var a=b.getAttribute('data-rm').split('|'); get(a[0]).splice(+a[1],1); }
    if(b.hasAttribute('data-mv')){ var m=b.getAttribute('data-mv').split('|'), L=get(m[0]), i=+m[1], j=i+(+m[2]); if(j>=0&&j<L.length){ var x=L[i]; L[i]=L[j]; L[j]=x; } }
    if(b.hasAttribute('data-smv')){ var q=b.getAttribute('data-smv').split('|'), S=ST.sections, k=+q[0], n=k+(+q[1]); if(n>=0&&n<S.length){ var y=S[k]; S[k]=S[n]; S[n]=y; } }
    render();
  });
  window.zvStoreSave = function(){
    var fd=new FormData(); fd.append('zv_store_action','save'); fd.append('data', JSON.stringify(ST));
    fetch('admin.php',{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(d){ toast(d.msg||(d.ok?'Saved':'Error'), !d.ok); }).catch(function(){ toast('Save fail',true); });
  };
  render();
})();
</script>
<?php }
