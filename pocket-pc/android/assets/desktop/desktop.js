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
  var displayHost = document.getElementById('display');
  var ime = document.getElementById('ime');

  function post(msg) {
    try {
      if (window.PocketBridge && window.PocketBridge.postMessage) window.PocketBridge.postMessage(JSON.stringify(msg));
    } catch (e) { /* host not present */ }
  }

  function fit() {
    if (!display || !remoteSize.w) return;
    var scale = Math.min(window.innerWidth / remoteSize.w, window.innerHeight / remoteSize.h);
    display.scale(scale);
  }
  window.addEventListener('resize', fit);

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

      display.onresize = function (w, h) { remoteSize = { w: w, h: h }; fit(); post({ type: 'resize', width: w, height: h }); };
      client.onstatechange = function (state) {
        var names = ['idle', 'connecting', 'waiting', 'connected', 'disconnecting', 'disconnected'];
        post({ type: 'state', state: names[state] || String(state) });
        if (state === Guacamole.Client.State.CONNECTED) fit();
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

    state: function () { return client ? 'active' : 'idle'; }
  };

  post({ type: 'loaded' });
})();
