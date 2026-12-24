# O que depende de terceiros ou de você

Nada desta lista é programação que faltou.

| # | Pendência | Quem resolve | Se não resolver |
|---|---|---|---|
| 1 | Atualizar e conferir na HostGator. O teste foi em um servidor igual em pastas, não na sua conta | Você, com o manual | Não entra no ar |
| 2 | Receber um aviso (webhook) enviado pelo próprio Asaas para `https://facilitsaude.com.br/webhook/asaas`. O teste usou dados reais do Sandbox, mas o envio foi feito pelo roteiro de testes | Você, com uma compra no Sandbox | Pagamento só seria reconhecido na conciliação |
| 3 | Ligar **Split** e conferir as tarifas na conta Asaas de **produção** | Você e o Asaas | Repasse não divide |
| 4 | Parecer jurídico (`docs/JURIDICO.md`) | Advogado | Risco legal, sobretudo comissão e publicidade |
| 5 | Número oficial e modelos aprovados na **Meta** | Você | WhatsApp funciona por botão, com a mensagem pronta |
| 6 | Entrega real de e-mail (SPF e DKIM no cPanel) | Você | Código de confirmação e voucher podem cair no spam |
| 7 | Busca de CEP e distância (BrasilAPI e OpenStreetMap) no servidor real. Aqui a rede bloqueia esses serviços; o cálculo de distância foi testado com coordenadas gravadas | Conferir no primeiro cadastro | Pesquisa por estado, cidade e bairro continua |
| 8 | Lista de cidades do IBGE no cadastro. Mesmo bloqueio de rede aqui | Conferir no site | Campo de cidade vira digitação livre |
| 9 | Ler o QR com a câmera de um celular | Você | Existe o código digitável |
| 10 | Autorização do Ministério da Fazenda | Você | Sorteio segue bloqueado |
| 11 | Mercado Pago e Cielo: não há conta de testes conectada | Você, se for usar | Use só o Asaas |

## Os 73 registros da conciliação

**O que são, com a melhor evidência disponível:** pagamentos **fictícios** do Asaas Sandbox, criados nos testes de 22/12/2026.

- A conta Sandbox foi consultada em 24/12/2026. Havia **75 pagamentos aprovados com data de 22/12** e código de pedido da Facilit. Os números não são idênticos (73 e 75).
- Os testes usaram a **mesma conta Sandbox** do seu site, mas outros bancos de dados. Seu site encontra o pagamento no Asaas e não acha o pedido.
- Não vi o banco da sua hospedagem, então isto é uma conclusão forte, não uma prova.

**Confirme em 1 minuto:** *Admin → Conciliação*, dezembro de 2026. Devem estar como "sem pedido aqui" e com data de 22/12. Se algum tiver outra data ou for de **produção**, não marque: investigue. Os testes desta versão criaram outros pagamentos em 24/12, então o número pode **aumentar** ao conferir de novo.

**O que mudou:** cada registro guarda se é Sandbox ou produção. Dá para marcar todos de uma vez, com motivo. **Nada é apagado** e nada foi alterado na sua instalação.
