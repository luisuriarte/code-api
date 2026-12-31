# Manual de cobrança - Invoice Ninja e registro de evidência

**Data:** 2026-12-28  
**Público:** equipe de cobrança/comercial que opera o Invoice Ninja e registra a condição comercial no sistema próprio.  
**Domínio do Invoice Ninja:** `https://gestion.origen.ar` (domínio operacional informado pela equipe). Antes de enviar capturas ou habilitar chamadas HTTP reais, confirmar com o responsável que a configuração do ambiente aponta efetivamente para esse domínio.  
**Evidência:** `README-ENV.md`, `portal-clientes/Controllers/BillingController.php`, `portal-clientes/Services/EntitlementService.php`, `portal-clientes/Repositories/ContractRepository.php`, `src/Commercial/InvoiceNinjaClientProvisioner.php`, `docs/portal-clientes/informe-flujo-post-aceptacion-y-operacion-cliente.md`.

> **Como usar este manual:** cada captura é indicada **entre parênteses** no passo correspondente (**Captura COB-NN**): tela, o que deve ser visto e legenda sugerida. As capturas são do **sistema externo Invoice Ninja**, exceto as que indicam o Portal do cliente. Usar dados fictícios ou ocultar razão social, CUIT/CNPJ, valores e links mágicos reais.

## 1. Fonte da verdade e limites da integração

- **O Invoice Ninja é a fonte comercial:** clientes, orçamentos, faturas, cobranças, saldo e vencimento ficam lá.
- **O sistema próprio não guarda valores, orçamentos, faturas nem pagamentos:** guarda apenas referências externas opacas, estado da verificação manual e habilitações técnicas.
- **Não há sincronização automática de pagamentos nem webhooks.** "Estar em dia" é consultado no Invoice Ninja; depois um superadmin registra a verificação no Portal do cliente.
- A escrita automática de clientes no Invoice Ninja está **desligada por padrão**: aprovar uma solicitação na área **Operações** do site `https://med.origen.ar` **não** cria um cliente externo enquanto essa opção estiver desligada, e **não** reverte a aprovação local.

---

## 2. Cliente no Invoice Ninja

1. Identificar primeiro a organização do cliente. Em `https://med.origen.ar`, clicar no botão **Gestão** no canto superior direito: abre a tela **Acesso ao painel**, onde se informa **E-mail** e **Senha** e se clica em **Entrar** (sessão com `commercial.link.read` ou `commercial.link.manage`). No menu lateral clicar em **Operações**, depois em **Comercial** (abre **Identidade comercial e vínculos**), e na tabela **Organizações técnicas** clicar no link **Detalhes** da linha. **Não** entrar em **Organizações** do menu geral: ali estão as organizações de colaboradores editoriais, não as do Portal do cliente.
2. Em `https://gestion.origen.ar` (Invoice Ninja), buscar o cliente por identificador fiscal, razão social ou contato.
3. Se existir e for único, anotar o identificador opaco do cliente para vinculá-lo na ficha comercial da organização (em **Operações → Comercial → Detalhes**), usando o cartão **Vincular manualmente** (requer `commercial.link.manage`). Se houver ambiguidade, não criar duplicado: resolver em **Coincidências pendentes** (ver `manual-operador-operaciones.md`).
4. Se não existir, criá-lo no Invoice Ninja (ou habilitar explicitamente a escrita no Invoice Ninja após aprovar a solicitação comercial).

(**Captura COB-01**: ficha do cliente em `https://gestion.origen.ar`; mostrar razão social, identificador fiscal, contato, estado e portal do cliente; legenda sugerida: *«Invoice Ninja: fonte da verdade comercial. O vínculo com o sistema próprio usa apenas o identificador opaco do cliente.»*; ocultar CUIT/CNPJ e contato real)

---

## 3. Orçamento

1. Em `https://gestion.origen.ar`, criar ou emitir o orçamento com os itens acordados na solicitação comercial aprovada.
2. Ao criar o contrato no Portal do cliente (**Portal do Cliente** → **Entrar** como superadmin → **Meus serviços** → **Painel do operador da Origen Salud** → "Registrar contrato verificado"), carregar apenas a **Referência externa de cliente** e a **Referência externa de item**; **não** copiar o valor.
3. Confirmar a aceitação do orçamento no Invoice Ninja antes de emitir a fatura. O Portal do cliente **não gera orçamentos** automaticamente.

(**Captura COB-02**: orçamento no Invoice Ninja com estado aceito; mostrar número ou referência, cliente, itens e estado; legenda sugerida: *«Orçamento comercial aceito no Invoice Ninja; o sistema próprio conserva apenas referências externas, sem valores.»*)

---

## 4. Fatura e cobrança

1. Emitir a fatura a partir do orçamento aceito em `https://gestion.origen.ar`.
2. Registrar a cobrança (total ou parcial, conforme a condição acordada) no Invoice Ninja e verificar que a fatura fique marcada como paga.
3. Consultar o estado "em dia", saldo e vencimentos **no Invoice Ninja**: nenhum pagamento atualiza automaticamente o sistema próprio.

(**Captura COB-03**: fatura cobrada de um cliente no Invoice Ninja (`https://gestion.origen.ar`); mostrar o número da fatura, o cliente, o estado pago e a data de cobrança registrada; legenda sugerida: *«A cobrança e os vencimentos são consultados no Invoice Ninja; não são sincronizados nem armazenados no sistema próprio.»*; ocultar CUIT/CNPJ, e-mails e valores reais)

---

## 5. Registrar a evidência no sistema próprio

Após confirmar a cobrança no Invoice Ninja, um **superadmin ativo** entra em `https://med.origen.ar` clicando no botão **Portal do Cliente** no canto superior direito; na tela **Entrar no portal do cliente** preenche **E-mail** e **Senha** e clica em **Entrar**. Depois clica em **Meus serviços** no menu lateral e desce até o bloco **Painel do operador da Origen Salud** (ver `manual-administrador-portal-clientes.md`):

1. **Verificar pagamento confirmado:** informar o ID do contrato e clicar em **Registrar verificação**. Marca o contrato como ativo e com pagamento confirmado, guarda quem verificou e quando, e audita a ação.
2. **Habilitar serviço:** na tabela **Habilitações pendentes** clicar em **Habilitar**. Só funciona se o contrato estiver verificado e vigente; caso contrário, o sistema avisa que o pagamento confirmado ainda não foi verificado.
3. **Suspender ou revogar:** em **Habilitações registradas**, conforme o caso. Como não há aviso automático de vencimentos, o controle de vigências é manual.

> **Evidência recomendada para auditoria:** número da fatura ou recibo do Invoice Ninja e data da cobrança na nota comercial interna; o contrato e a habilitação do sistema próprio **não** armazenam valores.

(**Captura COB-04**: resultado de **Registrar verificação** no bloco **Painel do operador da Origen Salud** de **Meus serviços** no Portal do cliente; mostrar a mensagem de sucesso "Pagamento confirmado verificado. Ainda é necessária a decisão técnica de habilitação." e o cartão **Verificar pagamento confirmado**; legenda sugerida: *«A verificação manual do pagamento confirmado é registrada no painel do operador antes de habilitar o serviço.»*; ocultar identificadores reais)

### 5.1 Link para o portal de faturamento do cliente
- No Portal do cliente, a opção **Faturamento e pagamentos** mostra o botão **Abrir portal de faturamento**: se a organização estiver vinculada e o Invoice Ninja devolver um identificador de contato válido, gera um link direto; se não estiver vinculada ou a empresa exigir senha, abre a URL geral configurada e mostra o aviso correspondente.

---

## 6. Checklist de fechamento da cobrança

- [ ] Cliente único identificado em `https://gestion.origen.ar` (sem duplicados nem coincidências ambíguas pendentes).
- [ ] Orçamento aceito e fatura emitida/cobrada no Invoice Ninja.
- [ ] Referências externas de cliente e item registradas no contrato do sistema próprio, sem valores.
- [ ] Verificação manual de pagamento realizada por superadmin em **Meus serviços**.
- [ ] Habilitação ativa e vigências verificadas.
- [ ] Se uma solicitação foi aprovada com a escrita no Invoice Ninja desligada, a criação ou o vínculo externo foi coordenado manualmente.
- [ ] Capturas sem CUIT/CNPJ, valores, e-mails nem links mágicos reais.
