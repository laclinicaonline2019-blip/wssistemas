# Marketing com agentes de IA (Fase 21)

Menu **Marketing**. Cada empresa tem o próprio perfil, campanhas, fotos, resultados, limite e chave de IA.
Nenhuma empresa vê os dados de outra e nenhum dado de paciente é enviado à IA.

## Fluxo

1. **Perfil da empresa**: o que divulga, público, região, diferenciais, concorrentes, identificação obrigatória.
2. **Nova campanha**: objetivo, canais, verba e datas.
3. Seis agentes trabalham em sequência, cada um lendo as entregas anteriores:
   `concorrentes` (com pesquisa na web e fontes) → `copy` → `criativos` → `video` → `trafego` → `organizador`.
4. **Revisão**: editar, pedir ajuste a um agente, aprovar ou reprovar.
5. **Aprovado**: libera os textos e a geração do vídeo. A empresa publica e marca como divulgada.
6. **Resultados**: a empresa informa os números e o agente `resultados` sugere ajustes.

**O sistema não publica nas redes nem gasta verba.** Não há conexão com as contas do Meta Ads ou Google Ads.

## Aprovação

- Permissões: `marketing.visualizar`, `marketing.gerenciar`, `marketing.aprovar`. Por padrão só o Administrador
  da empresa aprova; o Administrador da filial cria e edita.
- A aprovação grava o SHA-256 do conteúdo exato (textos, vídeo, fotos, verba, canais e datas), quem aprovou e quando.
  Se algo mudou depois que a tela foi aberta, a aprovação é recusada. Depois de aprovado, nada é editável, e o
  download é bloqueado se o conteúdo não bater com o aprovado. Tudo vai para a auditoria.
- O sistema alerta expressões de risco na publicidade de saúde. É um apoio: não substitui a conferência das regras do
  conselho profissional.

## Vídeo sem aparecer

Textos animados, fotos da empresa (opcional) e narração por voz de IA. O vídeo é montado e gravado **no navegador**
(não exige nada no servidor): vertical, quadrado ou horizontal. Use Chrome ou Edge atualizado, que gravam MP4;
em navegadores sem MP4 sai WebM, que o Instagram não aceita. A aba precisa ficar visível durante a gravação.

Narração: usa a OpenAI (`Atendimento IA → Chave da OpenAI para áudio`, ou `OPENAI_API_KEY`). Sem chave, o vídeo sai
sem voz. O último quadro informa que a voz é gerada por IA.

## Configuração

Usa o provedor e a chave de **Atendimento IA** (funciona mesmo com a recepcionista desligada).

| `.env` | Padrão | Para quê |
|---|---|---|
| `MARKETING_DAILY_AI_CALLS` | 60 | chamadas à IA por empresa/dia (uma campanha usa 6, mais 1 por cena narrada) |
| `MARKETING_WEB_SEARCHES` | 6 | buscas na web por pesquisa de concorrentes (Claude) |
| `MARKETING_TTS_MODEL` / `MARKETING_TTS_VOICE` | `gpt-4o-mini-tts` / `nova` | voz da narração |

Instalação existente: `php artisan migrate --force` e `php artisan aivexa:permissions:sync --roles`. Perfis personalizados
recebem as permissões em **Perfis de acesso**. Os agentes rodam na fila (cron `schedule:run`): se o cron parar, a
campanha fica em "Agentes trabalhando" e aparece "Continuar de onde parou" depois de 15 minutos.
