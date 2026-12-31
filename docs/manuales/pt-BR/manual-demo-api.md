# Manual da demo da API — solicitação única, e-mail de acesso e limites

**Data:** 2026-12-28  
**Público:** solicitantes externos da demo e operadores que validam o fluxo.  
**Site de entrada:** `https://med.origen.ar` → na barra principal de navegação, item **Serviços** (abre o formulário de Solicitação de Serviços; visível apenas quando o link público de solicitações está habilitado).  
**Evidência:** `portal/Controllers/ServiceRequestController.php`, `portal/Services/ServiceRequestService.php`, `portal/Services/TrialApiProvisioner.php`, `api/http/ApiKeyAuthenticator.php`, `api/index.php`, `portal/Views/service-request.php`, `portal/Views/partials/nav-links.php`, `portal/translations/messages.es-AR.yaml`, `portal/SmtpMailer.php`, `README-ENV.md`.

> **Como usar este manual:** cada captura é indicada **entre parênteses** no passo correspondente (**Captura DEMO-NN**): tela/e-mail/resposta, o que deve ser visto e legenda sugerida. **Nunca** capture a chave demo real: substitua por `org_demo_XXXX...` e oculte o e-mail do solicitante.

## 1. O que uma solicitação demo faz (e o que não faz)

Na página inicial de `https://med.origen.ar`, clique em **Serviços** na barra superior e adicione o produto **`API-DEMO-10D`** (10 dias) no formulário **Solicitação de Serviços**:

1. Emite **na hora** uma chave `org_demo_...` que fica registrada na base da API com seu vencimento e limites (`rate_limit_per_second`, `daily_limit`, `expires_at`, `is_active`).
2. Registra a solicitação com uma referência `SR-...` no registro de solicitações públicas.
3. Envia **apenas um e-mail de acesso API Demo** em espanhol, com a chave, a referência, o vencimento em UTC e os limites.
4. **Não** envia o aviso interno nem a confirmação genérica de "revisão humana". A tela de sucesso mostra **"Acesso API Demo ativado"**.
5. Se as notificações por WhatsApp estiverem ativas, o operador recebe o aviso com o sufixo `[DEMO 10D EMITIDA]`.
6. **Apenas uma demo por e-mail.** Uma nova tentativa com o mesmo e-mail é rejeitada sem emitir chave nem registrar nova solicitação.

Requisitos para habilitação: `API_TRIAL_ENABLED=true` e `API_TRIAL_PRODUCT_KEY=API-DEMO-10D` (valor padrão).

---

## 2. Passo a passo para o solicitante

### 2.1 Acessar o formulário e preenchê-lo
1. Abra o navegador na página inicial de `https://med.origen.ar`.
2. Na barra de navegação superior, clique em **Serviços** (ou no botão/link de solicitação de acesso que aparecer na página inicial): a página **Solicitação de Serviços** é aberta.
3. No bloco **Serviços disponíveis**, localize o cartão cujo título é **`API-DEMO-10D`**, deixe a **Quantidade** em `1` e clique no botão **Adicionar** desse cartão. O produto fica incluído em **Sua seleção de serviços**.
4. No bloco **Dados da sua organização**, preencha **Organização** *, **Nome completo** *, **E-mail institucional** *, **País** (opcional), **Identificador fiscal (opcional)** e **Comentários** (opcional), e marque a caixa "Aceito que a Origen Salud entre em contato para avaliar esta solicitação.".
5. Clique no botão **Enviar solicitação**.

(**Captura DEMO-01**: formulário **Solicitação de Serviços** aberto a partir de `https://med.origen.ar` ao clicar em **Serviços**, com o cartão `API-DEMO-10D` e seu botão **Adicionar** ao lado do bloco **Sua seleção de serviços**; legenda sugerida: *«Solicitação pública de demo da API: 10 dias, uma chave por e-mail, sem conta e sem revisão humana.»*; ocultar dados reais)

### 2.2 Confirmação na tela
Após clicar em **Enviar solicitação**, a mesma página mostra o aviso **"Acesso API Demo ativado"**, o texto "Enviamos um único e-mail com sua chave de acesso de teste por 10 dias..." e o número de referência `SR-...`. A chave **não** é exibida na tela: ela chega por e-mail.

(**Captura DEMO-02**: mensagem de confirmação na tela após enviar a demo; mostrar "Acesso API Demo ativado", o texto do e-mail único e a referência; legenda sugerida: *«A demo emite a chave na hora e informa na tela que a chave chega por e-mail.»*)

### 2.3 E-mail único de acesso
Na caixa de e-mail informada chega uma mensagem com assunto `Origen Salud - Acceso API Demo (10 días) [SR-...]` contendo:
- Referência `SR-...`.
- `API Key Demo: org_demo_...`.
- Vencimento em UTC.
- URL de exemplo: `https://api.origen.ar/v1/search?q=diabetes&limit=10`.
- Cabeçalho para usá-la: `X-API-Key: org_demo_...`.
- Limites: vigência de 10 dias, 1 consulta/segundo, 100 consultas/dia, máximo de 10 resultados por consulta e offset máximo de 20.

(**Captura DEMO-03**: e-mail recebido no cliente de e-mail; mostrar assunto, referência, chave mascarada `org_demo_XXXX...`, vencimento em UTC e bloco de limites; legenda sugerida: *«É enviado apenas o e-mail de acesso da demo, em espanhol, com chave, vencimento e limites.»*; ocultar chave e e-mail reais)

### 2.4 Rejeição por e-mail já usado
Se o formulário for enviado novamente com o mesmo e-mail (que já tem uma demo registrada), a tela mostra **"Não foi possível enviar a solicitação"** e **"Já existe uma chave de teste registrada para este e-mail."**

Nenhuma nova chave e nenhuma nova solicitação são criadas. Para acesso comercial, o interessado deve entrar em contato com a Origen Salud (não reenviar o formulário com o mesmo e-mail).

(**Captura DEMO-04**: mensagem de erro no formulário após reenviar com um e-mail que já teve demo; mostrar "Não foi possível enviar a solicitação" e o aviso de chave de teste já registrada; legenda sugerida: *«Uma demo por e-mail: a segunda tentativa não cria nova chave nem nova solicitação.»*)

---

## 3. Uso da chave e erros esperados

As chamadas são feitas diretamente à API (`https://api.origen.ar`), não pelo site: a chave é enviada no cabeçalho `X-API-Key`.

```bash
curl -H "X-API-Key: org_demo_XXXX..." "https://api.origen.ar/v1/search?q=diabetes&limit=10"
```

| Situação | Resposta HTTP | Código de erro |
|---|---|---|
| Chave válida e dentro dos limites | `200` | — |
| Chave vencida ou inativa | `403` | `trial_expired` |
| Mais de 1 consulta/segundo | `429` | `rate_limit_exceeded` |
| Mais de 100 consultas em 24 h | `429` | `rate_limit_exceeded` (marca de trial) |
| `limit` ou `count` maior que 10 | `403` | `trial_limit_exceeded` |
| `offset` maior que 20 | `403` | `trial_pagination_limit` |
| Chave inexistente ou revogada | `401` | mensagem genérica (não revela existência) |

Se `limit` ou `count` não forem enviados, a API de teste os define automaticamente como 10. A chave é validada em cada solicitação contra o registro de demos.

(**Captura DEMO-05**: uma única execução de `curl` ou Postman contra `https://api.origen.ar/v1/search?q=diabetes&limit=10` com o cabeçalho `X-API-Key` mascarado e a resposta `200` com resultados; legenda sugerida: *«Consulta válida com a chave demo vigente: os erros de vencimento, velocidade, resultados e paginação são explicados na tabela acima.»*; ocultar sempre a chave real)

---

## 4. Verificação para operadores (somente leitura)

- Confirmar na caixa de entrada do solicitante que chegou **apenas uma** mensagem: a de acesso API Demo (sem aviso interno nem confirmação genérica).
- O aviso interno por WhatsApp, se estiver habilitado, inclui `[DEMO 10D EMITIDA]`.
- A solicitação pública e a chave demo ficam no banco de dados; **consultar apenas com `SELECT` e nunca executar SQL em produção**. Desativar uma demo ou reemitir para o mesmo e-mail exige instrução explícita do responsável pelo banco.

## 5. Problemas frequentes

| Sintoma | Causa provável | Ação |
|---|---|---|
| "Já existe uma chave de teste registrada para este e-mail." | O e-mail já emitiu uma demo | Usar o e-mail original ou solicitar acesso comercial; não reenviar com o mesmo e-mail |
| `403 trial_expired` | Passaram 10 dias desde a emissão ou a chave foi desativada | Solicitar acesso comercial (a demo não é reemitida para o mesmo e-mail) |
| `429 rate_limit_exceeded` | Excedeu 1 consulta/segundo ou 100 consultas/dia | Aguardar 1 segundo ou a renovação da janela diária |
| `403 trial_limit_exceeded` / `trial_pagination_limit` | Limite de resultados maior que 10 ou offset maior que 20 | Ajustar os parâmetros aos limites da demo |
| O e-mail não chegou | Falha no envio de e-mail ou filtro de spam | Verificar o log de erro do servidor pela referência; o registro da demo já existe, portanto **não** pode ser reemitido reenviando o formulário |