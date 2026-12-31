# Manual do administrador - Portal do cliente

**Data:** 2026-12-28  
**Público:** superadmin ativo no Portal do cliente (registro `os_customer.operator`) e pessoal autorizado para provisionar organizações de clientes.  
**Site de entrada:** na página inicial de `https://med.origen.ar`, botão no canto superior direito **Portal do Cliente** → tela **Entrar no portal do cliente** → iniciar sessão com conta de superadmin (**E-mail**, **Senha**, botão **Entrar**).  
**Evidência:** telas de operador do portal do cliente para serviços, membros e autenticação, e o script autorizado de provisionamento de organizações clientes.

> **Como usar este manual:** cada captura é indicada **entre parênteses** no passo correspondente (**Captura PADM-NN**): tela, o que deve ser visto e legenda sugerida. Usar ambiente de teste ou dados fictícios; ocultar CUITs, e-mails e referências externas reais. Capturar antes e depois de cada ativação ou mudança de estado.

## Princípio-chave

**Não existe autorregistro de organizações nem habilitação automática por fatura ou webhook.** O cadastro da organização no Portal do cliente, a verificação da condição comercial (pagamento confirmado) e a ativação da habilitação técnica são **três atos manuais e distintos**, registrados com ator e auditados.

---

## 1. Cadastro da organização cliente no Portal do cliente

**Não existe nenhuma tela para criar uma organização cliente.** Na página inicial de `https://med.origen.ar`, o botão no canto superior direito **Gestão** abre a tela **Acesso ao painel** do sistema interno (botão **Entrar**), e sua opção **Organizações** cria organizações de **colaboradores** editoriais: **não** cria organizações do Portal do cliente, e não há sincronização entre os dois espaços. Dentro do Portal do cliente, a opção **Minha organização** apenas altera a organização ativa e atualiza seus dados visíveis.

O cadastro de uma organização cliente é um **provisionamento manual e autorizado** na base isolada `origen_codes_portal_clientes` (esquema `os_customer`), com o script autorizado de provisionamento (testar antes em `origen_codes_portal_clientes_test` com dados fictícios; não executar SQL em produção sem autorização):

1. Gerar um token opaco (64 hex) com `bin2hex(random_bytes(32))` e calcular seu hash SHA-256. **O token em texto claro nunca é armazenado nem registrado em log**: é enviado apenas por e-mail ao responsável.
2. Executar o script com `psql -v` passando o código, razão social, nome de exibição e e-mail do responsável, junto com o hash do token e seu vencimento. Cria a organização ativa e seu convite com a função `organization_owner` dentro de uma transação com proteção do nome da base.
3. Enviar ao responsável, pelo canal autorizado, o link de convite ao Portal do cliente (`https://med.origen.ar`), sem expor o token na captura.
4. O responsável abre esse link: abre-se a tela **Aceitar convite** do Portal do cliente, com o texto "Você foi convidado para entrar em %organization%." e o **E-mail convidado**. Preenche **Nome completo** e **Nova senha** (mínimo de 12 caracteres) e clica em **Aceitar convite**. O sistema cria seu usuário e sua associação com a função `organization_owner`, marca o convite como aceito e registra a auditoria. **Não inicia sessão automaticamente:** redireciona para a tela de entrada com o aviso "Convite aceito. Entre com sua senha."
5. Só então, na página inicial de `https://med.origen.ar`, clica no botão no canto superior direito **Portal do Cliente**; na tela **Entrar no portal do cliente** preenche **E-mail** e **Senha** e clica em **Entrar**. Já dentro, no menu lateral clica em **Usuários e permissões** e, em **Convidar membro**, convida o restante da equipe.

(**Captura PADM-01**: tela **Aceitar convite** do Portal do cliente aberta a partir do link do e-mail; mostrar a organização convidada no texto de boas-vindas, o e-mail convidado (fictício ou oculto), os campos **Nome completo** e **Nova senha** sem revelar senha e o botão **Aceitar convite**; legenda sugerida: *«Cadastro autorizado do primeiro responsável da organização cliente por convite: define sua senha e depois entra manualmente no portal.»*; ocultar token, CUIT/CNPJ e e-mail real)

### 1.1 Diferença em relação ao painel "Gestão" (colaboradores)
- Em `https://med.origen.ar`, botão **Gestão** → tela **Acesso ao painel** (botão **Entrar**) → **Organizações** e **Convites** gerenciam **organizações e colaboradores** de catálogos/UVR, com funções e permissões por catálogo; ver `manual-colaboradores-codigos-descripciones-uvr-admin.md`.
- Em **Portal do Cliente → Usuários e permissões** gerenciam-se **usuários de uma organização cliente**: convidar, alterar função e revogar. As funções atribuíveis nessa tela são `organization_admin`, `technical_admin`, `developer` e `viewer`; `organization_owner` é atribuído apenas no provisionamento inicial.

---

## 2. Registro do contrato e verificação da condição comercial

Na página inicial de `https://med.origen.ar`, clique no botão no canto superior direito **Portal do Cliente**, entre em **Entrar no portal do cliente** com **E-mail**, **Senha** e o botão **Entrar** (conta de superadmin), e no menu lateral clique em **Meus serviços** (tela "Serviços e habilitações"). Ao descer até o final aparece o bloco **Painel do operador da Origen Salud**. Todas as escritas exigem ser superadmin ativo do portal e são auditadas.

### 2.1 Registrar contrato
No bloco **Painel do operador da Origen Salud**, formulário **Registrar contrato verificado**:
- Selecione a **Organização**, informe a **Referência externa de cliente** (identificador do cliente no Invoice Ninja) e a **Referência externa de item**.
- Clique em **Criar contrato**. Ele fica em estado pendente e com condição de pagamento confirmado a verificar; **não armazena valores**.
- A verificação de pagamento e a ativação posterior consultam a vigência do contrato.

(**Captura PADM-02**: Portal do cliente → **Meus serviços** → bloco **Painel do operador da Origen Salud**, cartão "Registrar contrato verificado"; mostrar o seletor de Organização, Referência externa de cliente, Referência externa de item e o botão "Criar contrato"; legenda sugerida: *«Registro do contrato com referências externas opacas; o sistema próprio não guarda preços nem valores.»*)

### 2.2 Verificar pagamento / condição comercial
Na mesma tela, cartão **Verificar pagamento confirmado**:
1. Confirmar **no Invoice Ninja** (`https://gestion.origen.ar`) que o orçamento ou a fatura foi cobrado e que a organização está em dia (ver `manual-cobranza-invoice-ninja.md`).
2. Informar o **ID de contrato** e clicar em **Registrar verificação**. Só se verifica um contrato pendente não verificado: passa para estado ativo e condição "pagamento confirmado", e registra quem verificou e quando. A mensagem de sucesso é "Pagamento confirmado verificado. Ainda é necessária a decisão técnica de habilitação."
3. Se o contrato já foi verificado ou não estiver pendente, a operação falha e fica auditada sem duplicar a marca.

(**Captura PADM-03**: cartão **Verificar pagamento confirmado** do bloco **Painel do operador da Origen Salud** após clicar em **Registrar verificação**; mostrar o campo **ID de contrato**, o botão **Registrar verificação** e a mensagem de sucesso "Pagamento confirmado verificado. Ainda é necessária a decisão técnica de habilitação."; legenda sugerida: *«Verificação manual da condição comercial com evidência externa; fica registrado quem verificou e quando, sem valores.»*)

---

## 3. Habilitação e ativação técnica

### 3.1 Criar habilitação pendente
Em **Meus serviços** → **Painel do operador da Origen Salud**, formulário **Criar habilitação pendente**:
- Selecione **Organização**, o serviço no menu suspenso **Serviço**, o **ID de contrato** (obrigatório) e, se aplicável, o **ID da solicitação (opcional)**, e clique em **Criar habilitação**.
- Valida que a organização esteja ativa, o serviço disponível e que o contrato pertença a essa organização. Cria a habilitação no estado **Pendente de habilitação** e ela aparece na tabela **Habilitações pendentes** (mensagem "Habilitação criada em estado pendente.").

### 3.2 Habilitar
Na tabela **Habilitações pendentes**, clique em **Habilitar**:
- Exige superadmin, que a habilitação esteja pendente e que o contrato tenha pagamento verificado e vigente.
- Se faltar a verificação de pagamento, o sistema bloqueia com o aviso exato `Não é possível habilitar: o pagamento confirmado ainda não foi verificado.` e registra na auditoria.
- Se já existir uma habilitação ativa para a mesma organização e serviço, a ativação falha. Ao habilitar com sucesso aparece "Serviço habilitado." e a habilitação passa para o estado **Habilitado**, listada em **Habilitações registradas** (de onde se usa **Suspender** ou **Revogar**, explicado no §3.3).

(**Captura PADM-04**: tabela **Habilitações pendentes** do bloco **Painel do operador da Origen Salud** em **Meus serviços**; mostrar a linha com identificador, organização, serviço, contrato, estado **Pendente de habilitação** e o botão **Habilitar**; legenda sugerida: *«Ativação técnica manual após pagamento verificado: em Habilitações pendentes clica-se em Habilitar; a condição comercial e a decisão técnica são atos separados.»*)

### 3.3 Suspensão, revogação e vencimento
Em **Habilitações registradas** no mesmo bloco:
- **Suspender**: permite suspender uma habilitação vigente conforme as transições permitidas.
- **Revogar**: deixa em estado revogado (estado final).
- **Vencimento**: existe no serviço e na base, mas **não tem botão** nesta tela; é aplicado de forma administrativa com motivo.

**Vencimentos:**
- O contrato valida suas datas de vigência ao verificar pagamento, ao habilitar e ao resolver o acesso.
- A habilitação tem data de vencimento exibida na listagem e validada ao resolver acessos.

> **Sem automação:** não há tarefa programada nem aviso automático de vencimento de contrato, habilitação ou cota, nem sincronização de pagamentos a partir do Invoice Ninja. "Estar em dia" é consultado no Invoice Ninja; o acesso técnico é verificado no Portal do cliente. O vencimento da chave demo é validado em cada chamada à API.

---

## 4. Verificação posterior e problemas frequentes

| Sintoma | Causa provável | Ação |
|---|---|---|
| Não aparece "Painel do operador da Origen Salud" | O usuário não é superadmin ativo do Portal do cliente | Verificar se a conta tem acesso de superadmin; o painel não é exibido nem aceita ações de outro usuário |
| `Não é possível habilitar: o pagamento confirmado ainda não foi verificado.` | Contrato sem verificação de pagamento ou fora da vigência | Confirmar cobrança no Invoice Ninja e clicar em **Registrar verificação** no cartão **Verificar pagamento confirmado** com o **ID de contrato** antes de **Habilitar** |
| "Não foi possível verificar o pagamento" | Contrato já verificado ou não pendente | Não tentar novamente; revisar o contrato vigente na tabela |
| O cliente não vê seus acessos | Habilitação pendente, suspensa, revogada ou vencida | Revisar estado e vigência em **Meus serviços**; habilitar ou renovar contrato conforme o caso |
| A organização não aparece em **Minha organização** | Falta o provisionamento no Portal do cliente ou o responsável ainda não aceitou o convite | Provisionar com o script autorizado de provisionamento e fazer com que o responsável aceite o link recebido por e-mail |
