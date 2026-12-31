# Manual do operador - Operações comerciais

**Data:** 2026-12-28  
**Público:** equipe interna de Operações com conta habilitada no painel de Administração do site e permissões comerciais atribuídas.  
**Site de entrada:** `https://med.origen.ar` → botão **Gestão** no canto superior direito → tela **Acesso ao painel** → no menu lateral, opção **Operações**.  
**Evidência:** `CommercialOperationsController.php`, `src/Commercial/{ServiceRequestLifecycle,CommercialLinkService,InvoiceNinjaClientProvisioner}.php`, views `commercial` de Operações, `Rbac.php`, `fase3_comercial_permisos.sql`, `README-ENV.md`.

> **Como usar este manual:** cada captura é indicada entre parênteses no passo correspondente (**Captura OPS-NN**): tela, o que deve ser visto e legenda sugerida. Mostre sempre a URL visível na barra de endereços do navegador e o cabeçalho da tela, sem digitar caminhos técnicos: chega-se usando os botões e menus indicados. Use ambiente de teste ou dados fictícios; oculte CUITs, e-mails pessoais, tokens e chaves. Nas aprovações, capture o estado **antes** e **depois**.

## 1. Entrada na área, permissões e separação de fluxos

1. Abra `https://med.origen.ar` e clique no botão **Gestão** no canto superior direito.
2. Na tela **Acesso ao painel**, informe seu **E-mail** e sua **Senha** e clique em **Entrar**. Se você não lembra a senha, use o link **Esqueci minha senha** e siga o e-mail de redefinição (link de uso único).
3. Já dentro do painel, no menu lateral esquerdo clique em **Operações** (abaixo de **Painel de administração** e acima de **Gestão UVR**). Se você não vê **Operações**, sua conta não tem a permissão `commercial.link.read`.
4. Se o seu usuário pertence a mais de uma organização interna, na barra superior você verá um menu suspenso de contexto ao lado do botão **Trocar**: escolha a organização correspondente antes de operar.

Ao entrar em **Operações**, a marca lateral muda para **Operações** e o menu oferece três opções:

- **Comercial:** vínculos entre organizações técnicas e clientes do Invoice Ninja (`commercial.link.read`).
- **Solicitações de serviços:** caixa de solicitações comerciais autenticadas (`commercial.request.review`).
- **Painel de administração:** volta ao painel geral de gestão de catálogos e colaboradores.

**Permissões exatas (importante):**

| Permissão | O que habilita |
|---|---|
| `commercial.link.read` | Ver **Comercial**, abrir a ficha de uma organização e clicar em **Consultar clientes** no Invoice Ninja. Não é suficiente para salvar alterações. |
| `commercial.link.manage` | **Salvar chave fiscal**, **Vincular manualmente**, **Desvincular** e **Resolver** coincidências pendentes. Os formulários podem aparecer na tela, mas se o usuário tiver apenas leitura o servidor rejeita o envio com erro de acesso negado. |
| `commercial.request.review` | Ver **Solicitações de serviços**, abrir o detalhe e a **Pré-visualização em PDF**, **Alterar estado**, **Pedir informações** e salvar **Nota interna**. |

As três permissões são concedidas por padrão ao papel **Superadministrador** (`superadmin`). Um colaborador com papéis editoriais habituais (**Colaborador**, **Editor**, **Revisor**, **Publicador**, **Administrador de catálogos**) **não** entra em Operações a menos que um administrador atribua essas permissões na base. A permissão é sempre validada no servidor.

**Separação de fluxos:**

- **Gerenciado aqui:** as solicitações comerciais de usuários já autenticados no Portal do cliente (`os_customer.service_request`, com referência `SR-...`), enviadas a partir de **Portal do Cliente → Meus serviços**.
- **Não aparece aqui:** as solicitações públicas sem conta (`os_customer.public_service_request`), incluindo as da demo da API. O acompanhamento está na §6.
- **Esta área não gerencia clientes nem cobranças:** o Invoice Ninja (`https://gestion.origen.ar`) é a fonte da verdade comercial. Operações apenas consulta, guarda o identificador opaco do cliente vinculado, decide coincidências e revisa solicitações: não copia preços, faturas nem pagamentos.
- **Criação automática de clientes no Invoice Ninja ao aprovar:** está **desligada por padrão** (`INVOICE_NINJA_WRITE_ENABLED=false`, ver §5).

---

## 2. Painel de vínculos comerciais (menu **Comercial**)

Em **Operações**, clique em **Comercial** no menu lateral. Abre-se a tela **Identidade comercial e vínculos**, com o texto explicativo "O Invoice Ninja é a fonte da verdade comercial..." e um selo de **Modo de consulta** que indica se o conector está em **HTTP somente leitura** ou em **Simulação (sem chamadas HTTP)**.

1. Em **Buscar organização técnica**, digite o nome ou parte da razão social e clique em **Buscar**.
2. Na tabela **Organizações técnicas**, revise as colunas **Organização**, **CUIT / chave fiscal**, **Estado** e **Ações**. Para abrir a ficha, clique no link **Detalhes** da coluna **Ações**.
3. Mais abaixo está o cartão **Coincidências pendentes** (colunas `#`, **Organização**, **Critério** e **Ações**). Se houver casos, o link **Resolver** leva diretamente para a ficha dessa organização.

(**Captura OPS-01**: tela **Comercial** ("Identidade comercial e vínculos") dentro da área **Operações**; mostrar o menu lateral de Operações, o cabeçalho com o selo de Modo de consulta, o buscador **Buscar organização técnica** e a tabela **Organizações técnicas** com suas colunas e links **Detalhes**; legenda sugerida: *«Área interna de Operações, opção Comercial: organizações técnicas do Portal do cliente e seu estado de vínculo comercial.»*; ocultar CUITs reais)

### 2.1 Ficha da organização e vínculo com o Invoice Ninja

Ao clicar em **Detalhes** em uma organização, abre-se **Detalhe comercial da organização**. No topo, o cabeçalho mostra o nome da organização, **CUIT / chave fiscal**, **Estado** e **Cliente vinculado** (o identificador opaco do cliente no Invoice Ninja, ou a legenda **Sem vínculo ativo**).

1. **Revisar ou corrigir a chave fiscal (requer `commercial.link.manage`):** no cartão **CUIT, CUIL ou chave fiscal**, preencha o número, escolha o **Tipo de identificador** (**CUIT argentino**, **CUIL argentino**, **Identificador estrangeiro** ou **Sem verificar** - CUIT e CUIL validam dígito verificador; o e-mail nunca identifica o cliente) e escreva um **Motivo** obrigatório. Clique em **Salvar chave fiscal**.
2. **Buscar no Invoice Ninja (requer `commercial.link.read`):** no cartão **Buscar cliente no Invoice Ninja**, verifique os campos **CUIT, CUIL ou chave fiscal** e **Razão social no Invoice Ninja**, adicione **E-mails complementares** se necessário e clique em **Consultar clientes**. A busca apenas consulta: não cria nem modifica clientes no Invoice Ninja.
3. Revise a tabela **Candidatos** que aparece abaixo (ID do cliente no Invoice Ninja, **Critério** pelo qual coincidiu e identificador fiscal do candidato).
4. **Vincular manualmente (requer `commercial.link.manage`):** se a organização ainda não tem vínculo ativo, preencha no cartão **Vincular manualmente** o **ID do cliente no Invoice Ninja** escolhido, o **Critério** (`manual`, `tax_id`, `legal_name` ou `contact`), a **Confiança** (`manual`, `probable` ou `exact`) e um **Motivo**. Clique em **Vincular manualmente**. Verifique que o cabeçalho passe a mostrar **Cliente vinculado**.
5. Se já existir um vínculo ativo e estiver errado, no lugar do formulário de alta aparece o cartão **Desvincular**: escreva o **Motivo do desvínculo** e clique em **Desvincular** antes de vincular novamente.

No final da ficha, **Histórico comercial** e **Auditoria técnica comercial** registram cada operação com data, operação, ator e resultado.

(**Captura OPS-02**: ficha da organização aberta a partir de **Comercial**, após clicar em **Consultar clientes**; mostrar o cabeçalho com o nome e o estado **Sem vínculo ativo** ou **Cliente vinculado**, a tabela **Candidatos** e o cartão **Vincular manualmente** com seus campos e seu botão; legenda sugerida: *«Vínculo entre a organização técnica e o cliente do Invoice Ninja: vincula-se apenas o identificador opaco, nunca preços ou faturas.»*; ocultar CUIT e e-mails reais)

### 2.2 Resolução humana de coincidências ambíguas

Quando o sistema detecta mais de um candidato plausível (`needs_review`), **não cria nem vincula nada por conta própria**: deixa o caso pendente para decisão humana. Ele aparece em **Comercial → Coincidências pendentes** e dentro da ficha da organização.

1. Em **Comercial**, na tabela **Coincidências pendentes** clique em **Resolver** na linha do caso (ou abra **Detalhes** da organização e desça até o cartão **Coincidências pendentes**).
2. Compare o motivo da coincidência (`match_reason`) e a lista de candidatos com a razão social e a chave fiscal. Se precisar de mais informações, use **Buscar cliente no Invoice Ninja** na mesma ficha.
3. No formulário do caso, escolha a **Decisão**:
   - `approved`: vincula a organização ao **ID do cliente no Invoice Ninja** informado (ou ao candidato sugerido se o campo mantiver esse valor de referência; preencha-o explicitamente para evitar erros). Não funciona se a organização já tiver um vínculo ativo ou se esse cliente já estiver ativamente vinculado a outra organização.
   - `rejected`: fecha o caso como rejeitado **sem** vincular.
   - `discarded`: descarta a coincidência **sem** vincular.
4. Preencha a **Nota de resolução** explicando o critério e clique em **Resolver**. Confirme o resultado no cabeçalho da ficha (**Cliente vinculado** ou **Sem vínculo ativo**) e em **Histórico comercial**.

(**Captura OPS-03**: cartão **Coincidências pendentes** dentro da ficha de uma organização em **Comercial**; mostrar o número do caso, o motivo, a lista de candidatos sugeridos e o formulário com **Decisão**, **ID do cliente no Invoice Ninja**, **Nota de resolução** e botão **Resolver**; legenda sugerida: *«Resolução humana de coincidências ambíguas: nenhuma coincidência duvidosa cria ou vincula um cliente sem decisão explícita.»*; ocultar identificadores reais sensíveis se houver)

---

## 3. Caixa de solicitações comerciais

No menu lateral da área **Operações**, clique em **Solicitações de serviços** (requer `commercial.request.review`). Abre-se a tela **Solicitações de serviços**.

1. Em **Estado** escolha um estado específico ou deixe **Todos**. Os valores do filtro são mostrados como seu código literal em inglês (`submitted`, `under_review`, `additional_information_required`, `approved`, `rejected`, `cancelled`).
2. No campo **Organização** você pode digitar o identificador numérico interno da organização para restringir a busca (deixe vazio para todas). Clique em **Filtrar**.
3. A tabela mostra as colunas **Identificador** (referência `SR-...`), **Organização**, **Estado**, **Serviços** (quantidade de itens solicitados), **Criado** e **Ações**.
4. Clique em **Detalhes** na coluna **Ações** da linha para abrir a solicitação.

(**Captura OPS-04**: caixa **Solicitações de serviços** do menu de Operações; mostrar o filtro **Estado** aberto com suas opções, o filtro **Organização**, o botão **Filtrar** e a tabela com referência, organização, estado, quantidade de serviços, data e link **Detalhes**; legenda sugerida: *«Caixa de solicitações comerciais autenticadas enviadas a partir do Portal do cliente, com filtros por estado e organização.»*)

### 3.1 Estados e transições (`src/Commercial/ServiceRequestLifecycle.php`)

Na interface de Operações o estado é exibido como **código literal em inglês** (não traduzido), tanto na lista quanto no selo do detalhe. No Portal do cliente, por outro lado, o cliente vê o rótulo traduzido: `submitted` = Enviada, `under_review` = Em avaliação, `additional_information_required` = Requer informações adicionais, `approved` = Aprovada, `rejected` = Rejeitada e `cancelled` = Cancelada.

| Estado atual (literal em Operações) | Significado | Transições permitidas |
|---|---|---|
| `submitted` | Recém-enviada pelo cliente | `under_review`, `additional_information_required`, `rejected`, `cancelled` |
| `under_review` | Em revisão interna | `additional_information_required`, `approved`, `rejected`, `cancelled` |
| `additional_information_required` | Foram pedidas informações ao cliente | `under_review`, `approved`, `rejected`, `cancelled` |
| `approved` | Aprovada comercialmente (terminal) | nenhuma |
| `rejected` | Rejeitada (terminal) | nenhuma |
| `cancelled` | Cancelada (terminal) | nenhuma |

Para registros anteriores à migração V12.002, a leitura normaliza automaticamente `received` → `submitted`, `needs_info` → `additional_information_required` e `converted` → `approved`. O seletor do formulário **Alterar estado** só oferece transições válidas a partir do estado atual: uma tentativa fora dessa lista é rejeitada pelo servidor e não altera o histórico.

---

## 4. Detalhe, PDF e ações sobre a solicitação

### 4.1 Detalhe da solicitação

Ao clicar em **Detalhes** na caixa, abre-se a tela com a referência (`SR-...`) como título, o selo de estado literal e o botão **Pré-visualização em PDF** no canto superior direito.

Na parte superior aparecem os cartões com:

- **Organização** e **Solicitante** (dados de quem enviou a solicitação).
- **Cliente vinculado:** identificador opaco do cliente no Invoice Ninja ou a legenda **Sem vínculo ativo**.
- **Resolução:** nota de resolução registrada nas decisões (se houver).
- **Serviços:** lista de serviços solicitados com seu código e nome; quando há informação de produto mostra o preço, e quando não há mostra **Preço a consultar**. Abaixo aparece a nota "Gerado a partir da Origen Salud... este documento não é uma fatura".

Mais abaixo estão os cartões de ação (**Alterar estado**, **Pedir informações**, **Nota interna**) e a tabela **Histórico da solicitação** com os eventos registrados. Se o cliente respondeu a um pedido de informações, o texto aparece em **Resposta do cliente**.

(**Captura OPS-05**: detalhe de uma solicitação aberto a partir da caixa **Solicitações de serviços**; mostrar a referência `SR-...` como título, o selo de estado literal, o botão **Pré-visualização em PDF**, os blocos de organização, solicitante, cliente vinculado e a tabela de serviços solicitados; legenda sugerida: *«Detalhe da solicitação comercial: organização, solicitante, vínculo com Invoice Ninja, estado e serviços solicitados.»*; ocultar dados pessoais reais)

### 4.2 Pré-visualização do PDF

1. Na parte superior do detalhe da solicitação clique em **Pré-visualização em PDF**.
2. Abre-se em uma **nova aba do navegador** com a mesma sessão e a mesma permissão (`commercial.request.review`). Se a sessão expirou, será solicitado entrar novamente primeiro.
3. O PDF serve como suporte ou comunicação comercial, mas seu rodapé deixa claro que **não é uma fatura** e que preços e descrições vêm do Invoice Ninja.

(**Captura OPS-06**: primeira página do PDF aberto pelo botão **Pré-visualização em PDF**, na pré-visualização do navegador; mostrar na barra do navegador a URL visível do documento e no PDF a referência, a organização, os serviços e a legenda esclarecendo que não é uma fatura; legenda sugerida: *«Pré-visualização em PDF da solicitação comercial para suporte interno: é um documento de gestão e não uma fatura.»*; ocultar CUIT/CNPJ, valores reais se não forem fictícios e dados pessoais)

### 4.3 Alteração de estado

No cartão **Alterar estado** do detalhe:

1. No seletor **Estado** escolha uma das transições oferecidas pela lista (mostra apenas destinos válidos).
2. Em **Motivo** escreva o código ou texto breve do motivo (máximo de 64 caracteres).
3. Em **Visibilidade** escolha **Nota interna** (somente a equipe interna vê) ou **Mensagem visível para o cliente** (o cliente vê no histórico do Portal do cliente).
4. Em **Resolução** escreva a nota explicativa para o cliente ou o encerramento (até 2000 caracteres; convém preenchê-la ao aprovar ou rejeitar).
5. Clique no botão **Alterar estado** e verifique o novo valor no selo do cabeçalho e o evento adicionado ao final de **Histórico da solicitação**.

(**Captura OPS-07**: cartão **Alterar estado** no detalhe de uma solicitação, aberto a partir de **Solicitações de serviços**; mostrar o menu suspenso **Estado** com as transições permitidas, os campos **Motivo**, **Visibilidade** com a opção **Mensagem visível para o cliente**, **Resolução** e o botão **Alterar estado**; legenda sugerida: *«Alteração de estado controlada: o formulário só oferece transições válidas e registra visibilidade, motivo e resolução.»*)

### 4.4 Pedido de informações e nota interna

São dois cartões diferentes do detalhe, ambos com `commercial.request.review`:

- **Pedir informações:** serve para pedir dados ao cliente. Escreva a necessidade concreta no campo **Informações solicitadas** (obrigatório, até 2000 caracteres) e clique em **Enviar pedido**. A solicitação passa automaticamente para o estado `additional_information_required`. O cliente vê isso em **Portal do Cliente → Meus serviços → Solicitações**, abre o detalhe e responde em **Sua resposta** com o botão **Enviar resposta**; essa resposta fica visível para Operações em **Resposta do cliente**.
- **Nota interna:** serve para deixar acordos internos, por exemplo o número da conversa com Cobrança ou a confirmação por telefone com o cliente. Escreva o texto e clique em **Salvar nota**. **Nunca é mostrada ao cliente:** no Portal do cliente aparece apenas a legenda "As notas internas não ficam visíveis aqui."

Revise a coluna de visibilidade/tipo de evento em **Histórico da solicitação** após salvar para confirmar que uma mensagem ficou como interna e outra como visível para o cliente, conforme pretendido.

(**Captura OPS-08**: cartão **Pedir informações** no detalhe de uma solicitação aberta a partir de **Solicitações de serviços**; mostrar o campo **Informações solicitadas** preenchido com um texto de exemplo não sensível e o botão **Enviar pedido**, com o cartão adjacente **Alterar estado** fora de foco; legenda sugerida: *«Pedido de informações ao cliente: ao enviar, a solicitação passa para Requer informações adicionais até que o cliente responda.»*; não incluir dados pessoais reais)

> **Lembrete sobre `OPS-08`:** a captura foca no cartão **Pedir informações**. O cartão **Nota interna** fica logo abaixo na mesma coluna de ações e usa o mesmo padrão de formulário (texto + botão **Salvar nota**), mas seu efeito é privado.

---

## 5. Aprovação e regra de segurança `INVOICE_NINJA_WRITE_ENABLED`

Quando uma solicitação é movida para `approved` a partir de **Alterar estado**, além de registrar a aprovação local o sistema tenta garantir o vínculo com o Invoice Ninja (`CommercialLinkService::ensureClientForOrganization()`).

**Regra fundamental (fail-closed):** a variável de ambiente `INVOICE_NINJA_WRITE_ENABLED` vale **`false` por padrão**. Com esse valor em `false`:

- **Nenhuma chamada** é feita ao Invoice Ninja (nem mesmo consulta) e o provisionador retorna o resultado ignorado (`skipped` / `write_disabled`).
- Nenhum cliente é criado e nenhuma linha é escrita na tabela de vínculos por esse caminho automático.
- **A aprovação local NÃO é revertida:** a mudança para `approved` permanece salva, o cliente vê como **Aprovada** e a equipe vê a mensagem de sucesso. Esse é o comportamento esperado, não uma falha de interface.

Se a variável estiver em `true` (apenas por decisão explícita do responsável técnico e funcional), os resultados possíveis são:

| Resultado | Quando ocorre | Efeito |
|---|---|---|
| `already_linked` | A organização já tem vínculo ativo | Reutiliza o cliente vinculado existente; não cria nada |
| `linked` | Correspondência exata (`exact` / `exact_match` por identificador fiscal, razão social ou contato) | Vincula a esse cliente existente |
| `created` | Não existe e a criação está habilitada (`client_created`) | Cria o cliente no Invoice Ninja apenas com nome e número fiscal |
| `needs_review` | Correspondência ambígua | Não cria nem vincula; gera um caso pendente em **Coincidências pendentes** (§2.2) |
| `skipped` | Gate desligado (`write_disabled`) | Não chama o Invoice Ninja; a aprovação local continua valendo |
| `error` | Falta razão social (`legal_name_required`), referência inválida, erro de transporte etc. | Não escreve no Invoice Ninja; deixa rastro na auditoria e a aprovação local continua valendo |

Em nenhum caso são enviados ou copiados valores, faturas, pagamentos ou orçamentos.

### Sequência recomendada para aprovar sem surpresas

1. **Passo prévio (na ficha comercial):** no menu lateral clique em **Comercial**, busque a organização e clique em **Detalhes**. Verifique se o cabeçalho já mostra **Cliente vinculado** ou diz **Sem vínculo ativo**. Se estiver sem vínculo, o mais limpo é vinculá-la manualmente antes (§2.1) para que a aprovação reutilize o vínculo e não dependa da criação automática. Se `INVOICE_NINJA_WRITE_ENABLED` estiver `false` e você ainda não vinculou, coordene a criação em `https://gestion.origen.ar` e o vínculo com Cobrança (manual de cobrança `COB` e §5 de `COB`). Volte para **Solicitações de serviços** → **Detalhes** da solicitação e capture o estado anterior.

(**Captura OPS-09**: parte superior do detalhe da solicitação **antes** de aprová-la, com estado `under_review` ou `submitted` e bloco **Cliente vinculado** visível; mostrar referência, selo de estado anterior, bloco **Cliente vinculado** com ID opaco ou **Sem vínculo ativo** e serviços solicitados; legenda sugerida: *«Estado da solicitação antes da aprovação e situação do vínculo com o Invoice Ninja naquele momento.»*)

2. **Aprovar:** no cartão **Alterar estado** escolha `approved` em **Estado**, preencha **Motivo** (por exemplo `commercial_approved`, sem espaços nem caracteres especiais longos), escolha **Visibilidade** = **Mensagem visível para o cliente** se quiser que o motivo fique visível para o cliente, escreva a **Resolução** com as condições comunicadas e clique em **Alterar estado**.
3. **Verificar depois:** confirme que o selo superior agora diz `approved`, que o evento apareceu em **Histórico da solicitação** e o que aparece em **Cliente vinculado**. Lembre-se: se o gate estiver desligado, não ver um novo cliente no Invoice Ninja é esperado - o vínculo é resolvido manualmente a partir da ficha da organização (§2.1). Aprovar também não habilita nenhum acesso técnico nem chave de API: isso é feito separadamente no Portal do cliente (contrato, verificação manual de pagamento e habilitação pelo superadmin, depois credencial por usuário com papel **Administrador técnico**).

(**Captura OPS-10**: detalhe da mesma solicitação **depois** de clicar em **Alterar estado** com aprovação; mostrar o selo `approved` no cabeçalho e o evento correspondente em **Histórico da solicitação** com estado anterior e novo; legenda sugerida: *«Solicitação aprovada localmente: a aprovação comercial fica auditada e não é revertida mesmo que a escrita automática no Invoice Ninja esteja desativada.»*)

---

## 6. Solicitações públicas e demos da API (sem caixa web em Operações)

As solicitações enviadas pelos formulários públicos do site (por exemplo pelo menu superior **Serviços** ou **Solicitar acesso**, que emitem a demo da API de 10 dias com chave `org_demo_...`) são armazenadas em `os_customer.public_service_request` e `os_customer.public_service_request_item`, e as credenciais demo em `public.api_trial_clients`. **Elas não passam pela caixa "Solicitações de serviços" de Operações.**

Para acompanhá-las internamente sem tocar no banco de produção:

- **Por WhatsApp:** se as notificações operacionais estiverem habilitadas, chega uma mensagem com o formato `Nueva solicitud de servicios (<referência>) [DEMO 10D EMITIDA]`. A marca `[DEMO 10D EMITIDA]` indica que a chave demo foi emitida corretamente e enviada em um único e-mail ao solicitante.
- **Pelo e-mail de acesso do solicitante:** o cliente recebe um único e-mail com assunto `Origen Salud - Acceso API Demo (10 días) [SR-...]` contendo a chave, o vencimento (10 dias) e os limites de uso.
- **Consulta técnica em ambiente de teste:** somente leitura (`SELECT`) em `os_customer.public_service_request` para cruzar referência, e-mail, data e itens. **Nunca execute SQL de escrita em produção** nem para "simular" estados de uma solicitação pública.

(**Captura OPS-11**: mensagem operacional de WhatsApp de uma solicitação demo em um chat interno de teste, onde se lê a legenda inicial de nova solicitação de serviços, uma referência `SR-...` fictícia e a marca `DEMO 10D EMITIDA`; legenda sugerida: *«Notificação operacional de demo da API emitida: as solicitações públicas são acompanhadas por aviso interno e e-mail, não na caixa de Operações.»*; ocultar número de telefone, nome e e-mail reais)

---

## 7. Problemas frequentes

| Sintoma | Causa provável | O que fazer na interface |
|---|---|---|
| A opção **Operações** não aparece no menu lateral | A conta não tem `commercial.link.read` (ou está em outro contexto de organização interna) | Verifique o menu suspenso de contexto na barra superior e clique em **Trocar**; se ainda não aparecer, peça a um administrador interno para atribuir a permissão |
| **Solicitações de serviços** não aparece no menu de Operações | Falta `commercial.request.review` | Peça ao administrador para habilitar a permissão de revisão |
| Os formulários **Vincular manualmente** ou **Salvar chave fiscal** aparecem, mas ao enviar dá acesso negado | O usuário tem `commercial.link.read`, mas não `commercial.link.manage` | Peça `commercial.link.manage` a quem gerencia as permissões internas; enquanto isso, registre o caso para que um usuário com gestão resolva |
| O seletor **Estado** não oferece `approved` | A solicitação está em `submitted` (primeiro deve passar por `under_review` ou `additional_information_required`) ou já está em estado terminal | Passe primeiro para `under_review` com um motivo e depois avalie `approved`; se for terminal (`approved`, `rejected`, `cancelled`), não pode ser reaberta |
| Aprovou, mas o cliente não foi criado no Invoice Ninja | `INVOICE_NINJA_WRITE_ENABLED=false` (valor padrão) | É o comportamento esperado: a aprovação local já ficou salva. Vincule em **Comercial** → **Detalhes** da organização ou coordene com Cobrança |
| Aparece uma coincidência em **Coincidências pendentes** | Vários candidatos ou dados fiscais incompletos | Resolva a partir da ficha (§2.2) sem criar duplicados em `https://gestion.origen.ar` |
| O cliente diz que respondeu informações e continua em "Requer informações adicionais" | O cliente enviou a resposta, mas a solicitação não mudou de estado automaticamente | Abra o detalhe, leia **Resposta do cliente** e use **Alterar estado** para passar para `under_review` (revisão) ou `approved`, conforme o caso |
| Não encontro a solicitação pela referência `SR-...` na caixa | É uma solicitação pública da web/demo (`public_service_request`), não autenticada | Verifique a notificação do WhatsApp ou o e-mail da referência (§6) |
| Mensagem de sessão expirada (CSRF) ao enviar um formulário | A tela ficou aberta por muito tempo ou a sessão expirou | Entre novamente em `https://med.origen.ar` → **Gestão**, inicie sessão e repita a ação em **Operações** sem recarregar formulários antigos |
