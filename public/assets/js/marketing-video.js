/* Vídeo sem apresentador: desenha as cenas num canvas, mistura a narração e grava no próprio navegador
   (sem ffmpeg no servidor). MP4 quando o navegador grava MP4; senão, WebM. */
(function () {
  'use strict';
  var box = document.querySelector('[data-video]');
  if (!box) return;
  var canvas = box.querySelector('canvas'), ctx = canvas.getContext('2d');
  var scenes = JSON.parse(box.getAttribute('data-scenes')), urls = JSON.parse(box.getAttribute('data-images'));
  var narration = box.getAttribute('data-narration'), brand = box.getAttribute('data-brand');
  var statusEl = box.querySelector('[data-video-status]'), format = box.querySelector('[data-video-format]');
  var playBtn = box.querySelector('[data-video-play]'), recBtn = box.querySelector('[data-video-record]');
  var COLORS = [['#0b2a4a', '#0f766e'], ['#1e1b4b', '#1d4ed8'], ['#083344', '#0e7490'], ['#312e81', '#7e22ce']];
  var FADE = 0.45, assets = null, audioCtx = null;

  function say(t) { statusEl.textContent = t; }

  function loadImage(url) {
    return new Promise(function (ok, fail) {
      var i = new Image();
      i.onload = function () { ok(i); };
      i.onerror = function () { fail(new Error('Não foi possível carregar uma das fotos.')); };
      i.src = url;
    });
  }

  function loadVoice(index) {
    return fetch(narration.replace('SCENE', index), { method: 'POST', headers: { 'X-CSRF-TOKEN': box.getAttribute('data-token'), Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) {
        if (r.ok) return r.arrayBuffer();
        return r.json().catch(function () { return {}; }).then(function (j) { throw new Error(j.message || 'Falha ao gerar a narração.'); });
      })
      .then(function (b) { return audioCtx.decodeAudioData(b); });
  }

  // Carrega fotos e vozes uma vez. Falha aparece na tela: nunca sai um vídeo mudo sem aviso.
  function prepare() {
    if (assets) return Promise.resolve(assets);
    say('Preparando fotos e narração…');
    return Promise.all(urls.map(loadImage)).then(function (images) {
      var voices = [], chain = Promise.resolve();
      scenes.forEach(function (s, i) {
        chain = chain.then(function () { return narration && s.narracao ? loadVoice(i) : null; }).then(function (v) { voices.push(v); });
      });
      return chain.then(function () {
        var t = 0;
        var times = scenes.map(function (s, i) {
          var d = Math.max(s.segundos, voices[i] ? voices[i].duration + 0.6 : 0), start = t;
          t += d;
          return { start: start, duration: d };
        });
        return (assets = { images: images, voices: voices, times: times, total: t });
      });
    });
  }

  function wrap(text, max) {
    var lines = [], line = '';
    text.split(' ').forEach(function (w) {
      var next = line ? line + ' ' + w : w;
      if (line && ctx.measureText(next).width > max) { lines.push(line); line = w; } else line = next;
    });
    lines.push(line);
    return lines;
  }

  function draw(a, t) {
    var W = canvas.width, H = canvas.height, unit = Math.min(W, H), i = 0;
    while (i < scenes.length - 1 && t >= a.times[i].start + a.times[i].duration) i++;
    var local = Math.max(0, t - a.times[i].start), p = Math.min(1, local / a.times[i].duration);
    var c = COLORS[i % COLORS.length], g = ctx.createLinearGradient(0, 0, W * (0.6 + 0.4 * p), H);
    g.addColorStop(0, c[0]); g.addColorStop(1, c[1]);
    ctx.globalAlpha = 1; ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    if (a.images.length) {
      var img = a.images[i % a.images.length], k = Math.max(W / img.width, H / img.height) * (1 + 0.08 * p);
      ctx.drawImage(img, (W - img.width * k) / 2, (H - img.height * k) / 2, img.width * k, img.height * k);
      ctx.fillStyle = 'rgba(5,12,24,0.58)'; ctx.fillRect(0, 0, W, H);
    } else {
      ctx.fillStyle = 'rgba(255,255,255,0.07)';
      for (var n = 0; n < 3; n++) { ctx.beginPath(); ctx.arc(W * (0.15 + 0.35 * n + 0.05 * p), H * (0.2 + 0.3 * n - 0.04 * p), unit * (0.22 + 0.07 * n), 0, 7); ctx.fill(); }
    }

    // Texto: reduz a fonte até caber na área segura (fora dos botões do Reels/TikTok).
    var size = unit * 0.095, lines;
    do {
      ctx.font = '700 ' + size + 'px Inter, Arial, sans-serif';
      lines = wrap(scenes[i].texto, W * 0.8);
      if (lines.length * size * 1.22 <= H * 0.5 && lines.every(function (l) { return ctx.measureText(l).width <= W * 0.86; })) break;
      size *= 0.92;
    } while (size > 24);
    var enter = Math.min(1, local / FADE), last = i === scenes.length - 1;
    ctx.globalAlpha = Math.min(enter, last ? 1 : Math.max(0, Math.min(1, (a.times[i].duration - local) / 0.25)));
    ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    var y = H / 2 - ((lines.length - 1) * size * 1.22) / 2 + (1 - enter) * unit * 0.05;
    lines.forEach(function (l, n) { ctx.fillText(l, W / 2, y + n * size * 1.22); });
    ctx.globalAlpha = 1;
    ctx.font = '600 ' + unit * 0.038 + 'px Inter, Arial, sans-serif';
    ctx.fillText(brand, W / 2, H * 0.1, W * 0.86);
    if (last && a.voices.some(Boolean)) { ctx.font = unit * 0.024 + 'px Inter, Arial, sans-serif'; ctx.fillText('Narração gerada por inteligência artificial', W / 2, H * 0.86); }
    ctx.fillStyle = 'rgba(255,255,255,0.85)'; ctx.fillRect(0, H - unit * 0.012, W * Math.min(1, t / a.total), unit * 0.012);
  }

  function mime() {
    // MP4 só com H.264/AAC (o que as redes aceitam); "video/mp4" puro fica por último (Safari antigo).
    return ['video/mp4;codecs=avc1.640028,mp4a.40.2', 'video/mp4;codecs=avc1.42E028,mp4a.40.2', 'video/webm;codecs=vp9,opus', 'video/webm', 'video/mp4']
      .find(function (m) { return window.MediaRecorder && MediaRecorder.isTypeSupported(m); });
  }

  function run(record) {
    var type = mime();
    if (record && !type) { say('Este navegador não grava vídeo. Use o Chrome ou o Edge atualizado no computador.'); return; }
    // Precisa nascer no clique, senão o navegador bloqueia o áudio.
    audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
    audioCtx.resume();
    setBusy(true);
    prepare().then(function (a) {
      return new Promise(function (done, fail) {
        var out = record ? audioCtx.createMediaStreamDestination() : null, chunks = [], rec = null, sources = [], hidden = false;
        draw(a, 0);
        if (record) {
          var stream = canvas.captureStream(30);
          out.stream.getAudioTracks().forEach(function (tr) { stream.addTrack(tr); });
          rec = new MediaRecorder(stream, { mimeType: type, videoBitsPerSecond: 8000000 });
          rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
          rec.onerror = function () { fail(new Error('A gravação falhou. Tente novamente.')); };
          rec.onstop = function () { hidden ? fail(new Error('A gravação foi interrompida porque a aba ficou oculta. Mantenha a aba visível e tente de novo.')) : done(new Blob(chunks, { type: type })); };
          rec.start(1000);
        }
        var t0 = audioCtx.currentTime + 0.1;
        a.voices.forEach(function (v, i) {
          if (!v) return;
          var s = audioCtx.createBufferSource();
          s.buffer = v; s.connect(audioCtx.destination); if (out) s.connect(out);
          s.start(t0 + a.times[i].start + 0.25); sources.push(s);
        });
        function onHide() { if (record && document.hidden) { hidden = true; finish(); } }
        function finish() {
          document.removeEventListener('visibilitychange', onHide);
          sources.forEach(function (s) { try { s.stop(); } catch (e) { /* já terminou */ } });
          if (rec) { if (rec.state !== 'inactive') rec.stop(); } else done(null);
        }
        document.addEventListener('visibilitychange', onHide);
        (function frame() {
          if (hidden) return;
          var t = Math.max(0, audioCtx.currentTime - t0);
          draw(a, Math.min(t, a.total - 0.001));
          say((record ? 'Gravando' : 'Prévia') + ': ' + Math.min(Math.ceil(t), Math.ceil(a.total)) + ' de ' + Math.ceil(a.total) + ' s');
          if (t >= a.total) finish(); else requestAnimationFrame(frame);
        })();
      });
    }).then(function (blob) {
      if (!blob) { say('Prévia concluída.'); return; }
      var ext = type.indexOf('mp4') > 0 ? 'mp4' : 'webm', link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = box.getAttribute('data-name') + '.' + ext;
      document.body.appendChild(link); link.click(); link.remove();
      setTimeout(function () { URL.revokeObjectURL(link.href); }, 60000);
      say('Vídeo pronto (' + (blob.size / 1048576).toFixed(1) + ' MB, ' + ext.toUpperCase() + ').' + (ext === 'webm' ? ' Para o Instagram, gere em um navegador que grave MP4 (Chrome ou Edge atualizado).' : ''));
    }).catch(function (e) { say(e.message); }).then(function () { setBusy(false); });
  }

  function setBusy(b) { document.body.toggleAttribute('data-busy', b); [playBtn, recBtn, format].forEach(function (el) { if (el) el.disabled = b; }); }

  format.addEventListener('change', function () {
    var wh = format.value.split('x'); canvas.width = +wh[0]; canvas.height = +wh[1];
    poster();
  });
  playBtn.addEventListener('click', function () { run(false); });
  if (recBtn) recBtn.addEventListener('click', function () { run(true); });

  function poster() {
    Promise.all(urls.map(loadImage)).catch(function () { return []; }).then(function (images) {
      draw(assets || { images: images, voices: [], times: scenes.map(function (s, i) { return { start: i * 4, duration: 4 }; }), total: scenes.length * 4 }, 1);
    });
  }
  poster();
})();
