// 1.1.16 — tema: CLARO é o padrão para todos; o escuro só vale se a pessoa escolher (fica salvo neste navegador).
// Carregado no <head> (antes de desenhar a página) para não piscar. Sem scripts inline: a CSP bloqueia.
(function () { try { if (localStorage.getItem("wsf-theme") === "dark") document.documentElement.setAttribute("data-theme", "dark"); } catch (e) {} })();
