'use strict';
// Demonstração local (não envia nada).
const examples=[['Recebi salário 3200','✓ Receita simulada\nSalário · R$ 3.200,00'],['Internet 120 vence dia 8','✓ Conta a pagar simulada\nInternet · R$ 120,00 · dia 8'],['Gastei 50 de combustível','✓ Despesa simulada\nCombustível · R$ 50,00']];
document.querySelectorAll('[data-example]').forEach(b=>b.addEventListener('click',()=>{const log=document.getElementById('chatlog');log.replaceChildren();examples[Number(b.dataset.example)].forEach((s,i)=>{const p=document.createElement('p');p.className='bubble'+(i===0?' user':'');p.textContent=s;log.append(p);});}));

// Só aceita endereços do sistema oficial (https://app.wsfinancasemdia.com.br).
function safeUrl(value){try{const u=new URL(value);return u.protocol==='https:'&&u.hostname==='app.wsfinancasemdia.com.br'?u.href:null;}catch{return null;}}
const c=window.WS_CONFIG||{};
const set=(sel,url)=>{const v=safeUrl(url);if(v)document.querySelectorAll(sel).forEach(a=>{a.href=v;a.hidden=false;});return v;};
set('[data-login]',c.loginUrl);set('[data-signup]',c.signupUrl);set('[data-terms]',c.termsUrl);set('[data-privacy]',c.privacyUrl);set('[data-support]',c.supportUrl);

// Planos: lidos do sistema (somente leitura). Montados com textContent — nenhum HTML vindo da API é interpretado.
(function(){
  const list=document.getElementById('planlist'),status=document.getElementById('planstatus');if(!list)return;
  let data=null,aud='pf',cyc='monthly';
  const el=(tag,cls,text)=>{const e=document.createElement(tag);if(cls)e.className=cls;if(text!=null)e.textContent=String(text);return e;};
  const fail=()=>{status.textContent='Não foi possível carregar os planos agora. Consulte os planos e valores diretamente na página de cadastro.';status.hidden=false;};
  function render(){
    list.replaceChildren();
    const plans=(data.planos||[]).filter(p=>p.publico===aud||(p.publico==='consulta'&&aud==='pj'));
    const fallbackPj=aud==='pf'&&!plans.length;
    const shown=fallbackPj?(data.planos||[]).filter(p=>p.publico==='pj'):plans;
    if(fallbackPj){status.textContent='Para pessoa física, os planos abaixo incluem o CPF do titular.';status.hidden=false;}else{status.hidden=true;}
    if(!shown.length){status.textContent='Nenhum plano disponível no momento.';status.hidden=false;return;}
    shown.forEach((p,i)=>{
      const a=el('article',i===1&&shown.length>2?'featured':'');
      a.append(el('h3','',p.nome));
      if(p.sob_consulta){a.append(el('p','price','Sob consulta'));}
      else{
        const noYear=cyc==='yearly'&&!(p.anual&&p.anual.centavos);
        const price=cyc==='yearly'&&!noYear?p.anual:p.mensal;
        a.append(el('p','price',price&&price.centavos?price.texto:'—'));
        if(noYear)a.append(el('p','fine','Disponível somente no plano mensal'));
        if(cyc==='yearly'&&!noYear&&p.mensal&&p.mensal.centavos)a.append(el('p','fine','ou '+p.mensal.texto+' no mensal'));
        if(p.com_ia){const ia=cyc==='yearly'?p.com_ia.anual:p.com_ia.mensal;a.append(el('p','fine','Com inteligência artificial: '+ia.texto));}
      }
      if(p.descricao)a.append(el('p','',p.descricao));
      const ul=el('ul','feat');const L=p.limites||{};
      if(L.empresas)ul.append(el('li','',aud==='pf'&&p.publico==='pf'?'Finanças pessoais (CPF)':L.empresas+(L.empresas>1?' empresas':' empresa')));
      if(L.usuarios)ul.append(el('li','',L.usuarios+(L.usuarios>1?' usuários':' usuário')));
      if(L.mensagens_whatsapp_mes)ul.append(el('li','',L.mensagens_whatsapp_mes.toLocaleString('pt-BR')+' mensagens/mês no WhatsApp'));
      (p.recursos||[]).forEach(r=>ul.append(el('li','',r)));
      a.append(ul);
      let href=safeUrl(cyc==='yearly'&&p.contratar_anual_url?p.contratar_anual_url:p.contratar_url)||safeUrl(c.signupUrl);if(href&&aud==='pf'){const u=new URL(href);if(u.searchParams.has('tipo'))u.searchParams.set('tipo','pf');href=u.href;}
      const b=el('a','btn '+(a.className==='featured'?'primary':'outline'),p.sob_consulta?'Fale conosco':'Assine agora');
      const sup=safeUrl(c.supportUrl);if(p.sob_consulta){if(sup)b.href=sup;}else if(href){b.href=href;}
      a.append(b);list.append(a);
    });
  }
  document.querySelectorAll('[data-aud]').forEach(b=>b.addEventListener('click',()=>{aud=b.dataset.aud;document.querySelectorAll('[data-aud]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));if(data)render();}));
  document.querySelectorAll('[data-cyc]').forEach(b=>b.addEventListener('click',()=>{cyc=b.dataset.cyc;document.querySelectorAll('[data-cyc]').forEach(x=>x.setAttribute('aria-pressed',String(x===b)));if(data)render();}));
  const api=safeUrl(c.plansApi);if(!api){fail();return;}
  const ctl=typeof AbortController!=='undefined'?new AbortController():null;const t=setTimeout(()=>ctl&&ctl.abort(),8000);
  fetch(api,{headers:{Accept:'application/json'},credentials:'omit',mode:'cors',signal:ctl?ctl.signal:undefined})
    .then(r=>r.ok?r.json():Promise.reject(r.status)).then(j=>{clearTimeout(t);if(!j||!Array.isArray(j.planos))return fail();data=j;render();}).catch(()=>{clearTimeout(t);fail();});
})();
