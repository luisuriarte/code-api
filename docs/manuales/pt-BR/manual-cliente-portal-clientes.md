# Manual do cliente — Portal do cliente

**Data:** 2026-12-28  
**Público-alvo:** usuários de uma organização cliente (responsável, administrador da organização, administrador técnico, desenvolvedor ou observador, conforme a função atribuída).  
**Site de entrada:** `https://med.origen.ar` → botão **Portal do Cliente** no canto superior direito → tela de acesso **Entrar no portal do cliente** (ou, se você já estiver com sessão iniciada, menu lateral do portal).  
**Evidência:** rotas, controladores e serviços do Portal do cliente (autenticação, convites, organização, membros, credenciais de API, serviços, faturamento e suporte), telas e menu lateral do Portal do cliente, traduções `messages.pt-BR.yaml` do portal de clientes.

> **Como usar este manual e regra de privacidade:** cada captura é indicada entre parênteses na etapa correspondente (**Captura CLI-NN**): tela, o que deve ser visto e legenda sugerida. Na foto, mostre sempre a URL visível do navegador e o cabeçalho da tela, mas para navegar use apenas os botões e menus indicados (não é preciso digitar rotas). Nunca capture senhas, tokens de convite ou de redefinição nem chaves de API completas. Nas capturas de credenciais, a chave recém-gerada deve aparecer **coberta ou mascarada** (por exemplo, apenas os primeiros 4 caracteres visíveis seguidos de asteriscos). Para treinamento, prefira ambiente de teste ou dados fictícios.

---

## 1. Acesso e conta

### 1.1 Cadastro por convite (não há auto-registro)

1. Peça a uma pessoa da sua organização com permissão de convite (o responsável com função `organization_owner` ou um membro com função `organization_admin` —Administrador da organização—) que entre no Portal do cliente e vá a **Usuários e permissões** para enviar o convite por meio de **Convidar membro**.
2. Você recebe um e-mail com um link de convite para o Portal do cliente. O link tem data de expiração e é de uso único.
3. Abra esse link no navegador: abre a tela **Aceitar convite** do Portal do cliente. No cartão se lê “Você foi convidado a ingressar em ...” com o nome da organização e o **E-mail convidado**.
4. Preencha **Nome completo** e **Nova senha** (mínimo de 12 caracteres) e clique no botão **Aceitar convite**.
5. O sistema cria seu usuário, atribui a função do convite, marca o convite como aceito e registra a auditoria. **Não inicia sessão automaticamente:** leva você à tela de entrada com o aviso “Convite aceito. Entre com sua senha.”. Entre com seu e-mail e a senha recém-criada (§1.2).

(**Captura CLI-01**: tela **Aceitar convite** do Portal do cliente aberta a partir do link do e-mail; mostrar o título **Aceitar convite**, o texto com a organização convidada e o e-mail convidado, os campos **Nome completo** e **Nova senha** vazios ou sem exibir o conteúdo e o botão **Aceitar convite**; legenda sugerida: *«Aceitação do convite no Portal do cliente: o usuário define seu nome e uma senha de pelo menos 12 caracteres.»*; ocultar o token da URL se desejar e cobrir o e-mail real do convidado)

### 1.2 Iniciar sessão

1. Acesse a página inicial de `https://med.origen.ar` e toque no botão **Portal do Cliente** no canto superior direito.
2. O Portal do cliente é aberto. Se você ainda não iniciou sessão, verá diretamente a tela **Entrar no portal do cliente**; se já acessou alguma vista pública do portal sem sessão, toque no botão/link **Entrar** no canto superior direito (em telas pequenas, fica dentro do menu suspenso).
3. Preencha **E-mail** e **Senha** e clique no botão **Entrar** (na tela de login o botão diz **Entrar**; **Entrar** é o link do cabeçalho que leva até essa tela). Há limite de tentativas: se falharem, é exibida uma mensagem de erro genérica.
4. Se você esqueceu a senha, toque no link **Esqueci a senha** abaixo do formulário (§1.3).

(**Captura CLI-02**: tela **Entrar no portal do cliente** do Portal do cliente; mostrar o título, os campos **E-mail** e **Senha** com a senha vazia, o botão **Entrar**, o link **Esqueci a senha** e a URL visível do navegador; legenda sugerida: *«Tela de acesso ao Portal do cliente da Origen Salud.»*)

### 1.3 Esqueci a senha e redefinição

1. Na tela **Entrar no portal do cliente**, toque em **Esqueci a senha**. Abre a tela **Recuperar senha**.
2. Digite seu endereço em **E-mail** e clique em **Enviar link**. Por segurança, a resposta é sempre genérica: “Se a conta existir, enviamos um e-mail com instruções para recuperar a senha.” (não confirma se o e-mail está cadastrado).
3. Se o usuário existir, chega um e-mail com um link de redefinição de uso único. Abra-o: abre a tela **Nova senha**. Digite a nova senha (mínimo de 12 caracteres) no campo **Nova senha** e clique em **Salvar senha**.
4. Ao concluir, aparece o aviso “Senha atualizada. Entre novamente.” e você pode voltar a **Entrar no portal do cliente** (se necessário, a partir de `https://med.origen.ar` → **Portal do Cliente**).

(**Captura CLI-03**: tela **Recuperar senha** do Portal do cliente aberta a partir do link **Esqueci a senha**; mostrar o título **Recuperar senha**, o campo **E-mail** com um e-mail fictício e o botão **Enviar link**; legenda sugerida: *«Recuperação de senha: o portal envia um link de uso único ao e-mail cadastrado sem revelar se a conta existe.»*)

### 1.4 Sair

- No cabeçalho superior direito do Portal do cliente, toque no botão **Sair** (em telas pequenas, fica dentro do menu suspenso do ícone de três linhas). Encerra a sessão do portal e volta à vista pública do portal.

---

## 2. Início e organização

### 2.1 Início

- Depois de iniciar sessão (ou ao tocar em **Início** no menu lateral), abre a tela principal do portal com a organização ativa e o menu de seções disponíveis para sua função.

(**Captura CLI-04**: tela **Início** do Portal do cliente após entrar; mostrar o menu lateral com as opções visíveis para o usuário, a organização ativa e o conteúdo principal de boas-vindas; legenda sugerida: *«Início do Portal do cliente: organização ativa e acessos disponíveis conforme a função do usuário.»*; cobrir e-mails reais)

### 2.2 Minha organização

1. No menu lateral esquerdo, toque em **Minha organização**. Abre a tela **Dados da organização**.
2. Na parte superior, você vê cartões somente leitura com **Razão social**, **Nome exibido**, **Identificador fiscal** e **País**.
3. Se sua função tiver permissão de edição (`org.update`, que têm `organization_owner` e `organization_admin`), você verá o formulário **Atualizar dados**: pode alterar **Razão social** (obrigatória), **Nome exibido** e **Identificador fiscal** e clicar em **Salvar**.
4. Mais abaixo, se você pertencer a mais de uma organização, fica o bloco **Organizações disponíveis**: cada organização tem um botão para passar a usá-la como ativa. Toque nesse botão para alterar o contexto em que você trabalha (serviços, credenciais etc.).
5. **Importante:** nesta tela **não se cria uma organização nova**. A opção **Organizações** do painel interno de Administração (`https://med.origen.ar` → botão **Gestão**) cria organizações de colaboradores editoriais, não de clientes. O cadastro inicial de uma organização cliente é feito pela Origen Salud de forma autorizada.

(**Captura CLI-05**: tela **Dados da organização** aberta a partir de **Minha organização**; mostrar os cartões de dados, o formulário **Atualizar dados** com o botão **Salvar** se a função permitir, e a seção **Organizações disponíveis** se o usuário pertencer a mais de uma; legenda sugerida: *«Dados da organização cliente e seleção da organização ativa; o cadastro inicial é feito pela Origen Salud.»*; cobrir identificadores fiscais reais)

---

## 3. Usuários e permissões

Requer permissão de leitura de membros (`member.read`, presente em `organization_owner`, `organization_admin`, `technical_admin` e `developer`). Para convidar, alterar funções ou revogar, é necessário também ter a permissão correspondente (`member.invite`, `member.update`, `member.revoke`), que na matriz padrão pertence somente a `organization_owner` e `organization_admin`.

1. No menu lateral esquerdo, toque em **Usuários e permissões**.
2. Na tabela de membros, você vê as colunas **E-mail**, **Nome completo**, **Função**, **Situação** e **Ações**. Em **Função** aparece o código da função (por exemplo `organization_owner`, `organization_admin`, `technical_admin`, `developer` ou `viewer`).
3. Para **convidar uma pessoa** (se você tiver `member.invite`), use o bloco **Convidar membro**:
   - Preencha **E-mail**.
   - Escolha no seletor **Função** uma das opções atribuíveis: `organization_admin` (**Administrador da organização**), `technical_admin` (**Administrador técnico**), `developer` (**Desenvolvedor**) ou `viewer` (**Observador**).
   - Clique no botão **Convidar membro**. O convite fica registrado e o e-mail é enviado ao convidado.
4. Para **alterar a função** de um membro (com `member.update`): na linha dele, escolha a nova função no seletor e clique em **Salvar função**.
5. Para **revogar o acesso** de um membro (com `member.revoke`): clique em **Revogar** na linha dele. Por proteção do sistema, não é possível alterar a função nem revogar o responsável principal (o rótulo de **Função** mostra literalmente o código `organization_owner`), nem agir sobre você mesmo nessas ações.
6. A tabela **Convites** (colunas **E-mail**, **Função**, **Situação**, **Expiração**) mostra os convites enviados e sua situação, mas **não tem botão de reenvio** nesta tela: se expirou ou o envio falhou, convide novamente com o formulário **Convidar membro** conforme o sistema permitir, ou entre em contato com o suporte.

**O que cada função padrão pode fazer na prática (resumo útil):**

| Função no portal | Rótulo habitual | Convida usuários | Solicita serviços | Vê **Credenciais de API** e o que faz lá |
|---|---|---|---|---|
| `organization_owner` | Proprietário da organização | Sim | Sim | **Não vê** o item no menu |
| `organization_admin` | Administrador da organização | Sim | Sim | **Não vê** o item no menu |
| `technical_admin` | Administrador técnico | Não | Não | **Sim**: vê e pode **criar**, **girar** e **revogar** credenciais |
| `developer` | Desenvolvedor | Não | Não | **Sim**: apenas consulta a tabela (não cria, gira nem revoga) |
| `viewer` | Observador | Não | Não | **Não vê** o item no menu |

(**Captura CLI-06**: tela **Usuários e permissões** do Portal do cliente aberta com uma conta `organization_owner` ou `organization_admin`; mostrar a tabela de membros com suas funções, o formulário **Convidar membro** com os campos **E-mail** e **Função** e seu botão, e a tabela **Convites**; legenda sugerida: *«Usuários e permissões do Portal do cliente: convite de membros, alteração de função e revogação conforme as permissões.»*; cobrir e-mails reais)

---

## 4. Solicitação de serviços

### 4.1 Criar solicitação

1. No menu lateral esquerdo, toque em **Meus serviços** (abre a tela **Serviços e habilitações**). Criar solicitações exige a permissão `service.request` (que têm `organization_owner` e `organization_admin`).
2. Acima, você vê **Modalidades comerciais** (com as modalidades **Preço público**, **A partir de** e **Cotação personalizada**) e o bloco **Catálogo verificado**, que lista os serviços disponíveis com seu código e nome. Esse catálogo é informativo/técnico: os produtos e preços comerciais são gerenciados no Invoice Ninja e não são copiados nesta tela.
3. No bloco **Solicitar serviços** (subtítulo: “A solicitação não concede acesso. É necessária revisão humana.”), selecione os serviços de que precisa nas caixas correspondentes.
4. Escreva uma observação opcional em **Observação** e clique em **Enviar solicitação**. Ao concluir, aparece uma mensagem de confirmação com a referência (`SR-...`).

(**Captura CLI-07**: tela **Serviços e habilitações** aberta a partir de **Meus serviços**, com a parte de **Catálogo verificado** e o bloco **Solicitar serviços**; mostrar as caixas de seleção de serviços, o campo **Observação** e o botão **Enviar solicitação**; legenda sugerida: *«Solicitação de serviços no Portal do cliente: exige revisão humana e não concede acesso por si só.»*)

### 4.2 Acompanhamento, resposta e cancelamento

1. Na mesma tela **Meus serviços**, desça até a tabela **Solicitações** (colunas de identificador/referência, estado e data conforme a listagem) e abra o detalhe da solicitação que deseja acompanhar.
2. Abre a tela **Detalhe da solicitação**, com o aviso “A aprovação comercial não habilita acessos nem implica fatura paga.” e o bloco **Serviços solicitados** com os itens pedidos.
3. Observe o **Estado**:
   - `submitted` → **Enviada**
   - `under_review` → **Em avaliação**
   - `additional_information_required` → **Requer informação adicional**
   - `approved` → **Aprovada**
   - `rejected` → **Rejeitada**
   - `cancelled` → **Cancelada**
   - (Em registros históricos anteriores também podem aparecer os rótulos **Recebida**, **Requer informação** ou **Convertida**.)
4. **Se pedirem informações:** quando o estado é **Requer informação adicional**, aparece o bloco **Informação solicitada** com a pergunta da equipe de Operações. Escreva seu texto em **Sua resposta** e clique em **Enviar resposta**. Depois do envio, Operações revisa sua resposta e encaminha a solicitação para avaliação ou decisão.
5. **Se precisar cancelar:** enquanto a solicitação estiver em um estado cancelável, use o botão **Cancelar solicitação** e confirme com **Confirmar cancelamento**.
6. No bloco **Histórico**, você vê os eventos em ordem cronológica. As notas internas da equipe de Operações não são exibidas: aparece a legenda “Notas internas não são visíveis aqui.”.

(**Captura CLI-08**: tela **Detalhe da solicitação** aberta a partir da tabela **Solicitações** em **Meus serviços**, com a solicitação no estado **Requer informação adicional** para mostrar a ação de resposta; mostrar a referência, o estado, **Serviços solicitados**, o bloco **Informação solicitada** com o campo **Sua resposta** e o botão **Enviar resposta**, e o início do histórico; legenda sugerida: *«Detalhe de uma solicitação de serviços: estado traduzido, serviços pedidos e resposta à informação solicitada.»*)

---

## 5. Credenciais de API

Esta seção depende de permissões específicas de credenciais (`credential.read`, `credential.create`, `credential.rotate`, `credential.revoke`), **não** de ser superadministrador nem de ser o responsável (`owner`) da organização:

- Para que a opção **Credenciais de API** apareça no menu lateral, você precisa de `credential.read`. Nas funções padrão, ela pertence a **Administrador técnico** (`technical_admin`) e **Desenvolvedor** (`developer`). Nem `organization_owner` nem `organization_admin` veem esse item, salvo se receberem outra permissão adicional.
- Para **criar, girar ou revogar**, você precisa de `credential.create`, `credential.rotate` ou `credential.revoke`, respectivamente. Entre as funções padrão, **somente a função `technical_admin` (Administrador técnico)** as possui. Um usuário com a função **Desenvolvedor** entra, vê a tabela e não dispõe de botões de alteração.

**Etapas com um usuário `technical_admin` (Administrador técnico):**

1. Acesse o portal a partir de `https://med.origen.ar` → **Portal do Cliente** (se ainda não tiver sessão, entre com **E-mail**, **Senha** e o botão **Entrar**).
2. No menu lateral esquerdo, toque em **Credenciais de API**. Abre a tela **Credenciais de API**.
3. Verifique se a organização correta aparece no topo (a credencial usa automaticamente como instituição o nome da **organização ativa**; se tiver várias, altere-a primeiro em **Minha organização**).
4. Para **criar uma credencial** (com `credential.create`): clique no botão **Criar credencial** (junto à explicação “Uma nova chave é criada com o nome da organização ativa.”). O sistema gera um segredo aleatório de **64 caracteres hexadecimais** (não começa com `org_`).
5. Aparece no topo o bloco **Chave gerada**, com o rótulo **Chave de API** e o aviso “Copie esta chave agora: ela é exibida uma única vez e não pode ser consultada novamente. Para obter outra, gire a credencial.”. **Copie-a e guarde-a em um gerenciador seguro antes de navegar para outra tela ou recarregar:** por segurança contra envio duplicado, a resposta não conserva o segredo para exibi-lo novamente.
6. Na tabela **Credenciais da organização**, você vê suas credenciais com as colunas **ID** (número interno com `#`), **Instituição**, **Estado** (**Ativa** ou **Revogada**), **Criada**, **Girada**, **Revogada** e **Ações** (com os botões **Girar** e **Revogar** quando você tem permissão e a credencial está ativa). A tabela **não mostra o segredo nem seu prefixo**.
7. Sobre o armazenamento do segredo: conforme a configuração do servidor (`ApiKeyHash::enabled()` e migração de hash aplicada), o sistema armazena apenas o prefixo e o hash com pepper, ou o valor em formato legado com um aviso visível de limitações na própria tela. Em **ambos os casos**, a interface **nunca volta a mostrar a chave completa** após a tela de criação ou giro: se você a perder, use **Girar** para gerar uma nova e invalidar a anterior.
8. **Girar:** clique em **Girar** na linha da credencial ativa que deseja renovar. É gerado um novo segredo de 64 caracteres hexadecimais, exibido **uma única vez** no bloco **Chave gerada**; o anterior deixa de valer conforme a lógica de giro do servidor.
9. **Revogar:** clique em **Revogar** na linha correspondente. O estado passa a **Revogada** e a chave deixa de ser aceita.

> **Importante sobre a demonstração pública:** as chaves `org_demo_...` enviadas por e-mail a partir da Solicitação de Serviços pública do site **não** são as desta tela: são chaves de teste de 10 dias gerenciadas à parte. As credenciais desta seção têm 64 caracteres hexadecimais e exigem ainda que a organização tenha a habilitação técnica vigente do serviço para consumir a API (ver o manual administrativo).

(**Captura CLI-09**: tela **Credenciais de API** aberta a partir de **Credenciais de API** no menu lateral com um usuário de função **Administrador técnico**; mostrar o botão **Criar credencial** com seu texto explicativo e a tabela **Credenciais da organização** com as colunas **ID**, **Instituição**, **Estado**, **Criada**, **Girada**, **Revogada** e os botões **Girar** e **Revogar**; legenda sugerida: *«Tela de credenciais de API do Portal do cliente: visível para funções com permissão de leitura de credenciais; somente o administrador técnico cria, gira e revoga.»*)

(**Captura CLI-10**: bloco **Chave gerada** que aparece no topo da tela **Credenciais de API** imediatamente após clicar em **Criar credencial**; mostrar o título **Chave gerada**, o aviso de que a chave é exibida uma única vez e o rótulo **Chave de API**, com a própria chave **coberta ou oculta** para a documentação; legenda sugerida: *«A chave gerada é exibida uma única vez ao criá-la ou girá-la: é preciso copiá-la e guardá-la antes de sair.»*; ocultar sempre a chave completa)

---

## 6. Faturamento e pagamentos

O acesso ao faturamento é feito pelo menu lateral esquerdo, tocando em **Faturamento e pagamentos**, que abre uma ação direta em uma nova aba:

1. Se a organização estiver vinculada ativamente a um cliente do Invoice Ninja e esse vínculo permitir obter um link de acesso direto, o portal **redireciona diretamente para o portal nativo de faturamento do Invoice Ninja** na nova aba (sem pedir a senha novamente no Invoice Ninja). Faturas, comprovantes e pagamentos são gerenciados lá (fonte comercial: `https://gestion.origen.ar`).
2. Se **não** houver link direto disponível (por exemplo, a organização ainda não está vinculada, a consulta falha ou a empresa no Invoice Ninja exige usuário e senha), o portal exibe, em vez disso, a tela interna **Faturamento e pagamentos** com o texto explicativo correspondente (por exemplo, o aviso de que o portal solicita usuário e senha) e o botão **Abrir portal de faturamento**.
3. Esse botão também abre, em uma nova aba, o endereço geral do portal de faturamento, sem transmitir a sessão do Portal do cliente. Se o servidor não tiver a URL de faturamento configurada, é exibido um aviso informando que o link ainda não está configurado.

(**Captura CLI-11**: tela interna **Faturamento e pagamentos** do Portal do cliente, vista quando o acesso direto redireciona para a tela com aviso; mostrar o título **Faturamento e pagamentos**, o texto explicativo e o botão **Abrir portal de faturamento**; legenda sugerida: *«Acesso ao faturamento: o portal vincula ao sistema externo de faturamento sem armazenar valores nem emitir faturas próprias.»*)

---

## 7. Suporte

No menu lateral esquerdo, toque em **Suporte**:

- **Se o servidor tiver configurado o endereço da central de suporte externa**, o próprio item de menu **Suporte** a abre diretamente em uma **nova aba**.
- **Se não tiver essa URL externa configurada**, abre a tela interna **Suporte** do Portal do cliente, que combina diferentes canais conforme a configuração ativa do servidor:
  - **Portal de Suporte (Acesso direto SSO):** cartão com o botão **Abrir Suporte**, que inicia sessão única no FreeScout com sua organização ativa, sem precisar digitar a senha novamente. É exibido quando o SSO do FreeScout está habilitado.
  - **Meus tickets de suporte e Novo ticket de suporte:** quando a integração com o FreeScout está habilitada, você vê à esquerda a lista **Meus tickets de suporte** (com número, estado e assunto). Ao tocar em um ticket, suas mensagens e o formulário **Responder** (botão **Enviar resposta**) são exibidos. À direita fica o formulário **Novo ticket de suporte**, com os campos **Assunto** e **Mensagem** e o botão **Criar ticket** (enviado com sua conta autenticada).
  - **Central de suporte:** cartão com o link/botão **Central de suporte**, que abre a central de atendimento em uma nova aba sem transmitir a sessão (se não estiver disponível, mostra o aviso para usar o formulário de contato).
  - **Informações e contato direto:** blocos **Como solicitar assistência**, **Que tipo de consultas você pode fazer?** e **Acompanhamento de solicitações**, além dos cartões de link **Formulário de contato** (abre o formulário público do site da Origen Salud) e **Documentação técnica**.

> **Aviso que você deve sempre respeitar:** “Não inclua senhas, API Keys nem outros dados confidenciais nas mensagens de suporte.”

(**Captura CLI-12**: tela interna **Suporte** do Portal do cliente, com a seção de tickets habilitada; mostrar o título **Suporte**, a lista **Meus tickets de suporte** (ou seu estado vazio) e o formulário **Novo ticket de suporte** com **Assunto**, **Mensagem** e o botão **Criar ticket**; legenda sugerida: *«Tela de suporte do Portal do cliente com consulta e criação de tickets quando a integração está habilitada.»*; usar assuntos fictícios e sem chaves nem senhas)

---

## 8. Problemas frequentes

| Problema | Causa provável | Ação pela interface |
|---|---|---|
| O link de convite diz que não é válido ou expirou | O link expirou, já foi usado ou foi copiado incorretamente | Peça a um responsável (`organization_owner`) ou administrador da organização (`organization_admin`) que envie um novo convite em **Usuários e permissões** |
| Aceitei o convite, mas não entrei no portal | É o comportamento esperado: a aceitação não inicia sessão automaticamente | Na tela **Entrar no portal do cliente**, informe **E-mail** e **Senha** e clique em **Entrar** |
| Não vejo o formulário **Convidar membro** | Minha função não tem `member.invite` (por exemplo, sou `technical_admin`, `developer` ou `viewer`, ou entrei sem associação ativa) | Peça ao responsável ou a um administrador da organização; verifique em **Minha organização** qual é a organização ativa |
| Não vejo **Credenciais de API** no menu lateral | Minha função não tem `credential.read` (`organization_owner`, `organization_admin` e `viewer` não o têm por padrão) | Peça à pessoa com função **Administrador técnico** que gerencie a chave, ou que um administrador avalie a função adequada |
| Entro em **Credenciais de API**, mas não há botão **Criar credencial** nem **Girar** | Tenho `credential.read` (por exemplo, função **Desenvolvedor**), mas não tenho permissões de criação/giro | Peça a um membro com função **Administrador técnico** que crie ou gire a credencial |
| Perdi a chave de API recém-criada | A interface não volta a mostrar o segredo | Peça a um usuário com permissão `credential.rotate` (função **Administrador técnico**) que clique em **Girar** e guarde a nova chave em um gerenciador seguro |
| A solicitação continua em “Requer informação adicional” após a resposta | A resposta fica registrada, mas Operações precisa revisá-la e alterar o estado | Verifique no histórico do detalhe se sua resposta consta e aguarde a revisão de Operações |
| Ao tocar em **Faturamento e pagamentos**, é pedida a senha ou aparece um aviso | A organização ainda não está vinculada ou a empresa no Invoice Ninja exige credenciais próprias | Entre com as credenciais do portal de faturamento, se as tiver, ou entre em contato com Cobrança/suporte |
| Ao tocar em **Suporte**, abre outra aba | O servidor tem a URL da central de suporte externa configurada | É o comportamento esperado: continue o atendimento nessa aba |
