/*
 * Pocket PC remote desktop view. Renders the real Windows desktop streamed by guacd through the Pocket PC
 * WebSocket tunnel, using Apache Guacamole's official client library. The host app (Flutter WebView) drives it
 * through window.PocketDesktop and receives events through the PocketBridge JavaScript channel.
 */
(function () {
  'use strict';

  var KEYSYM = {
    BackSpace: 0xFF08, Tab: 0xFF09, Return: 0xFF0D, Escape: 0xFF1B, Delete: 0xFFFF, Home: 0xFF50, End: 0xFF57,
    Left: 0xFF51, Up: 0xFF52, Right: 0xFF53, Down: 0xFF54, Page_Up: 0xFF55, Page_Down: 0xFF56,
    Shift_L: 0xFFE1, Control_L: 0xFFE3, Alt_L: 0xFFE9, Super_L: 0xFFEB,
    F1: 0xFFBE, F2: 0xFFBF, F3: 0xFFC0, F4: 0xFFC1, F5: 0xFFC2, F11: 0xFFC8, F12: 0xFFC9, Print: 0xFF61
  };

  var client = null, tunnel = null, display = null, mouse = null, touch = null, keyboard = null;
  var inputMode = 'touchpad';
  var remoteSize = { w: 0, h: 0 };
  // Remote pixels per CSS pixel of this screen (1 = biggest text, devicePixelRatio = sharpest), and the stream
  // mode's resolution cap. The remote desktop always takes the exact shape of the phone screen.
  var scale = 1.5, maxW = 1920, maxH = 1080, resizeTimer = null;
  var displayHost = document.getElementById('display');
  var ime = document.getElementById('ime');

  function post(msg) {
    try {
      if (window.PocketBridge && window.PocketBridge.postMessage) window.PocketBridge.postMessage(JSON.stringify(msg));
    } catch (e) { /* host not present */ }
  }

  function fit() {
    if (!display || !remoteSize.w) return;
    display.scale(Math.min(window.innerWidth / remoteSize.w, window.innerHeight / remoteSize.h));
  }

  /** Remote size for the current screen: its exact aspect ratio, `scale` px per CSS px, within the mode cap. */
  function targetSize() {
    var w = window.innerWidth * scale, h = window.innerHeight * scale;
    var capW = w >= h ? maxW : maxH, capH = w >= h ? maxH : maxW;
    var k = Math.min(1, capW / w, capH / h);
    return { w: Math.max(320, Math.floor(w * k / 2) * 2), h: Math.max(240, Math.floor(h * k / 2) * 2) };
  }

  /** Ask Windows to resize its desktop to fill this screen exactly (rotation, split screen, keyboard, text size). */
  function syncSize() {
    if (!client) return;
    var t = targetSize();
    if (Math.abs(t.w - remoteSize.w) > 2 || Math.abs(t.h - remoteSize.h) > 2) client.sendSize(t.w, t.h);
  }

  window.addEventListener('resize', function () {
    fit();
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(syncSize, 350);
  });

  // Android/Chrome only allow sound after a user gesture: resume the shared AudioContext on the first touch.
  function unlockAudio() {
    try {
      var ctx = Guacamole.AudioContextFactory.getAudioContext();
      if (ctx && ctx.state === 'suspended') ctx.resume();
    } catch (e) { /* no Web Audio */ }
  }
  ['touchstart', 'pointerdown', 'keydown'].forEach(function (t) { document.addEventListener(t, unlockAudio, true); });

  function sendMouse(e) {
    if (!client) return;
    client.getDisplay().showCursor(inputMode !== 'touch');
    client.sendMouseState(e.state, true);
  }

  function attachPointer() {
    var el = display.getElement();
    if (touch) { touch.offEach && touch.offEach(['mousedown', 'mousemove', 'mouseup'], sendMouse); touch = null; }
    // Desktop mouse (emulators, Chromebooks, Bluetooth mice)
    if (!mouse) {
      mouse = new Guacamole.Mouse(el);
      mouse.onEach(['mousedown', 'mousemove', 'mouseup'], sendMouse);
    }
    // Finger input: touchpad (drag = move pointer, tap = click, 2-finger tap = right click, 2-finger drag = scroll)
    // or direct touch (tap where you want to click).
    touch = inputMode === 'touch' ? new Guacamole.Mouse.Touchscreen(el) : new Guacamole.Mouse.Touchpad(el);
    touch.onEach(['mousedown', 'mousemove', 'mouseup'], sendMouse);
  }

  function keysymForChar(ch) {
    var code = ch.codePointAt(0);
    if (ch === '\n') return KEYSYM.Return;
    if (code >= 0x20 && code <= 0xFF) return code;
    return 0x01000000 | code;
  }

  function tapKey(keysym) {
    if (!client) return;
    client.sendKeyEvent(1, keysym);
    client.sendKeyEvent(0, keysym);
  }

  // Android soft keyboards mostly emit `input` events (keyCode 229), not usable keydown events.
  ime.addEventListener('beforeinput', function (e) {
    if (e.inputType === 'deleteContentBackward') { tapKey(KEYSYM.BackSpace); e.preventDefault(); }
    else if (e.inputType === 'insertLineBreak') { tapKey(KEYSYM.Return); e.preventDefault(); }
  });
  ime.addEventListener('input', function () {
    var text = ime.value;
    ime.value = '';
    for (var ch of text) tapKey(keysymForChar(ch));
  });

  function disconnect() {
    if (keyboard) { keyboard.onkeydown = keyboard.onkeyup = null; keyboard.reset(); }
    if (client) { try { client.disconnect(); } catch (e) { /* ignore */ } }
    client = null; tunnel = null; mouse = null; touch = null;
    displayHost.replaceChildren();
  }

  window.PocketDesktop = {
    /** Connect with a one-time token from POST /api/v1/desktop/token. */
    connect: function (opts) {
      disconnect();
      tunnel = new Guacamole.WebSocketTunnel(opts.wsUrl);
      client = new Guacamole.Client(tunnel);
      display = client.getDisplay();
      displayHost.appendChild(display.getElement());
      remoteSize = { w: opts.width, h: opts.height };
      inputMode = opts.inputMode || inputMode;
      if (opts.scale) scale = opts.scale;
      if (opts.maxWidth) { maxW = opts.maxWidth; maxH = opts.maxHeight; }

      display.onresize = function (w, h) { remoteSize = { w: w, h: h }; fit(); post({ type: 'resize', width: w, height: h }); };
      client.onstatechange = function (state) {
        var names = ['idle', 'connecting', 'waiting', 'connected', 'disconnecting', 'disconnected'];
        post({ type: 'state', state: names[state] || String(state) });
        if (state === Guacamole.Client.State.CONNECTED) { fit(); syncSize(); }
      };
      client.onerror = function (status) { post({ type: 'error', code: status.code, message: status.message || '' }); };
      tunnel.onerror = function (status) { post({ type: 'tunnel_error', code: status.code, message: status.message || '' }); };
      client.onclipboard = function (stream, mimetype) {
        if (!/^text\//.test(mimetype)) return;
        var reader = new Guacamole.StringReader(stream), data = '';
        reader.ontext = function (t) { data += t; };
        reader.onend = function () { post({ type: 'clipboard', text: data }); };
      };
      client.onname = function (name) { post({ type: 'name', name: name }); };
      client.onaudio = function (stream, mimetype) {
        var player = Guacamole.AudioPlayer.getInstance(stream, mimetype);
        post({ type: 'audio', mimetype: mimetype, supported: !!player });
        return player;
      };

      attachPointer();
      if (!keyboard) keyboard = new Guacamole.Keyboard(document);
      keyboard.onkeydown = function (keysym) { if (client) client.sendKeyEvent(1, keysym); return true; };
      keyboard.onkeyup = function (keysym) { if (client) client.sendKeyEvent(0, keysym); };

      client.connect('token=' + encodeURIComponent(opts.token));
    },

    disconnect: disconnect,

    setInputMode: function (mode) { inputMode = mode === 'touch' ? 'touch' : 'touchpad'; if (client) attachPointer(); },

    /** Show/hide the Android soft keyboard. */
    showKeyboard: function (show) { if (show) { ime.focus(); } else { ime.blur(); } },

    /** Press a chord, e.g. ['Control_L','Alt_L','Delete'] or ['Super_L']. */
    sendKeys: function (names) {
      if (!client) return;
      var syms = names.map(function (n) { return KEYSYM[n] || keysymForChar(n); });
      syms.forEach(function (s) { client.sendKeyEvent(1, s); });
      syms.slice().reverse().forEach(function (s) { client.sendKeyEvent(0, s); });
    },

    typeText: function (text) { for (var ch of text) tapKey(keysymForChar(ch)); },

    /** Put text on the remote (Windows) clipboard. */
    setClipboard: function (text) {
      if (!client) return;
      var writer = new Guacamole.StringWriter(client.createClipboardStream('text/plain'));
      writer.sendText(text);
      writer.sendEnd();
    },

    /** Ask Windows to resize its desktop (e.g. after rotation). */
    resize: function (width, height) { if (client) client.sendSize(width, height); },

    /** Text size: remote pixels per screen point (1 = largest text, higher = more desktop space). */
    setScale: function (s) { scale = s; syncSize(); },

    /** For tests and diagnostics. */
    metrics: function () { var t = targetSize(); return { remote: remoteSize, target: t, scale: scale }; },

    state: function () { return client ? 'active' : 'idle'; }
  };

  post({ type: 'loaded' });
})();
