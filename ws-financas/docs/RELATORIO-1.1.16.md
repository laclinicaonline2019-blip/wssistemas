# Relatório — 1.1.16: nova identidade visual · WS Finanças em Dia

- **Versões:** anterior **1.1.15** → nova **1.1.16**. Entregue para **homologação**. Nada foi publicado em produção.
- **Escopo:** reformulação completa da identidade visual pedida para a 1.1.16:
  - tema **claro** como padrão em toda a plataforma;
  - tema escuro só como opção, com os contrastes corrigidos;
  - cartões financeiros legíveis, com números grandes;
  - ícones modernos, menus sem rolagem horizontal;
  - contraste WCAG AA em todas as telas.
- **Sem migração.** Banco de dados, cálculos financeiros, permissões, integrações (WhatsApp, Asaas, IA, e-mail), auditoria, backups, planos, preços, chaves e configurações **não foram alterados**. Só mudaram a apresentação (CSS, layouts e telas) e as cores de dois gráficos. A tabela da seção 6 lista os arquivos.
- **Pacote:** `dist/ws-financas-1.1.16.zip`, com SHA-256 em `dist/ws-financas-1.1.16.zip.sha256`. Aceita origem a partir da 1.1.1.
- **Registro do teste ponta a ponta:** `dist/e2e-1.1.16.log`.

---

## 1. O que causava o "muito escuro" e o contraste ruim

| Problema | Causa | Correção |
|---|---|---|
| Sistema escuro sem ninguém escolher | O CSS ligava o tema escuro sozinho quando o celular ou computador estava em modo escuro (`prefers-color-scheme`). | O tema **claro é o padrão para todos**, qualquer que seja a configuração do aparelho. O escuro só vale quando a pessoa toca no botão de tema, e a escolha fica salva naquele navegador. |
| Cartões do **Planejamento** e do **Resumo** ilegíveis no escuro | Os cartões usavam uma variável de cor inexistente (`--card`) e caíam em fundo **branco** com texto claro: contraste **1,18 : 1** nos valores e **2,59 : 1** nos títulos. O mínimo é 4,5 : 1. | Variáveis definidas nos dois temas e cartões refeitos (seção 3). Agora são **10,7 : 1** ou mais no escuro e **5,2 : 1** ou mais no claro. |
| Cores fixas no HTML | Vermelho e verde escritos à mão (`#b42318`, `#067647`), sem versão para o escuro. | Substituídos por classes de cor do tema (positivo, negativo, aviso). |
| Menu com rolagem lateral | O menu era uma linha só com até 16 itens: **114 de 156** telas testadas rolavam de lado. | Menu lateral com ícones no computador e menu deslizante no tablet e no celular (seção 4). |
| Faixa "Ambiente de HOMOLOGAÇÃO" | Texto laranja sobre bege com **4,15 : 1**. | Faixa escura com texto claro: **8,8 : 1**. |

## 2. Paleta (como pedido)

| Uso | Tema claro | Tema escuro |
|---|---|---|
| Fundo geral | `#F1F5F9` | `#0B1220` |
| Cartões | `#FFFFFF` | `#162033` |
| Texto principal | `#1E293B` (14,6 : 1) | `#F1F5F9` (14,9 : 1) |
| Texto secundário | `#475569` (7,6 : 1) | `#B6C2D3` (9,0 : 1) |
| Azul principal: marca, botões, menu ativo | `#2563EB`. Botão com texto branco: 5,2 : 1. Links e textos azuis em `#1D4ED8`: 6,7 : 1 | `#60A5FA` / `#93C5FD`. Botões continuam `#2563EB` com texto branco. |
| Verde: entradas, saldo positivo, metas | `#059669` em barras, ícones e bordas. Textos e valores verdes em `#047857` (5,5 : 1), porque `#059669` sozinho dá 3,77 : 1 em texto pequeno. | `#34D399` / `#6EE7B7` (10,7 : 1) |
| Vermelho: despesas, erros, atraso | `#DC2626` em barras e bordas. Textos em `#B91C1C` (6,5 : 1; 5,3 : 1 sobre o fundo rosado dos avisos). | `#F87171` / `#FCA5A5` (8,6 : 1) |
| Laranja: avisos, vencimentos próximos | `#EA580C` em barras e bordas. Textos em `#C2410C` (5,2 : 1; 4,5 : 1 sobre o fundo dos avisos). | `#FB923C` / `#FDBA74` (9,7 : 1) |

A **logomarca não foi alterada**: a imagem continua no login, no cadastro e na página inicial. O símbolo "WS" do menu ganhou o degradê azul → verde, as cores da própria logo. O teste automático `IdentidadeVisual1116Test` recalcula todas essas razões de contraste a partir do CSS entregue.

## 3. Componentes

- **Cartões financeiros (indicadores).** Cada cartão tem:
  - ícone em uma pastilha colorida;
  - título;
  - valor em fonte de destaque, negrito, com algarismos alinhados;
  - faixa lateral com a cor do significado: verde para receitas e saldo positivo, vermelho para despesas e saldo negativo, laranja para pendências, azul para neutro.

  O tamanho do número se ajusta à largura do cartão para o valor ficar **sempre em uma linha**, sem cortes, mesmo na casa dos milhões. Foi testado com "-R$ 12.345.678,90" de 320 a 1280 px.
- **Orçamentos e metas.**
  - Barras de orçamento: azul até 80%, **laranja a partir de 80%**, **vermelho acima do limite**.
  - Metas financeiras: verde.
  - Metas de gasto no Resumo: verde, laranja ou vermelho pela mesma regra.
  - As porcentagens e os cálculos são os mesmos de antes.
- **Gráficos.**
  - Fluxo de caixa: entradas em **verde** e saídas em **vermelho**. Antes eram verde e cinza.
  - Eixos em texto secundário legível.
  - O gráfico de categorias e o de dívidas mantêm as mesmas regras.
- **Padronização.**
  - Botões: altura mínima de 42 px, cantos de 12 px. Principal azul; secundário branco com borda; perigo com contorno vermelho.
  - Campos: borda visível e foco azul com halo.
  - Tabelas: cabeçalho discreto e linha destacada ao passar o mouse.
  - Mensagens: faixa colorida à esquerda, com informação em azul, aviso em laranja, erro em vermelho e sucesso em verde.
  - Selos de situação: paga, vencida, a vencer, exemplo.
- **Ícones.** 47 ícones SVG desenhados para o sistema (`app/Support/Icons.php`):
  - no menu, nos títulos dos blocos e nos cartões;
  - sem biblioteca externa e sem CDN, compatíveis com a política de segurança (CSP);
  - herdam a cor do tema.
- **Cantos e sombras.** Cartões com 16 px de arredondamento, borda fina e sombra suave.

## 4. Navegação em computador, tablet e celular

- **Computador (a partir de 1024 px):** menu lateral fixo com ícone e nome de cada seção. A seção atual fica destacada em azul. No rodapé do menu ficam "Alternar tema" e "Sair".
- **Tablet e celular:** barra superior com o botão de menu ☰, o nome do cliente e o botão de tema. O menu desliza da esquerda e fecha:
  - no X;
  - tocando fora dele;
  - com a tecla Esc;
  - ao escolher uma seção.

  Funciona mesmo sem JavaScript (o JavaScript só fecha o menu ao navegar e com Esc).
- **Abas de Lançamentos** (Contas do mês, Plano das dívidas…): quebram em linhas, em duas colunas no celular, em vez de rolar de lado.
- **Todos os itens de menu foram mantidos**, com as mesmas permissões: o mesmo `can_do(...)` de antes decide o que aparece.
- **Painel do proprietário:** o mesmo padrão, com os 9 itens comerciais e Segurança.
- **Login, cadastro, recuperação de senha, página inicial, termos, privacidade e páginas de erro:** nova paleta e botão de tema no topo. O instalador web também usa a nova paleta.

## 5. Testes executados

### 5.1 Testes visuais automáticos (antes × depois)
Programa próprio no navegador Chromium. Abre cada tela nos temas **claro e escuro** em **computador (1280 px)**, **tablet (820 px)** e **celular (390 px)**, mede o contraste de **todo texto visível** contra o fundo real e verifica rolagem horizontal da página e do menu.

| | Antes (1.1.15) | Depois (1.1.16) |
|---|---|---|
| Telas verificadas | 156 | **186** (inclui as 5 abas de Lançamentos em cada combinação) |
| Telas com texto abaixo do contraste WCAG AA | 84 | **0** |
| Telas com o menu rolando de lado | 114 | **0** |
| Telas com rolagem horizontal da página | 0 | **0** |
| Pior contraste encontrado | **1,18 : 1** (valores do Planejamento no escuro) | ≥ 4,5 : 1 em todo texto |

Telas cobertas:

- **Públicas:** início, entrar, cadastro, esqueci a senha, privacidade, 404.
- **Cliente:**
  - Lançamentos, com as abas Contas do mês, Plano das dívidas, Fechamento e economia, Fluxo de caixa, Relatórios e Lançar por mensagem;
  - Resumo, Planejamento, Relatórios automáticos, Empresas, Usuários, WhatsApp, Importar, Assinatura, Auditoria, Segurança.
- **Proprietário:** visão geral, clientes, planos, faturamento, uso, IA, lembretes de renovação, sistema e backups, atualizações.

Menu do celular, testado de ponta a ponta:

- fechado ao abrir a página, abre ao tocar no ☰ e fecha com Esc;
- o tema escolhido fica salvo, continua ao navegar e volta ao claro;
- nenhum erro de JavaScript.

### 5.2 Suíte automatizada nos 4 bancos
**250 testes**, incluindo os 5 novos de `IdentidadeVisual1116Test`, que verificam:

- tema claro como padrão e escuro só por escolha;
- contraste AA calculado a partir do CSS;
- menus e ícones no painel do cliente, no do proprietário e nas páginas públicas;
- ausência das cores fixas antigas.

| Banco | Resultado |
|---|---|
| SQLite | 246 aprovados, 4 ignorados (testes que exigem MySQL) |
| MariaDB 10.11 | 249 aprovados, 1 ignorado |
| MySQL 8.0 | 249 aprovados, 1 ignorado |
| Percona 5.7 (o mesmo da HostGator) | 249 aprovados, 1 ignorado |

Os ignorados são os mesmos da 1.1.15. Nenhum teste existente precisou ser alterado.

### 5.3 Ponta a ponta: atualização pelo painel (`dist/e2e-1.1.16.log`)
Instância local com Percona 5.7 e dados acumulados das versões anteriores (153 lançamentos, 725 registros de auditoria):

1. **1.1.15 → 1.1.16 pelo painel:**
   - "Pacote válido: 1.1.15 → 1.1.16";
   - 12.657 arquivos conferidos por SHA-256;
   - "Nothing to migrate".
2. **Estrutura do banco idêntica.** Lançamentos, chaves de IA, configurações da plataforma, planos e preços idênticos. Auditoria íntegra, só acrescida dos registros da própria atualização. `.env` idêntico ao original.
3. **Telas na instância atualizada:** painel do proprietário, atualizações e lembretes de renovação, nos temas claro e escuro, no computador e no celular. Todas responderam 200, sem rolagem lateral e sem erro de JavaScript.
4. **Reversão 1.1.16 → 1.1.15:** o visual antigo volta e os lançamentos ficam intactos. A **reaplicação** da 1.1.16 também foi conferida: auditoria íntegra, chaves e lançamentos inalterados, `.env` idêntico.

### 5.4 Imagens entregues
- `comparacao-escuro-planejamento.png`: os cartões do Planejamento antes, brancos e ilegíveis, e depois.
- `comparacao-claro-lancamentos.png`: Lançamentos antes e depois.
- `comparacao-celular-resumo.png`: Resumo no celular, antes com o menu rolando de lado e depois com o menu ☰.
- Prints da 1.1.16 em claro e escuro, no computador, no tablet e no celular.

## 6. Arquivos alterados (somente apresentação)

| Arquivo | Mudança |
|---|---|
| `public/assets/css/app.css` | Novo sistema visual: paleta clara e escura, componentes, menu lateral e menu deslizante. Mantém **todos** os nomes de classe usados pelas telas e pelo `app.js`. |
| `public/assets/js/theme.js` (novo) | Aplica o tema escuro **só** se a pessoa escolheu. Carregado no `<head>` para a tela não piscar. |
| `public/assets/js/ui.js` | Botão de tema e fechamento do menu do celular. |
| `public/assets/js/app.js` | Somente cores: fluxo de caixa com entradas verdes e saídas vermelhas, textos vermelhos com contraste AA. Nenhuma linha de cálculo foi alterada. |
| `app/Support/Icons.php` (novo), `app/helpers.php` | Ícones SVG e a função `icon()`. |
| `resources/views/layouts/*.blade.php`, `partials/head`, `partials/theme-toggle` (novo), `install/layout` | Estrutura com menu lateral, barra superior e botão de tema. |
| `resources/views/app/planning.blade.php`, `app/summary.blade.php` | Cartões com ícones e cores por significado, títulos com ícones, barras de orçamento e metas por faixa. Os mesmos dados e cálculos de antes. |
| `pages/home`, `settings/import-preview`, `settings/whatsapp`, `reports/pdf` | Ícones e troca de cores fixas pela nova paleta. |
| `tests/Feature/IdentidadeVisual1116Test.php` (novo) | Testes da seção 5.2. |

## 7. Roteiro de homologação

1. Faça um backup em **Proprietário → Backups**. Depois atualize pelo painel com `ws-financas-1.1.16.zip`: deve aparecer "Pacote válido: 1.1.15 → 1.1.16". Não há migração.
2. Após atualizar, recarregue a página com **Ctrl+F5** (no celular, feche e reabra a aba). Os arquivos de estilo têm versão no endereço, então o navegador deve buscar os novos sozinho.
3. Mesmo com o celular em modo escuro, o sistema deve abrir **claro**. Toque no botão de tema (lua ou sol) e confira o escuro. A escolha fica salva naquele navegador.
4. Abra o **Planejamento** e o **Resumo** nos dois temas e confira:
   - os valores dos cartões grandes e legíveis;
   - verde para receitas, vermelho para despesas, laranja para pendentes;
   - barra laranja a partir de 80% do orçamento e vermelha acima do limite.
5. No celular, abra e feche o menu ☰ e passe por todas as seções. Nenhum menu deve rolar de lado.
6. Confira o painel do proprietário, o login, o cadastro e a página inicial.
7. Faça um lançamento e uma consulta (painel e WhatsApp) para confirmar que nada do funcionamento mudou. As mensagens do WhatsApp não foram alteradas.
8. Se precisar voltar, use **Atualizações → Reverter**: volta à 1.1.15 sem apagar nada.

## 8. Limitações e observações

- A escolha do tema fica salva **no navegador** de cada aparelho, não na conta. Em outro aparelho, o sistema abre no claro até a pessoa escolher.
- As mensagens do WhatsApp e os relatórios por e-mail continuam com o mesmo texto e emojis. Só o relatório em PDF recebeu as novas cores.
- Os testes visuais automáticos foram feitos no Chromium, o motor do Chrome, do Edge e da maioria dos Android. Recursos usados também no Safari ou iPhone (`color-mix`, `container queries`) existem desde 2023. Em navegadores mais antigos, as cores de alguns contornos e o ajuste automático do tamanho dos números caem para um padrão legível.
- As fontes continuam vindo do Google Fonts, como antes. Se não carregarem, o sistema usa a fonte do aparelho.
