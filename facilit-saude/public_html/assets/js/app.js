/* Facilit Saúde — comportamento das telas (sem dependências) */
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));

  // Máscaras simples
  const masks = {
    cpf: v => v.replace(/\D/g, '').slice(0, 11).replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2'),
    cnpj: v => v.replace(/\D/g, '').slice(0, 14).replace(/(\d{2})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1/$2').replace(/(\d{4})(\d{1,2})$/, '$1-$2'),
    tel: v => { const d = v.replace(/\D/g, '').slice(0, 11); return d.length > 10 ? d.replace(/(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3') : d.replace(/(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3').replace(/[-\s(]+$/, ''); },
    cep: v => v.replace(/\D/g, '').slice(0, 8).replace(/(\d{5})(\d)/, '$1-$2'),
    card: v => v.replace(/\D/g, '').slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 '),
    validade: v => v.replace(/\D/g, '').slice(0, 6).replace(/(\d{2})(\d)/, '$1/$2'),
  };
  $$('[data-mask]').forEach(el => {
    const fn = masks[el.dataset.mask];
    if (!fn) return;
    el.addEventListener('input', () => { el.value = fn(el.value); });
    if (el.value) el.value = fn(el.value);
  });

  // Preenche endereço pelo CEP (ViaCEP, chamado pelo navegador)
  $$('[data-cep]').forEach(el => {
    el.addEventListener('blur', async () => {
      const cep = el.value.replace(/\D/g, '');
      if (cep.length !== 8) return;
      try {
        const r = await fetch('https://viacep.com.br/ws/' + cep + '/json/');
        const d = await r.json();
        if (d.erro) return;
        const set = (id, v) => { const f = el.form && el.form.elements[id]; if (f && !f.value) f.value = v || ''; };
        set('endereco', d.logradouro); set('bairro', d.bairro); set('cidade', d.localidade); set('uf', d.uf);
      } catch (e) { /* sem internet: segue manual */ }
    });
  });

  // Copiar (Pix copia e cola, voucher)
  $$('[data-copy]').forEach(btn => {
    btn.addEventListener('click', () => {
      const alvo = document.getElementById(btn.dataset.copy);
      const txt = alvo.value || alvo.textContent;
      navigator.clipboard.writeText(txt.trim()).then(() => {
        const o = btn.innerHTML; btn.textContent = 'Copiado'; setTimeout(() => btn.innerHTML = o, 1800);
      });
    });
  });

  $$('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));

  // Chat: rola para a última mensagem
  $$('.chat').forEach(c => { c.scrollTop = c.scrollHeight; });

  // Confirmações
  $$('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
  $$('button[data-confirm]').forEach(b => b.addEventListener('click', e => { if (!confirm(b.dataset.confirm)) e.preventDefault(); }));

  // Aguardando pagamento: consulta o status e recarrega quando aprovar
  const pend = $('[data-poll-status]');
  if (pend) {
    const url = pend.dataset.pollStatus;
    const tick = async () => {
      try {
        const r = await fetch(url, { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        if (d.status && d.status !== 'aguardando_pagamento') { window.location.href = pend.dataset.done; return; }
      } catch (e) {}
      setTimeout(tick, 5000);
    };
    setTimeout(tick, 5000);
  }

  // Gestor de pedidos da clínica: novos pedidos com alerta sonoro (estilo iFood)
  const feed = $('[data-orders-feed]');
  if (feed) {
    let ultimo = parseInt(feed.dataset.last || '0', 10);
    const somOn = $('#som-pedidos');
    try { if (somOn && localStorage.getItem('fs_som') === '0') somOn.checked = false; } catch (e) {}
    somOn && somOn.addEventListener('change', () => { try { localStorage.setItem('fs_som', somOn.checked ? '1' : '0'); } catch (e) {} });
    const beep = () => {
      if (somOn && !somOn.checked) return;
      try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        [0, .25, .5].forEach(t => {
          const o = ctx.createOscillator(), g = ctx.createGain();
          o.frequency.value = 880; o.connect(g); g.connect(ctx.destination);
          g.gain.setValueAtTime(.25, ctx.currentTime + t); g.gain.exponentialRampToValueAtTime(.001, ctx.currentTime + t + .2);
          o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + .2);
        });
      } catch (e) {}
    };
    const poll = async () => {
      try {
        const r = await fetch(feed.dataset.ordersFeed + '?desde=' + ultimo, { headers: { 'Accept': 'application/json' } });
        const d = await r.json();
        if (d.novos > 0) {
          beep();
          document.title = '(' + d.novos + ') Novo pedido! | Facilit Saúde';
          if (window.Notification && Notification.permission === 'granted') new Notification('Novo pedido na Facilit Saúde', { body: d.texto || '' });
          setTimeout(() => window.location.reload(), 1500);
          return;
        }
      } catch (e) {}
      setTimeout(poll, 15000);
    };
    setTimeout(poll, 15000);
    const btnNotif = $('#ativar-notif');
    if (btnNotif && window.Notification) btnNotif.addEventListener('click', () => Notification.requestPermission());
  }

  // Pequenos comportamentos sem JS inline (exigência da política de segurança CSP)
  $$('[data-autosubmit]').forEach(el => el.addEventListener('change', () => el.form.submit()));
  $$('[data-toggle-menu]').forEach(b => b.addEventListener('click', () => $('#lateral').classList.toggle('aberta')));
  $$('[data-novo-servico]').forEach(sel => {
    const box = document.getElementById('novo-servico');
    const upd = () => { box.hidden = sel.value !== 'novo'; };
    sel.addEventListener('change', upd); upd();
  });

  // Filtros da busca: fechados no celular para os resultados aparecerem primeiro
  $$('[data-filtros]').forEach(d => { if (window.innerWidth < 900) d.open = false; });

  // Galeria de fotos da clínica
  const gal = $('[data-galeria]'), visor = $('#visor');
  if (gal && visor) {
    const links = $$('a', gal); let atual = 0;
    const img = $('img', visor), leg = $('p', visor);
    const mostra = i => { atual = (i + links.length) % links.length; img.src = links[atual].href; img.alt = links[atual].dataset.legenda || 'Foto da clínica'; leg.textContent = links[atual].dataset.legenda || ''; };
    const fecha = () => { visor.classList.remove('aberto'); document.body.style.overflow = ''; };
    links.forEach((a, i) => a.addEventListener('click', e => { e.preventDefault(); mostra(i); visor.classList.add('aberto'); document.body.style.overflow = 'hidden'; $('.fechar', visor).focus(); }));
    $('.fechar', visor).addEventListener('click', fecha);
    $('.ant', visor).addEventListener('click', () => mostra(atual - 1));
    $('.prox', visor).addEventListener('click', () => mostra(atual + 1));
    visor.addEventListener('click', e => { if (e.target === visor) fecha(); });
    document.addEventListener('keydown', e => {
      if (!visor.classList.contains('aberto')) return;
      if (e.key === 'Escape') fecha(); if (e.key === 'ArrowLeft') mostra(atual - 1); if (e.key === 'ArrowRight') mostra(atual + 1);
    });
  }

  // Campanhas: rolagem automática, setas, pausa, carga aos poucos e contagem de visualizações
  const blocos = $$('[data-carrossel],[data-camp-lista]');
  blocos.forEach(sec => {
    const trilho = $('[data-trilho]', sec) || sec;
    const d = sec.dataset, vistas = new Set();
    let proximo = +d.proximo, total = +d.total, carregando = false, fila = [], envio = 0;
    const enviar = () => {
      envio = 0;
      if (!fila.length) return;
      const corpo = new URLSearchParams({ _csrf: d.csrf, ids: fila.splice(0).join(',') });
      fetch(d.vistas, { method: 'POST', body: corpo, keepalive: true }).catch(() => {});
    };
    const obs = window.IntersectionObserver ? new IntersectionObserver(es => es.forEach(e => {
      const id = e.target.dataset.campanha;
      if (!e.isIntersecting || vistas.has(id)) return;
      vistas.add(id); fila.push(id); obs.unobserve(e.target);
      if (!envio) envio = setTimeout(enviar, 1500);
    }), { threshold: .6 }) : null;
    const observar = () => obs && $$('[data-campanha]:not([data-obs])', trilho).forEach(c => { c.dataset.obs = 1; obs.observe(c); });
    window.addEventListener('pagehide', enviar);
    observar();
    const mais = async () => {
      if (carregando || proximo >= total) return;
      carregando = true;
      try {
        const u = new URL(d.mais, location.href); u.searchParams.set('pular', proximo);
        const r = await (await fetch(u, { headers: { 'Accept': 'application/json' } })).json();
        trilho.insertAdjacentHTML('beforeend', r.html);
        proximo = r.fim ? total : r.proximo;
        observar();
      } catch (e) { /* tenta de novo na próxima rolagem */ }
      carregando = false;
    };
    const bt = $('[data-camp-mais]');
    if (!sec.hasAttribute('data-carrossel')) {
      if (bt) bt.addEventListener('click', async () => { await mais(); if (proximo >= total) bt.hidden = true; });
      return;
    }
    const ant = $('[data-ant]', sec), prox = $('[data-prox]', sec), pausa = $('[data-pausa]', sec);
    const passo = () => { const c = trilho.firstElementChild; return c ? c.offsetWidth + 16 : 280; };
    const noFim = () => trilho.scrollLeft + trilho.clientWidth >= trilho.scrollWidth - 8;
    const calmo = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const vai = x => trilho.scrollTo({ left: x, behavior: calmo ? 'auto' : 'smooth' });
    const estado = () => { ant.disabled = trilho.scrollLeft < 8; prox.disabled = noFim() && proximo >= total; };
    trilho.addEventListener('scroll', () => {
      if (trilho.scrollLeft + trilho.clientWidth * 2 >= trilho.scrollWidth) mais().then(estado);
      estado();
    }, { passive: true });
    ant.addEventListener('click', () => vai(trilho.scrollLeft - passo()));
    prox.addEventListener('click', () => vai(trilho.scrollLeft + passo()));
    let parado = calmo, sobre = false, toque = 0;
    const seg = +d.segundos;
    const rotulo = () => {
      pausa.firstElementChild.textContent = parado ? '\u25B6' : '\u275A\u275A';
      pausa.setAttribute('aria-pressed', parado ? 'true' : 'false');
      pausa.setAttribute('aria-label', parado ? 'Ligar a rolagem automática' : 'Pausar a rolagem automática');
    };
    pausa.addEventListener('click', () => { parado = !parado; rotulo(); });
    if (!seg || (proximo >= total && noFim())) pausa.hidden = true;
    trilho.addEventListener('mouseenter', () => { sobre = true; });
    trilho.addEventListener('mouseleave', () => { sobre = false; });
    trilho.addEventListener('focusin', () => { sobre = true; });
    trilho.addEventListener('focusout', () => { sobre = false; });
    ['touchstart', 'touchmove', 'wheel'].forEach(ev => trilho.addEventListener(ev, () => { toque = Date.now(); }, { passive: true }));
    if (seg) setInterval(() => {
      if (parado || sobre || document.hidden || Date.now() - toque < 8000) return;
      if (noFim()) { if (proximo >= total) vai(0); else mais(); } else vai(trilho.scrollLeft + passo());
    }, seg * 1000);
    rotulo(); estado();
  });

  // Formulário de oferta: mostra o desconto e o valor líquido estimado
  const fo = $('[data-offer-form]');
  if (fo) {
    const cheio = $('#preco_cheio', fo), preco = $('#preco', fo), out = $('#calc-oferta', fo), cat = $('#category_id', fo);
    const num = v => parseFloat(String(v).replace(/\./g, '').replace(',', '.')) || 0;
    const brl = v => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const calc = () => {
      const c = num(cheio.value), p = num(preco.value);
      const opt = cat.options[cat.selectedIndex];
      const pc = parseFloat((opt && opt.dataset.comissao) || fo.dataset.comissao);
      if (!p) { out.textContent = ''; return; }
      const off = c > p ? Math.round((1 - p / c) * 100) : 0;
      out.innerHTML = (off ? '<strong>' + off + '% de desconto</strong> para o paciente. ' : '') +
        'Comissão de ' + pc.toLocaleString('pt-BR') + '%: você recebe <strong>' + brl(p * (1 - pc / 100)) + '</strong> por venda (antes das tarifas do meio de pagamento).';
    };
    [cheio, preco, cat].forEach(el => el && el.addEventListener('input', calc));
    calc();
  }

  // Pesquisa em cascata: categoria, procedimento, estado, cidade e bairro mostram só o que existe
  $$('[data-dependentes]').forEach(f => {
    const ordem = ['categoria', 'procedimento', 'uf', 'cidade', 'bairro'];
    const sel = {}; ordem.forEach(k => { sel[k] = $('[data-dep="' + k + '"]', f); });
    const chaves = { procedimento: 'procedimentos', uf: 'ufs', cidade: 'cidades', bairro: 'bairros' };
    let vez = 0;
    ordem.forEach((k, i) => sel[k] && sel[k].addEventListener('change', async () => {
      ordem.slice(i + 1).forEach(x => { if (sel[x] && !(k === 'categoria' && ['uf', 'cidade', 'bairro'].includes(x)) && !(k === 'procedimento')) sel[x].value = ''; });
      const u = new URL(f.dataset.dependentes, location.href), n = ++vez;
      ordem.forEach(x => sel[x] && sel[x].value && u.searchParams.set(x, sel[x].value));
      try {
        const d = await (await fetch(u, { headers: { 'Accept': 'application/json' } })).json();
        if (n !== vez) return;
        Object.keys(chaves).forEach(x => {
          const s = sel[x]; if (!s || x === k) return;
          const at = s.value, vazio = s.options[0].cloneNode(true);
          s.replaceChildren(vazio);
          (d[chaves[x]] || []).forEach(o => s.add(typeof o === 'string' ? new Option(o, o) : new Option(o.nome, o.slug)));
          s.value = at; if (s.selectedIndex < 0) s.value = '';
        });
      } catch (e) { /* o servidor filtra do mesmo jeito ao enviar */ }
    }));
  });

  // Localização: só com o toque da pessoa e a permissão do navegador
  $$('[data-geo]').forEach(b => b.addEventListener('click', () => {
    const f = b.form, av = $('[data-geo-aviso]', f), diz = t => { av.textContent = t; };
    if (!navigator.geolocation) { diz('Este navegador não informa a localização. Use o CEP.'); return; }
    diz('Procurando...');
    navigator.geolocation.getCurrentPosition(p => {
      const poe = (n, v) => { let i = f.elements[n]; if (!i) { i = document.createElement('input'); i.type = 'hidden'; i.name = n; f.append(i); } i.value = v; };
      poe('lat', p.coords.latitude.toFixed(3)); poe('lng', p.coords.longitude.toFixed(3));
      f.elements.cep.value = ''; if (!f.elements.raio.value) f.elements.raio.value = '10';
      f.submit();
    }, () => diz('Sem permissão para usar a localização. Digite o CEP.'), { timeout: 10000, maximumAge: 300000 });
  }));

  // Lista de cidades do estado (IBGE); sem internet, a pessoa digita
  $$('[data-ibge]').forEach(s => {
    const lista = document.getElementById('lista-cidades'), campo = s.form.elements[s.dataset.ibge];
    if (!lista) return;
    const carrega = async () => {
      lista.replaceChildren();
      if (!s.value) return;
      try { (await (await fetch('https://servicodados.ibge.gov.br/api/v1/localidades/estados/' + s.value + '/municipios')).json()).forEach(m => { const o = document.createElement('option'); o.value = m.nome; lista.append(o); }); } catch (e) {}
    };
    s.addEventListener('change', carrega);
    campo.addEventListener('focus', () => { if (!lista.children.length) carrega(); }, { once: true });
  });

  // Banners rotativos, com pausa
  $$('[data-banners]').forEach(b => {
    const l = $$('.banner', b), pts = $$('[data-b-ir]', b), pausa = $('[data-b-pausa]', b);
    if (l.length < 2) return;
    let i = 0, parado = window.matchMedia('(prefers-reduced-motion: reduce)').matches, sobre = false;
    const vai = n => { i = (n + l.length) % l.length; l.forEach((x, k) => { x.hidden = k !== i; }); pts.forEach((x, k) => k === i ? x.setAttribute('aria-current', 'true') : x.removeAttribute('aria-current')); };
    const rot = () => { pausa.textContent = parado ? '\u25B6' : '\u275A\u275A'; pausa.setAttribute('aria-pressed', parado); pausa.setAttribute('aria-label', parado ? 'Ligar a troca automática' : 'Pausar os avisos'); };
    pts.forEach((x, k) => x.addEventListener('click', () => { vai(k); parado = true; rot(); }));
    pausa.addEventListener('click', () => { parado = !parado; rot(); });
    ['mouseenter', 'focusin'].forEach(e => b.addEventListener(e, () => { sobre = true; }));
    ['mouseleave', 'focusout'].forEach(e => b.addEventListener(e, () => { sobre = false; }));
    setInterval(() => { if (!parado && !sobre && !document.hidden) vai(i + 1); }, 6000);
    rot();
  });

  // Campos que dependem de uma escolha
  const tipos = $$('[data-tipo-oferta]');
  if (tipos.length) {
    const upd = () => { const v = tipos.find(t => t.checked).value; $$('[data-so]').forEach(x => { x.hidden = !x.dataset.so.split(' ').includes(v); }); const s = $('#sessoes'); if (v === 'sessoes' && +s.value < 2) s.value = 10; if (v !== 'sessoes') s.value = 1; };
    tipos.forEach(t => t.addEventListener('change', upd)); upd();
  }
  $$('[data-regra-tipo]').forEach(s => { const upd = () => $$('[data-regra-de]').forEach(x => { x.hidden = x.dataset.regraDe !== s.value; }); s.addEventListener('change', upd); upd(); });
  $$('[data-matriz]').forEach(s => { const upd = () => { $$('[data-so-filial]').forEach(x => { x.hidden = !s.value; }); $$('[data-so-matriz]').forEach(x => { x.hidden = !!s.value; }); }; s.addEventListener('change', upd); upd(); });
})();
