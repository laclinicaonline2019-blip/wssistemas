# Relatório — 1.1.9: IA com vários fornecedores, planos com e sem IA, consultor e centros de custo · WS Finanças em Dia

**Data:** 01/12/2026 · Feito e testado em ambiente isolado. Homologação e produção **não** foram alteradas.

## 1. O que mudou

| Área | Como ficou |
|---|---|
| **Fornecedores de IA** | Groq, OpenAI, Google Gemini, Anthropic Claude e DeepSeek. Sem bibliotecas novas (funciona na HostGator sem Terminal). Groq pronto para `openai/gpt-oss-20b`. |
| **Painel do proprietário → Inteligência Artificial** | Liga/desliga a IA; por fornecedor: ativo, chave (criptografada, só "••••ab12" aparece), modelo (sugestões ou nome livre), preços por milhão de tokens, **Testar conexão**; principal e secundário; cotação do dólar; teto diário opcional; consumo do mês por fornecedor/modelo (chamadas, erros, reserva, tokens, tempo, custo estimado), por funcionalidade e por cliente; últimos erros (código, sem conteúdo). Troca de fornecedor sem editar código ou `.env`. |
| **Proteções** | Principal falhou (fora do ar, 429, demora, chave recusada) → secundário. Falhas seguidas pausam o fornecedor por alguns minutos (429: pelo tempo pedido). Tempo máximo de espera, sem novas tentativas no mesmo fornecedor. Sem fornecedor: o sistema responde pelas regras, sem erro ao cliente. |
| **Planos com IA e sem IA** | Cada plano pode ter **dois preços** (sem IA e com IA), escolhidos no cadastro e em *Assinatura* (troca só com autorização). **Plano grátis**: preço zero, ativo direto, **sem cobrança no Asaas** e sem vencer. **Sem limite de uso de IA** por cliente (consumo acompanhado no painel). Planos antigos com "IA incluída" continuam iguais. |
| **WhatsApp — consultor** | "Onde posso economizar?", "Como reduzir minhas despesas?", "Quais são meus maiores gastos?", "Compare minhas despesas dos últimos três meses", "Como melhorar a saúde financeira da minha empresa?" — antes caíam em "contas a pagar"; agora têm resposta própria, **por entidade** (pergunta qual, se houver mais de uma). **Números calculados pelo sistema** para todos os planos; nos planos com IA, um parágrafo "🤖 Orientação" escrito pela IA a partir só dos totais (texto com número inventado é descartado). Comandos simples (lançar, saldo, relatórios, aprovação) continuam **sem IA**. |
| **Centros de custo** | "criar centro de custo Obra 15" (administrador/gestor) — reconhecido no lançamento seguinte. "250 combustível centro de custo Obra 15" (ou "cc Obra 15"): centro que **não existe** → "Não existe o centro de custo… Posso lançar em **Despesas gerais**?" (1 = Despesas gerais, 2 = criar e lançar, ou um centro existente). Funcionário restrito só vê os centros permitidos. Nomes reconhecidos sem acento e no singular/plural ("veiculo" → "Veículos"). |
| **Política de Privacidade** | Nova seção 3.1 (fornecedores, países, o que é enviado, mascaramento, transferência internacional — LGPD art. 33). **Revisar com o jurídico.** |

## 2. Segurança e LGPD
* Chaves no banco **criptografadas** (APP_KEY); nunca exibidas inteiras, nunca nos logs, na auditoria ou em e-mails (a proteção de credenciais da 1.1.5 passou a conferir também essas chaves).
* Enviado aos fornecedores: texto da mensagem com **CPF, CNPJ, e-mails e telefones mascarados**; a pessoa física vai como "Pessoal"; nas orientações, **só totais** por categoria/mês (sem descrições, nomes, documentos).
* Isolamento por cliente, CPF/CNPJ e permissões do funcionário mantido (o consultor só usa as entidades que aquele número/usuário pode ver). A IA não lança nem altera nada sem confirmação.
* Registros de uso **sem o conteúdo** das mensagens; incluídos na eliminação de dados (LGPD).

## 3. Banco e atualização
* Migração **aditiva**: 4 tabelas novas (`ai_providers`, `ai_usage_logs`, `plan_ai_prices`, `subscription_ai`); **nenhuma coluna nova** em tabelas existentes. Tabelas novas nos backups e mantidas numa reversão.
* Sem configuração no painel, continua valendo a chave da Anthropic do `.env` (como na 1.1.8).

## 4. Testes
**Automatizados:** 157 por banco (11 novos em `IaMultiFornecedorTest`) — SQLite 153 aprovados/4 pulados; MariaDB 10.11, MySQL 8.0 e Percona 5.7 156 aprovados/1 pulado (os pulados dependem de recursos de outro banco). Fornecedores simulados no ponto de rede (nenhuma chamada real): formato de cada API (endereço, cabeçalho de chave, modelo, JSON, `reasoning_effort` do gpt-oss), mascaramento, custo; reserva no 429, pausa automática, IA desligada; painel (chave cifrada no banco, máscara, teste OK e com chave errada sem vazar a chave, manter/substituir/remover, auditoria íntegra); planos com/sem IA no cadastro e na troca com autorização; plano grátis sem fatura e sem vencer em 90 dias; as 5 perguntas por regras (sem IA, nenhuma chamada externa) com os números certos; com IA: orientação só com totais e número inventado descartado; funcionário restrito; centros de custo (Despesas gerais, criar, reconhecer, restrito); migração idempotente e compatibilidade com o `.env`.

**Ponta a ponta (Apache + Percona 5.7, pelo painel):** log `e2e-1.1.9.log`.

| Etapa | Resultado |
|---|---|
| Atualização 1.1.8 → 1.1.9 | concluída; 4 tabelas novas; nenhuma coluna nova; auditoria anterior 194/194 idêntica; dados inalterados |
| Inteligência Artificial | 5 fornecedores na tela; chave salva **cifrada** e exibida só como ••••AbCd; "Testar conexão" sem internet neste ambiente → "Falhou — sem resposta do fornecedor" em 57 ms, registrado como erro |
| Planos | Profissional "sem IA R$ 69,90 / com IA R$ 99,90"; plano Grátis criado; cadastro no Grátis com IA → ativo, R$ 0, **sem Asaas** |
| WhatsApp — consultor | as perguntas responderam com números do sistema; a IA (sem internet) falhou e foi **pausada** sozinha após 3 falhas, sem erro nem demora para o cliente |
| WhatsApp — centros de custo | "Obra 77" inexistente → pergunta; SIM → Despesas gerais; "2" → criou Obra 77 e lançou; "criar centro de custo Galpão Norte" → reconhecido em "galpao norte"; pergunta normal oferece "0 - Despesas gerais" |
| Auditoria | íntegra (221) |
| Reversão para 1.1.8 | concluída; tabelas da IA mantidas; **backup da 1.1.8 conferido OK**; auditoria íntegra também pela 1.1.8; WhatsApp funcionando |
| Reaplicar 1.1.9 | concluída; Groq e preço com IA preservados; auditoria íntegra (231) |

**O teste real com a sua chave da Groq** é feito por você na homologação ("Testar conexão" deve mostrar "OK — openai/gpt-oss-20b respondeu em … ms").

## 5. Instalação na homologação (após sua autorização)
1. Enviar `ws-financas-1.1.9.zip` para `storage/app/updates/pacotes`; conferir o SHA-256 (`ws-financas-1.1.9.zip.sha256`).
2. *Atualizações → Analisar → Iniciar* (aceita a partir da 1.1.1). Não é preciso editar o `.env`.
3. *Inteligência Artificial*: Groq → Ativo, chave, modelo `openai/gpt-oss-20b`, preços (groq.com/pricing) → Salvar → **Testar conexão**. Configuração geral: principal Groq → Salvar.
4. *Planos e preços*: defina os preços **com IA** e crie os planos grátis.
5. Siga `docs/HOMOLOGACAO.md` → "Atualização 1.1.9".

## 6. Reversão
*Atualizações → Reverter* (modo código). As tabelas novas ficam guardadas; a 1.1.8 volta a usar a Anthropic do `.env` (se houver) e ignora os preços com IA. Reaplicar a 1.1.9 recupera tudo (configuração da IA, chaves e preços).
