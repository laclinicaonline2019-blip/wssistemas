// Pequenos comportamentos das telas (sem scripts inline: a CSP bloqueia).
document.addEventListener("change", e => { const s = e.target.closest("[data-autosubmit]"); if (s) s.form.submit(); });
document.addEventListener("submit", e => {
  const f = e.target.closest("[data-confirm]");
  if (f && !confirm(f.dataset.confirm)) e.preventDefault();
});
document.addEventListener("click", e => {
  const b = e.target.closest("[data-toggle-all]");
  if (!b) return;
  const box = document.getElementById(b.dataset.toggleAll); if (box) box.hidden = b.checked;
});
// 1.1.16 — alternar tema claro/escuro (claro é o padrão) e fechar o menu do celular.
(function () {
  const root = document.documentElement;
  const sync = () => { const dark = root.getAttribute("data-theme") === "dark";
    document.querySelectorAll("[data-theme-toggle]").forEach(b => { b.setAttribute("aria-pressed", dark ? "true" : "false"); b.setAttribute("aria-label", dark ? "Usar tema claro" : "Usar tema escuro"); b.title = dark ? "Tema claro" : "Tema escuro"; }); };
  document.addEventListener("click", e => {
    if (e.target.closest("[data-theme-toggle]")) {
      const dark = root.getAttribute("data-theme") !== "dark";
      if (dark) root.setAttribute("data-theme", "dark"); else root.removeAttribute("data-theme");
      try { localStorage.setItem("wsf-theme", dark ? "dark" : "light"); } catch (err) {}
      sync();
    }
    if (e.target.closest(".side a")) { const t = document.getElementById("nav-open"); if (t) t.checked = false; }
  });
  document.addEventListener("keydown", e => { if (e.key === "Escape") { const t = document.getElementById("nav-open"); if (t && t.checked) t.checked = false; } });
  sync();
})();
// 1.1.17 — cadastro: ao trocar a cobrança (mensal/anual), cada plano mostra o preço daquela modalidade (valores do banco, em data-*).
(function () {
  const sync = cyc => {
    const plan = document.getElementById(cyc.dataset.planCycle); if (!plan) return;
    const yearly = cyc.value === "yearly";
    Array.from(plan.options).forEach(o => { if (o.dataset.nome) o.textContent = o.dataset.nome + " — " + (yearly ? o.dataset.anual : o.dataset.mensal); });
    const o = plan.options[plan.selectedIndex], v = document.querySelector("[data-plan-price-value]");
    if (o && v) v.textContent = yearly ? o.dataset.anual : o.dataset.mensal;
  };
  document.addEventListener("change", e => {
    const c = e.target.closest("[data-plan-cycle]"); if (c) sync(c);
    if (e.target.closest("[data-plan-prices]")) document.querySelectorAll("[data-plan-cycle]").forEach(sync);
  });
  document.querySelectorAll("[data-plan-cycle]").forEach(sync);
})();
// 1.1.18 — contratação: consulta a situação (WhatsApp ativado? pagamento confirmado?) e avança sozinha.
(function () {
  const box = document.querySelector("[data-onboarding-status]"); if (!box) return;
  const step = box.dataset.step; if (step !== "whatsapp" && step !== "pagamento") return;
  let n = 0;
  const tick = () => {
    if (n++ > 360) return; // ~30 min
    fetch(box.dataset.onboardingStatus, { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then(r => r.ok ? r.json() : null).then(s => {
        if (!s) return;
        if (step === "whatsapp" && s.whatsapp === "ativado") { const l = box.querySelector("[data-wa-status]"); if (l) { l.textContent = "✅ WhatsApp ativado! Seguindo para o pagamento…"; l.classList.add("ok"); } setTimeout(() => location.reload(), 1500); return; }
        if (step === "whatsapp" && s.whatsapp === "expirado") { location.reload(); return; }
        if (s.pago) { const l = box.querySelector("[data-pay-status]"); if (l) { l.textContent = "✅ Pagamento confirmado! Liberando o acesso…"; l.classList.add("ok"); } setTimeout(() => { location.href = location.pathname + "?ok=1"; }, 1500); return; }
        setTimeout(tick, 5000);
      }).catch(() => setTimeout(tick, 10000));
  };
  setTimeout(tick, 4000);
})();
