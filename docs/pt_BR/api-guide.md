# Guia da API - ERM (Gestão de riscos corporativos)

Versão do plugin: 2.10.x · GLPI 12.0.x · PHP 8.2+

Desde a 2.6.0 o plugin publica seus dados e operações na **API de alto nível** do GLPI (a que tem OpenAPI e OAuth 2),
sob o prefixo `/ERM`. Foi pensada para integrações e agentes de IA: segue os mesmos direitos, entidades e regras da
tela, toda escrita pode ser simulada (`dry_run`) e cada recusa traz um código de erro estável.

A API anterior (`apirest.php`, "API antiga") continua funcionando como antes, com duas mudanças descritas na seção 4 e
no CHANGELOG.

## Conteúdo

1. [Habilitar a API e criar o cliente OAuth](#1-habilitar-a-api-e-criar-o-cliente-oauth)
2. [Contas de serviço e agentes de IA](#2-contas-de-serviço-e-agentes-de-ia)
3. [Permissões](#3-permissões)
4. [Aceitar riscos pela API](#4-aceitar-riscos-pela-api)
5. [Convenções](#5-convenções)
6. [Rotas](#6-rotas)
7. [Escrita: resposta, dry_run e códigos de status](#7-escrita-resposta-dry_run-e-códigos-de-status)
8. [Códigos de erro](#8-códigos-de-erro)
9. [Campos](#9-campos)
10. [Limites](#10-limites)
11. [Exemplos](#11-exemplos)

## 1. Habilitar a API e criar o cliente OAuth

1. **Configurar → Geral → API**: ative **Habilitar API** (a de alto nível; a chave "API legada" logo abaixo é outra e
   não é necessária). A tela mostra a URL da API.
2. **Configurar → Clientes OAuth → Adicionar**: dê um nome, escolha a concessão **Senha** (a que este guia usa) e o
   escopo **api**. Salve e copie o **ID do cliente** e o **Segredo do cliente**.
3. Peça um token com o usuário e a senha do usuário do GLPI com o qual a integração vai atuar:

```bash
curl -s -X POST https://glpi.example.com/api.php/token \
  -d grant_type=password \
  -d client_id='<client-id>' \
  -d client_secret='<client-secret>' \
  -d username='svc-erm' \
  --data-urlencode password='<password>' \
  -d scope=api
```

```json
{"token_type":"Bearer","expires_in":3600,"access_token":"<access-token>","refresh_token":"<refresh-token>"}
```

4. Envie o token em cada requisição: `Authorization: Bearer <access-token>`. Quando expirar, peça outro.

O GLPI gera o documento OpenAPI de todas as rotas, as do plugin incluídas, em `https://glpi.example.com/api.php/doc.json`.
A URL da API aceita a versão (`/api.php/v2/ERM/Risk`) ou nenhuma (`/api.php/ERM/Risk`); os exemplos usam a primeira.

Guarde o segredo do cliente e a senha em um gerenciador de segredos, nunca em um repositório.

## 2. Contas de serviço e agentes de IA

Um programa ou agente de IA que usa a API atua **como um usuário do GLPI** e tem exatamente os direitos desse usuário.

- Crie um **usuário dedicado** para cada integração, com um perfil que tenha só os direitos de que precisa (por exemplo,
  leitura do "Registro de riscos corporativos", ou leitura e alteração). Não reutilize a conta de uma pessoa.
- **Não dê às contas de serviço nem de IA o direito "Aceitar riscos"** (`plugin_erm_accept`). A aceitação é uma decisão
  do Comitê de riscos ou da Diretoria. O perfil "ERM - Comité de riesgos" tem esse direito: não o atribua a uma conta de
  serviço.
- Também não lhes dê o direito de alterar "Categorias, apetite e tolerância", a menos que a integração administre de
  fato a política de revisão: com ele o usuário pode mudar a política de revisão (e, no perfil Comitê de riscos, a opção
  descrita na seção seguinte).
- Restrinja a conta por entidade e, se ela só deve ver parte dos riscos, com "Ver próprios".

## 3. Permissões

Ninguém vê nem altera pela API o que não poderia ver ou alterar na tela.

- Os direitos são os mesmos da tela: `plugin_erm` (riscos), `plugin_erm_treatment` (ações, KRIs e medições),
  `plugin_erm_config` (categorias e política de revisão), `plugin_erm_event` (eventos) e `plugin_erm_accept`
  (aceitação).
- As **entidades** são as mesmas: as entidades ativas do usuário. Um registro de uma entidade que o usuário não alcança
  não existe para a API (404).
- **"Ver próprios"** é respeitado nas listas, em cada item e nas ações, KRIs, medições e revisões de um risco. Ações,
  medições e revisões só são alcançadas por um risco que o usuário vê. Para um risco que ele não vê, a resposta é a mesma
  de um risco que não existe (404): a existência de riscos alheios não é revelada. Vale também para o GraphQL (somente leitura), que usa os
  mesmos esquemas.
- Escolha o **perfil e a entidade** com os quais a requisição trabalha por meio de cabeçalhos (devem ser dos que o
  usuário tem):

| Cabeçalho | Valor |
|---|---|
| `GLPI-Profile` | Id do perfil. Se faltar, o perfil padrão do usuário. |
| `GLPI-Entity` | Id da entidade. Se faltar, a entidade padrão do usuário. |
| `GLPI-Entity-Recursive` | `true` para incluir as entidades filhas. |

Os ids de perfil e de entidade são os do GLPI (Administração → Perfis / Entidades).

| Operação | Direito necessário |
|---|---|
| Ler riscos, suas revisões, ações, KRIs e medições; `ReviewCompliance` | Ver riscos (todos ou próprios) |
| Ler eventos | Ver eventos de perda |
| Ler categorias | O mesmo da tela (leitura do registro ou das categorias) |
| Criar / alterar um risco | Criar / atualizar (ou atualizar próprios) riscos |
| Criar / alterar uma ação; registrar uma medição | Criar / atualizar em "Tratamento e acompanhamento", e ver o risco |
| Registrar uma revisão | O direito de atualizar esse risco (responsável, gestor ou comitê) |
| Ler a política de revisão e os pontos de partida | Leitura de "Categorias, apetite e tolerância" e acesso à entidade |
| Salvar a política, antecipar revisões (**também como simulação**) | Atualização de "Categorias, apetite e tolerância" e acesso à entidade |
| Ler riscos negligenciados; simular o escalonamento | Ver riscos (todos ou próprios) |
| Ler os prazos de riscos negligenciados | Leitura de "Categorias, apetite e tolerância" e acesso à entidade |
| Salvar os prazos de riscos negligenciados (**também como simulação**); executar o escalonamento de verdade | Atualização de "Categorias, apetite e tolerância" e acesso à entidade (na execução real, a cada entidade que ela avisaria). Nunca "Aceitar riscos" |

## 4. Aceitar riscos pela API

A opção **Permitir aceitar riscos pela API** decide se a API pode aceitar, revogar ou estender a aceitação de um risco.

- Vem **desativada** por padrão, tanto em uma instalação nova quanto em uma atualização.
- Fica na **aba ERM da entidade raiz** (Administração → Entidades → entidade raiz → ERM), cartão "Aceitação de riscos
  pela API". Só se altera **na tela**, por um usuário que possa atualizar "Categorias, apetite e tolerância" e tenha
  acesso à entidade raiz. Nenhuma API pode modificá-la, nem a configuração geral do GLPI. **O perfil Comitê de riscos
  tem esse direito**, então quem aceita riscos também pode ativar a opção.
- Cada mudança fica **registrada** no histórico da entidade raiz, com quem e quando.
- **Enquanto está desativada**, toda requisição que entra por uma API recusa colocar ou tirar o status `accepted` e
  alterar `acceptance_valid_until`, quaisquer que sejam os direitos do usuário (código `acceptance_not_allowed`). Vale
  para **todas** as APIs do GLPI: a de alto nível (`/ERM`) e a **API antiga (`apirest.php`)**; o GraphQL é somente leitura e não escreve. Na tela nada
  muda.
- **Enquanto está ativada**, aceitar, revogar e estender pela API segue as mesmas regras da tela: o usuário deve ter o
  direito "Aceitar riscos", vale a segregação de funções (não aceitam o responsável, o grupo responsável nem os
  responsáveis por ações e KRIs) e a decisão de tratamento deve ser "Aceitar". O histórico do risco indica que a mudança
  foi feita pela API.
- A **revogação automática** (quando muda o que foi aceito) funciona nos dois casos: a resposta traz o aviso
  `acceptance_revoked`.

Ative a opção só se entender a consequência: **qualquer programa ou agente de IA que use um usuário com o direito
"Aceitar riscos" poderá aceitar riscos.** A tela avisa isso junto à caixa de seleção.

## 5. Convenções

- URL base: `https://glpi.example.com/api.php/v2`. Conteúdo: JSON (`Content-Type: application/json` nos corpos;
  qualquer outro tipo de corpo é recusado com `invalid_value`).
- As listas aceitam os parâmetros padrão do GLPI: `filter` (RSQL, por exemplo `filter=status==in_treatment`), `start`,
  `limit` e `sort`. A resposta traz `Content-Range` (`0-49/130`) e é `206` quando há mais linhas do que as devolvidas. As
  revisões e medições de um risco ou KRI são listadas da mais antiga para a mais recente, só com `start` e `limit`.
- **Lê-se com objetos, escreve-se com inteiros.** Nas leituras, os registros relacionados são objetos
  `{"id":..,"name":..}` (`entity`, `category`, `owner`, `group`). Nas escritas envia-se o **id inteiro**
  (`"owner": 7`, `"category": 3`); `0` ou `null` os esvazia. Nesses objetos só `id` e `name` podem ser selecionados ou
  filtrados.
- Filtrar por uma propriedade que o esquema não expõe é **ignorado** (não é um erro): confira o resultado.
- As datas são `AAAA-MM-DD`; os carimbos de data e hora são lidos em ISO 8601. Uma cadeia vazia ou `null` esvazia uma
  data.
- O texto de `message` segue o idioma da requisição (`Accept-Language`) ou do usuário. Não programe contra ele: use
  `code` e `field`.

## 6. Rotas

Todas as rotas começam com `/ERM`. Os `{id}` são inteiros.

### Leitura

| Rota | O que devolve | Parâmetros |
|---|---|---|
| `GET /Risk` | Riscos | `filter`, `start`, `limit`, `sort` |
| `GET /Risk/{id}` | Um risco | |
| `GET /Risk/{id}/Review` | Revisões do risco, da mais antiga para a mais recente | `start`, `limit` |
| `GET /Action`, `GET /Action/{id}` | Ações de tratamento | como `/Risk` |
| `GET /Action/{id}/Item` | Trabalho associado à ação (chamados e tarefas de projeto) que o usuário vê, mais `hiddenCount` | |
| `GET /Indicator`, `GET /Indicator/{id}` | KRIs | como `/Risk` |
| `GET /Indicator/{id}/Value` | Medições de um KRI, da mais antiga para a mais recente | `start`, `limit` |
| `GET /Event`, `GET /Event/{id}` | Eventos de perda | como `/Risk` |
| `GET /Category`, `GET /Category/{id}` | Categorias (`plugin_erm_categories_id` é o id do pai) | como `/Risk` |
| `GET /ReviewCompliance` | Cumprimento das revisões (abaixo) | `entity` (opcional) |
| `GET /Entity/{id}/ReviewPolicy` | Política de revisão da entidade | |
| `GET /ReviewPolicy/Preset/{name}` | Células de um ponto de partida (`standard`, `demanding` ou `annual`). Não salva nada | `entity` (opcional) |
| `GET /Risk/Neglected` | Riscos que ninguém está tratando, do mais urgente ao menos (abaixo) | `entities_id`, `level`, `reason` (opcionais) |
| `GET /Entity/{id}/NeglectPolicy` | Matriz de prazos de riscos negligenciados da entidade (abaixo) | |

**`GET /ReviewCompliance`** trabalha sobre os riscos que não estão excluídos nem encerrados e que o usuário vê, nas
entidades ativas ou na indicada em `entity` (exige-se acesso a ela). Devolve:

| Campo | Significado |
|---|---|
| `active` | Riscos considerados |
| `current` | Riscos cuja data de revisão é hoje ou posterior (sem data, não está em dia) |
| `reviewed` | Revisões feitas nos últimos 12 meses |
| `onTime` | Dessas, as feitas até a data limite (a primeira revisão de um risco conta como no prazo) |
| `lateReviewIds` | Ids dos riscos com pelo menos uma revisão atrasada nos últimos 12 meses |
| `notCurrentIds` | Ids dos riscos com a data de revisão vencida ou sem data |

**`GET /Category/{id}`** usa o mesmo esquema da lista; seus campos estão na seção 9.

**`GET /Entity/{id}/ReviewPolicy`** devolve `entity` `{id,name}`, `eventDays` (`own`: valor da entidade ou `null`;
`effective`: o que se aplica) e `rows`: uma linha por categoria raiz mais a linha geral (`id` 0), cada uma com suas
`cells`: `level` (`low`, `medium`, `high`, `critical`), `input` (valor salvo por esta entidade, vazio se herda),
`effective` (meses que se aplicam) e `origin` (`own`, `inherited` ou `starter`). Só entram as categorias que a entidade
pode usar. Uma entidade que não existe e uma que o usuário não alcança recebem a mesma resposta (403).

### Escrita

| Rota | O que faz | Corpo |
|---|---|---|
| `POST /Risk` | Cria um risco | Campos do risco (seção 9) |
| `PATCH /Risk/{id}` | Altera os campos enviados | Campos do risco |
| `POST /Risk/{id}/Review` | Registra uma revisão (uma foto do risco; as revisões não se alteram) | `comment` (obrigatório), `review_date`, `next_review_date`, `conclusion`, `participants` |
| `POST /Action` | Cria uma ação de um risco (toma a entidade do risco) | `risk` (obrigatório, id do risco) e campos da ação |
| `PATCH /Action/{id}` | Altera os campos enviados (não se mudam o risco nem a entidade) | Campos da ação |
| `POST /Action/{id}/Item` | Vincula um chamado ou uma tarefa de projeto à ação | `itemtype` (`Ticket` ou `ProjectTask`), `items_id` (obrigatórios), `comment` (até 255 caracteres) |
| `DELETE /Action/{id}/Item/{linkId}` | Remove um vínculo (não apaga o chamado nem a tarefa) | nenhum |
| `POST /Indicator/{id}/Value` | Registra uma medição de um KRI | `value` (obrigatório), `value_date`, `comment` |
| `PUT /Entity/{id}/ReviewPolicy` | Salva células da política de revisão | `cells`, `event_review_days` |
| `POST /Entity/{id}/ReviewPolicy/BringForward` | Antecipa a próxima revisão dos riscos que excedem a política | nenhum |
| `PUT /Entity/{id}/NeglectPolicy` | Salva células da matriz de prazos de riscos negligenciados | `cells` |
| `POST /Risk/Neglected/Escalate` | Avisos do escalonamento de riscos negligenciados: é uma simulação a menos que se envie `dry_run=false` | `entities_id`, `level`, `reason` (opcionais) |

Todas aceitam `dry_run` (seção 7), por padrão `false`, exceto em `BringForward` e `Escalate`, onde é `true`. **Não** é possível pela API excluir nem expurgar, escrever eventos, definir KRIs,
vínculos de um risco com outros itens (exceto o trabalho de uma ação), documentos, sistemas de IA nem relatórios.

**`PUT /Entity/{id}/ReviewPolicy`**
- `cells` deve ser um objeto JSON (um array JSON é rejeitado com `invalid_value`) `{"<categoryId>": {"<level>": meses|null}}`. A categoria `0` é a linha geral. Os meses são
  inteiros de 1 a 36; `null` faz a célula herdar. As células que não são enviadas não são tocadas.
- `event_review_days` (dias que um evento conta, de 1 a 365; `null` herda) só muda se for enviado.
- Tudo é validado antes de salvar e salvo em uma única transação: se uma célula estiver errada, nada é salvo.
- Um corpo vazio (ou sem mudanças) é `ok` e não deixa histórico.

**`POST /Entity/{id}/ReviewPolicy/BringForward`** antecipa para hoje mais seus meses a próxima revisão dos riscos da
entidade (e de suas entidades filhas) que excedem a política. Nunca atrasa uma data. **É uma simulação, a menos que se
envie `dry_run=false`.** Devolve `moved` e `skipped` (totais), `ids` (movidos, ou que seriam movidos) e `skippedIds`
(omitidos porque o usuário não pode alterá-los). Os ids só incluem riscos que o usuário vê; os totais podem incluir
riscos de entidades filhas que o usuário não alcança, que são contados mas não nomeados.

### Riscos negligenciados

Um risco está negligenciado quando um motivo (parado no status, revisão vencida, ação vencida ou sem responsável,
impacto alto sem tratamento) durou pelo menos o prazo do seu nível e tipo; os riscos encerrados e aceitos nunca contam
(as regras são explicadas no [manual do usuário](user-manual.md#52-riscos-negligenciados)). Os prazos vêm de uma matriz
por entidade, categoria raiz e nível, com valores iniciais de 7, 15, 45 e 90 dias (Crítico, Alto, Médio, Baixo) e uma
faixa de 1 a 365. Os níveis 1, 2 e 3 são atingidos em 1, 2 e 3 vezes o prazo, contados desde o dia em que o motivo
começou.

**`GET /Risk/Neglected`** devolve um array JSON (vazio se não houver nenhum) com os riscos que o usuário pode ver, do
mais urgente ao menos. Filtros na URL: `entities_id` (a entidade e as suas filhas), `level` (`low`, `medium`, `high`,
`critical`: o nível residual do risco, senão o inerente, senão médio) e `reason` (`stalled_state`, `overdue_review`,
`overdue_action`, `no_treatment`). Um filtro desconhecido ou um valor inválido é `unknown_field` ou `invalid_value`
(422); uma entidade fora de alcance ou inexistente é `not_allowed` (403), com `{"errors":[{"code","field","message"}]}`.
Campos de cada item (seção 9): `id`, `name`, `entities_id`, `level`, `owner_id`, `deadline_days`, `escalation_level`,
`urgency` e `reasons`.

**`POST /Risk/Neglected/Escalate`** calcula os avisos do escalonamento: quem seria avisado, em que nível e por quê.
**É uma simulação a menos que se envie `dry_run=false`**, e uma simulação não envia nem escreve nada. Aceita os mesmos
filtros da lista, no corpo (`entities_id`, `level`, `reason`), e responde
`{"ok", "dryRun", "sent", "plan": [{"risk_id", "level", "reason", "days", "recipients": [userId...]}]}`: `plan` tem um
aviso por risco e motivo, `recipients` são ids de usuário limitados a quem pode ver o risco, e `sent` é a quantidade de
avisos realmente enviados (0 em uma simulação). A execução real:
- exige o direito de alterar a configuração do ERM ("Categorias, apetite e tolerância" com Atualizar) **em cada entidade
  dos avisos que enviaria**, e nunca o direito de aceitar riscos; caso contrário responde `not_allowed` (403) e não envia
  nada;
- só envia se o administrador ativou as notificações do GLPI e a notificação de escalonamento (criada inativa: guia de
  administração, 5.1); caso contrário `sent` é 0 e **nada é registrado como enviado**;
- registra cada aviso enviado (não repete o mesmo nível e motivo antes de 7 dias, nem envia um nível menor depois de um
  maior) e deixa uma linha no histórico do risco;
- roda com os direitos do usuário. A ação automática diária `ermescalate` é a que avisa todas as entidades; esta rota é
  para uso sob demanda.

Uma recusa vem com `"ok": false`, `"sent": 0` e `"plan": []`. A simulação só exige leitura de riscos. `dry_run` aceita os
mesmos valores e grafias das demais escritas (seção 7).

**`GET /Entity/{id}/NeglectPolicy`** devolve `entity` `{id,name}` e `rows`: uma linha por categoria raiz (com `key`, a
chave de texto da categoria, e `name`) mais a linha geral (`key` `*`), cada uma com as suas `cells`: `level` (`low`,
`medium`, `high`, `critical`), `input` (valor salvo por esta entidade, como texto, vazio se herda), `effective` (dias que
valem) e `origin` (`own`, `inherited` ou `starter`). Exige leitura de "Categorias, apetite e tolerância" e acesso à
entidade; uma entidade que não existe e uma que o usuário não alcança recebem a mesma resposta (403).

**`PUT /Entity/{id}/NeglectPolicy`**
- O corpo só aceita `cells`: um objeto JSON `{"<chaveDaCategoria>": {"<nível>": dias|null}}`, onde `*` é a linha geral e
  as chaves são as que o `GET` devolve. Os dias são inteiros de 1 a 365 (um inteiro ou um texto de dígitos); `null` (ou o
  texto vazio) faz a célula herdar. As células que não são enviadas não são tocadas.
- Tudo é validado antes de salvar e salvo em uma transação: se uma célula estiver errada, nada é salvo. Os erros são
  `invalid_days`, `unknown_level` e `unknown_category`, com `field` `cells.<chaveDaCategoria>.<nível>`
  (`cells.<chaveDaCategoria>` para o último); outro campo do corpo é `unknown_field`, e um `cells` que não é um objeto,
  `invalid_value`.
- Exige "Categorias, apetite e tolerância" com Atualizar e acesso à entidade (**também como simulação**). Um corpo vazio
  é `ok` e não deixa histórico; cada mudança deixa uma linha no histórico da entidade. A resposta é a de toda escrita
  (seção 7); `id` é o id da entidade.

### Normas

O catálogo de normas (manual do usuário, 5.3) tem seis rotas. O idioma dos nomes é o do usuário do token. O conteúdo
que acompanha o plugin é um rascunho a ser validado por quem conhece a norma e um guia que não substitui a norma.
**As normas próprias são criadas, alteradas e apagadas somente na tela da entidade, não pela API nesta versão.**

**`GET /Standards`** devolve uma lista com as normas disponíveis para a entidade ativa do token, ou a de
`entities_id`: `key`, `number`, `title`, `managed_in_grc`, `custom`, `active` e `area_count`. Uma entidade fora de
alcance é `not_allowed` (403) e um parâmetro desconhecido `unknown_field` (422), com `{"errors":[{"code","field","message"}]}`.

**`GET /Standards/{key}/Coverage`** devolve a cobertura de uma norma **ativa**: `standard`, `summary` (áreas
`uncovered`, `at_risk` e `covered`) e `areas`, cada uma com `key`, `name`, `summary`, `state`, `counts` (`treated`,
`untreated`, `pending`) e `risks` (`id`, `name`, `state`). Só são contados ou listados os riscos que o usuário pode ler.
Uma norma gerida no GRC Manager não tem áreas. Uma norma desconhecida ou inativa é `not_found` (404). Filtro:
`entities_id` (a entidade e suas filhas). As regras são as da tela (manual do usuário, 5.3).

Desde a 2.12.0 cada área traz também `evidence` e cada risco `gaps`, e a resposta acrescenta `evidence_summary`.
`evidence` é `proven` ou `unproven` nas áreas **cobertas** e `null` nas parciais ou descobertas. `gaps` é `null` em um
risco não tratado e, em um tratado, a lista do que falta: `review` (sem revisão registrada cuja próxima
data não passou) e/ou `work` (sem ação não cancelada com um chamado ou uma tarefa de projeto vinculados, iniciados ou
encerrados); lista vazia significa com respaldo (um risco encerrado ou aceito sempre a tem vazia). `evidence_summary` é
`{"proven": n, "unproven": n}` sobre as áreas cobertas. `summary`, `state` e `counts` não mudam e valem os mesmos
direitos de leitura. Não é uma medida de conformidade (manual do usuário, 5.3).

**`GET /Standards/Overview`** (2.11.0) devolve `standards`: uma linha por norma ativa com `key`, `number`, `title`,
`basis` (`areas`: por áreas vinculadas a riscos; `grc`: por testes de efetividade do GRC Manager), `full`, `partial`,
`none` e `total`. Somente a linha `grc` (ISO 27001) traz também `themes` (`A.5` a `A.8`, cada um com `full`, `partial`,
`none`, `total` e `risks`); essa linha aparece apenas se o GRC Manager estiver ativo e o usuário puder lê-lo. Filtro:
`entities_id` (a entidade e suas filhas). Os números de controles da 27001 (`full`, `partial`, `none`, `total`) são globais ao GRC
Manager e o filtro de entidade não os altera; `themes.*.risks` conta vínculos controle-risco (um risco vinculado a dois
controles de um tema conta duas vezes) dos riscos do GRC que o usuário vê nas entidades ativas da sessão, e o filtro
também não o altera. Os controles com código fora de A.5 a A.8 contam em `total` mas em nenhum tema, então os temas
podem somar menos que `total`. Sem números do GRC a linha da 27001 não aparece. Uma entidade fora do
escopo é `not_allowed` (403) e um parâmetro desconhecido ou um `entities_id` inválido, `unknown_field` /
`invalid_value` (422). `Overview` não é uma chave de norma. As regras estão no manual do usuário, 5.3.

**`GET /Risk/{id}/StandardAreas`** devolve `risk_id`, `links` (`standard`, `area`, `standard_number`, `standard_title`,
`area_name`, `summary`, `orphan` e `standard_active`) e `suggestions` (o mesmo sem os dois últimos). Exige acesso de
leitura ao risco; um que não existe e um que o usuário não pode ler dão o mesmo 404. **Uma sugestão é uma proposta: nunca
é vinculada sozinha.**

**`PUT /Risk/{id}/StandardAreas`** **substitui todo o conjunto** de áreas do risco pelo que é enviado:

```json
{"links": [{"standard": "iso9001", "area": "supplier_reliability"}], "dry_run": false}
```

- **É uma simulação, a menos que se envie `dry_run=false`** (como `BringForward`): uma simulação valida, informa e não
  altera nada. `dry_run` é lido como na seção 7; valores estranhos (`null`, `""`, uma lista, `"maybe"`) são
  `invalid_value` e nada é alterado.
- Exige o direito de editar a avaliação do risco, não apenas de aceitá-lo: um perfil só com o direito de aceitação é
  recusado (**também como simulação**). Cada par **novo** deve existir no catálogo da
  entidade do risco e sua norma deve estar ativa ali: senão, `unknown_area` ou `standard_inactive`, com `standard` e
  `area` no erro. **Os pares já vinculados são mantidos** se reenviados, mesmo que a norma tenha sido desativada ou a área
  tenha saído do catálogo; deixar um par de fora o remove.
- A resposta: `ok`, `dryRun`, `saved` (vínculos acrescentados), `removed` (retirados), `removedLinks` (os pares
  removidos, ou que seriam) e `errors` (`code`, `standard`, `area`, `field`, `message`). Cada mudança deixa uma linha no
  histórico do risco. Outro campo no corpo é `unknown_field`; um `links` que não é uma lista, ou um item que não tem
  exatamente `standard` e `area`, `invalid_value`.

**`GET /Entity/{id}/Standards`** devolve `entity` `{id,name}` e `standards`: de cada uma `key`, `number`, `title`,
`custom`, `managed_in_grc`, `explicit` (a escolha própria desta entidade: `true`, `false` ou `null` se herda),
`effective` (o que vale) e `source_entity` (a entidade cuja escolha vale; `null` se ninguém escolheu, pois uma norma é
**inativa por padrão**). Exige o direito de configuração do ERM (**Categorias, apetite e tolerância**) e acesso à
entidade; uma entidade que não existe e uma fora de alcance recebem o mesmo 403.

**`PUT /Entity/{id}/Standards`** corpo `{"standards": {"iso9001": true, "iso37001": false, "iso37301": null}}`: `true`
ativa, `false` desativa, `null` remove a escolha da entidade para que herde; as chaves não enviadas não são tocadas.
Tudo é validado primeiro e salvo em uma única transação. Uma chave desconhecida é `unknown_key` (422, `field`
`standards.<chave>`); um valor que não seja `true`, `false` nem `null`, `invalid_value`. Exige o direito de configuração
com Atualizar na entidade (**também como simulação**). **Aqui o padrão é aplicar** (`dry_run=true` simula), ao contrário
de `PUT /Risk/{id}/StandardAreas`. A resposta é a de toda escrita (seção 7); cada mudança deixa uma linha no histórico
da entidade.

Nenhuma das rotas cria direitos: as contas de serviço e de IA continuam sem o direito de aceitar riscos e nada disso o
usa.

## 7. Escrita: resposta, dry_run e códigos de status

Toda escrita responde o mesmo JSON (`BringForward` acrescenta seus contadores):

```json
{"ok": false, "dryRun": true, "id": null,
 "errors":   [{"code": "acceptance_not_allowed", "field": "status", "message": "..."}],
 "warnings": []}
```

| Campo | Significado |
|---|---|
| `ok` | `true` se a mudança foi aplicada (ou, em uma simulação, seria aplicada) |
| `dryRun` | `true` se foi uma simulação |
| `id` | Id do item criado ou alterado; `null` em uma simulação ou quando `ok` é `false` |
| `errors` | O que foi recusado: `code` (estável), `field` (campo do corpo, ou `null`) e `message` |
| `warnings` | O que a mudança fez além do pedido (por exemplo `acceptance_revoked`). Vazio se `ok` é `false` |

| Status | Quando |
|---|---|
| `201` | Criado (`POST` que não é simulação) |
| `200` | Alterado, ou simulação bem-sucedida de qualquer escrita |
| `403` | Falta um direito (`not_allowed`) |
| `404` | O item ou seu risco não existe ou não pode ser visto (`not_found`) |
| `422` | Uma regra ou a validação recusou (qualquer outro código) |

Um status de erro sempre vem com `"ok": false` e nada é salvo.

### dry_run

`dry_run=true` executa a operação real, com as mesmas regras, **dentro de uma transação que é desfeita**: não deixa
dados, nem histórico, nem notificações na fila. Vai no corpo (`"dry_run": true`) ou na URL (`?dry_run=true`).

- Valores aceitos: `true`, `1`, `"1"`, `"true"` (simula) e `false`, `0`, `"0"`, `"false"` (aplica). Qualquer outro,
  incluindo `"si"`, `"yes"`, um valor vazio ou uma lista, é recusado com `invalid_value` em `dry_run` e **nada é
  escrito**. O mesmo se o corpo e a URL se contradizem, ou se o nome está escrito de outro modo (`dryRun`, `dry-run`).
- **Por padrão aplica-se**, exceto em `BringForward` e `Escalate`, onde o padrão é `true` (simulação): envie `dry_run=false` para
  mover as datas.
- Uma simulação também informa os erros que a escrita real informaria.
- O que uma simulação **não desfaz**: as chamadas que outros plugins fazem a partir de seus ganchos para fora (mensagens,
  chamadas a outros sistemas), porque saem do banco de dados; e os **identificadores consumidos** (uma criação simulada
  gasta um id autoincremental, de modo que o próximo id real pode pular números).

## 8. Códigos de erro

`field` é o nome usado no corpo (`entity`, `category`, `owner`, `group` e os demais) ou, na política,
`cells.<categoria>.<nível>` / `event_review_days`; é `null` quando o erro é da requisição inteira.

| Código | Status | Significado |
|---|---|---|
| `not_found` | 404 | O item não existe ou o usuário não o vê (também o risco ou KRI pai) |
| `not_allowed` | 403 | Falta um direito, uma `entity` fora de alcance ou inexistente (a mesma resposta para ambas), ou um campo que o usuário não pode alterar (por exemplo, quem só tem o direito de aceitar alterando a avaliação, ou alterando `is_recursive` sem direito de compartilhar). Também a revisão de um risco que o usuário não pode atualizar |
| `invalid_value` | 422 | Valor fora da lista (status, tratamento, velocidade, tendência, conclusão...), de tipo errado, fora de faixa (notas de 0 a 5), longo demais, uma `category`, `owner` ou `group` que não existe ou não é válida para a entidade, um corpo que não é JSON, um `dry_run` inválido ou um `cells` malformado |
| `unknown_field` | 422 | O corpo ou a URL traz um campo ou parâmetro que a rota não conhece (também `entity` em um `PATCH`, ou `risk` no `PATCH` de uma ação) |
| `read_only_field` | 422 | O campo é calculado ou interno (`id`, pontuações, níveis, `users_id_acceptance`, datas de criação...) e não pode ser escrito |
| `name_required` | 422 | Um texto obrigatório está vazio (`name` do risco ou da ação) |
| `invalid_date` | 422 | Uma data que não é `AAAA-MM-DD` ou que não existe (por exemplo `2027-02-30`) |
| `invalid_amount` | 422 | Um valor que não é um número (regra do modelo; nas rotas `/ERM` costuma sair antes `invalid_value`) |
| `code_taken` | 422 | O `code` do risco já é usado na entidade |
| `entity_not_allowed` | 422 | Regra do modelo para mover um item a uma entidade a que o usuário não tem acesso (em `/ERM` a entidade é recusada antes, com `not_allowed`) |
| `invalid_risk` | 422 | O risco da ação ou da revisão não é válido ou não pode ser visto |
| `comment_required` | 422 | Uma revisão sem comentário |
| `treatment_plan_required` | 422 | Um risco com tratamento "Mitigar" ou "Transferir" não pode ser encerrado sem plano de tratamento |
| `acceptance_not_allowed` | 422 | A opção "Permitir aceitar riscos pela API" está desativada (seção 4) |
| `acceptance_right_missing` | 422 | Aceitar ou revogar sem o direito "Aceitar riscos", ou definir `acceptance_valid_until` sem ele |
| `acceptance_treatment_required` | 422 | Para aceitar, a decisão de tratamento deve ser "Aceitar" |
| `acceptance_date_invalid` | 422 | `acceptance_valid_until` deve ser uma data futura, e só existe em um risco aceito |
| `segregation_of_duties` | 422 | O usuário está vinculado ao risco (responsável, grupo responsável, responsável por uma ação ou KRI) e não pode aceitá-lo |
| `invalid_days` | 422 | `event_review_days` fora de 1 a 365 (também ao salvar pela tela ou pela API antiga), ou uma quantidade de dias da matriz de riscos negligenciados que não é um inteiro de 1 a 365 |
| `invalid_months` | 422 | Uma célula da política não é um inteiro de 1 a 36 (o texto vazio não é `null`) |
| `unknown_level` | 422 | O nível de uma célula (política de revisão ou prazos de riscos negligenciados) não é `low`, `medium`, `high` nem `critical` |
| `unknown_category` | 422 | A categoria de uma célula não existe, ou a entidade não pode usá-la (nos prazos de riscos negligenciados é a chave da categoria, ou `*`) |
| `unknown_preset` | 404 | O ponto de partida não é `standard`, `demanding` nem `annual` (só em `GET /ReviewPolicy/Preset/{name}`) |
| `invalid_itemtype` | 422 | `itemtype` não é `Ticket` nem `ProjectTask` (somente em `POST /Action/{id}/Item`) |
| `invalid_target` | 422 | O chamado ou a tarefa não existe, o usuário não o vê, é um modelo ou o id não é um inteiro: a mesma resposta em todos os casos |
| `already_linked` | 422 | Esse trabalho já está vinculado à ação |
| `unknown_area` | 422 | A área não existe no catálogo da entidade do risco (`PUT /Risk/{id}/StandardAreas`) |
| `standard_inactive` | 422 | A norma de um par novo não está ativa para a entidade do risco |
| `invalid_pair` | 422 | Um vínculo sem norma ou sem área |
| `unknown_key` | 422 | A chave da norma não existe para a entidade (`PUT /Entity/{id}/Standards`) |
| `rule_rejected` | 422 | Uma regra recusou a mudança sem indicar o motivo |

O código `ticket_rejected` existe apenas para a tela (criar um chamado a partir da ação); nenhuma rota da API cria chamados, então a API nunca o devolve. Um `linkId` que não pertence à ação devolve `not_found`.

Aviso:

| Código | Significado |
|---|---|
| `acceptance_revoked` | O risco mudou depois de sua aceitação (avaliação, impacto econômico, decisão de tratamento, responsável ou grupo), então a aceitação foi revogada e o risco voltou a "Avaliado". O Comitê deve aceitá-lo de novo. A mudança foi salva |

Notas: `acceptance_*` e `segregation_of_duties` são as regras da tela. As regras incluem ainda `review_immutable` (uma
revisão registrada não pode ser alterada), que nenhuma rota `/ERM` pode provocar porque nenhuma altera uma revisão. Uma
recusa anterior à operação (sem direito, sem `id`, corpo inválido) traz o mesmo JSON. As rotas de **leitura** respondem
com o erro padrão do GLPI (`{"status":..,"title":..,"detail":..}`, por exemplo 404 para um risco que não se vê), e as
leituras da política e do ponto de partida respondem `{"errors":[{"code","field","message"}]}` com 403 ou 404.

## 9. Campos

### Risco (`/Risk`)

A leitura devolve todos estes. A escrita aceita os que não são somente leitura.

| Campo | Tipo | Escrita | Notas |
|---|---|---|---|
| `id` | inteiro | não | |
| `code` | texto, até 32 | sim | Vazio ao criar: é atribuído sozinho |
| `name` | texto, até 255 | sim | Obrigatório |
| `description`, `causes`, `consequences`, `existing_controls`, `justification` | texto | sim | |
| `entity` | `{id,name}` / inteiro | só ao criar | Padrão: a entidade ativa. Não muda depois |
| `is_recursive` | booleano | sim | Compartilhado com as entidades filhas. **Padrão `false` ao criar** |
| `is_deleted` | booleano | não | |
| `category`, `owner`, `group` | `{id,name}` / inteiro | sim | |
| `inherent_probability`, `inherent_impact`, `residual_probability`, `residual_impact`, `target_probability`, `target_impact` | inteiro de 0 a 5 | sim | 0 = não avaliado |
| `inherent_score`, `inherent_level`, `residual_score`, `residual_level`, `target_score`, `target_level` | | não | Calculados |
| `control_effectiveness` | texto | sim | `""`, `none`, `low`, `medium`, `high` |
| `velocity` | texto | sim | `""`, `immediate`, `short`, `medium`, `long` |
| `trend` | texto | sim | `""`, `up`, `stable`, `down` |
| `treatment` | texto | sim | `""` (sem decisão), `mitigate`, `transfer`, `avoid`, `accept` |
| `status` | texto | sim | `identified`, `assessed`, `in_treatment`, `accepted`, `closed` (`accepted` está sujeito à seção 4) |
| `economic_impact_min`, `economic_impact_max` | número | sim | |
| `target_date`, `review_date`, `last_review_date` | data | sim | `review_date` é a próxima revisão; a política a atribui se não for enviada |
| `acceptance_valid_until` | data | sim | Sujeita à seção 4 |
| `users_id_acceptance`, `date_acceptance` | | não | Quem aceitou e quando |
| `date_creation`, `date_mod` | carimbo de data e hora | não | |

### Ação (`/Action`)

`id`, `plugin_erm_risks_id` (leitura; ao criar é enviado como `risk`), `entity` (leitura; a ação toma a entidade do seu
risco), `name` (obrigatório), `owner`, `due_date`, `status` (`planned`, `in_progress`, `done`, `cancelled`),
`completion_date`, `cost`, `comment`, `date_creation`, `date_mod`. Uma ação criada já em `done` não recebe sozinha a
data de conclusão (como na tela); uma que passa a `done` recebe, se não tinha.

### Trabalho associado e execução (`/Action/{id}/Item`, `execution`)

**`execution`** vem em `GET /Action` e `GET /Action/{id}` (somente leitura). É o status calculado da ação a partir do
trabalho vinculado, calculado com todos os dados reais:

```json
{"status":"delayed","declared":"in_progress","flags":["declared_done_work_pending"],
 "counts":{"total":3,"closed":1,"started":1,"notStarted":1,"removed":0,"overdue":1,"unassigned":0},
 "workClosedOn":null,"onTime":null,"nextDue":"2027-01-15"}
```

`status` é `no_work`, `done`, `delayed`, `in_progress` ou `planned`; `flags`, entre `declared_done_work_pending`,
`work_done_not_declared`, `overdue_without_work`, `work_removed` e `close_date_unknown` (os três primeiros são
divergências); `workClosedOn` e `nextDue` são datas `AAAA-MM-DD` ou `null`; `onTime` é `true`, `false` ou `null`. As
regras são as do manual do usuário (5.1). **Não é pesquisável nem filtrável e o GraphQL não o devolve.** É informativo:
não altera `status`. Sem ids nem títulos do trabalho.

**`GET /Action/{id}/Item`** devolve `{"items":[{"id","itemtype","items_id","state","dueDate","closedOn","comment"}],"hiddenCount":n}`.
`id` é o do vínculo, `state` é `missing`, `removed`, `closed`, `started` ou `not_started` e as datas são `AAAA-MM-DD`.
O trabalho que o usuário não vê não é listado (nem `itemtype`, nem `items_id`, nem título): apenas é contado em
`hiddenCount`. É preciso ter o direito de ver ações (senão, 403 `not_allowed`); uma ação ou um risco que o usuário não vê dá 404
`not_found`. O trabalho excluído do GLPI (`state` `missing`) continua sendo listado.

**`POST /Action/{id}/Item`** responde `201` com o id do vínculo. É preciso poder atualizar a ação e ver o trabalho. Um
`itemtype` fora da lista dá `invalid_itemtype`; um `items_id` que não existe, que o usuário não vê, de um modelo ou que
não é um inteiro dá `invalid_target` (a mesma resposta em todos os casos, para não revelar se existe); vincular duas
vezes o mesmo trabalho dá `already_linked`. **`DELETE`** responde `200`; um `linkId` que não é dessa ação dá
`not_found`, e remover um vínculo de trabalho que o usuário não vê dá `not_allowed` (a menos que o trabalho não exista
mais ou esteja na lixeira). As duas escritas aceitam `dry_run`.

**Não há rota para criar chamados.** Crie o chamado com a API do GLPI e vincule-o depois com
`POST /ERM/Action/{id}/Item` (criá-lo a partir da ação na tela tem suas próprias verificações). Os vínculos vistos pela
API antiga do GLPI seguem a mesma regra: a lista da API antiga só devolve os vínculos com trabalho que o usuário pode ler (os demais não são listados nem contados), e um vínculo lido diretamente omite `itemtype`, `items_id` e o comentário do trabalho que não é legível.

### KRI (`/Indicator`, somente leitura)

`id`, `plugin_erm_risks_id`, `name`, `unit`, `direction`, `threshold_warning`, `threshold_critical`, `frequency`,
`source`, `savedsearches_id`, `owner`, `comment`, `date_creation`, `date_mod`.

### Medição (`/Indicator/{id}/Value`)

`id`, `plugin_erm_indicators_id`, `value_date` (padrão: hoje), `value` (obrigatório, um número), `comment`,
`date_creation`.

### Revisão (`/Risk/{id}/Review`)

Leitura: `id`, `plugin_erm_risks_id`, `review_date`, `owner` (quem a registrou), `participants`, `conclusion`,
`comment`, a foto da avaliação naquele momento (`inherent_*`, `residual_*`, `target_score`, `target_level`, `status`,
`treatment`), `next_review_date`, `due_date` (a data vigente quando foi registrada), `date_creation`.
Escrita: `review_date` (padrão: hoje), `next_review_date` (padrão: a que a política dá), `conclusion` (`unchanged`,
`updated`, `escalated`, `close`), `participants`, `comment` (obrigatório).

### Evento (`/Event`, somente leitura)

`id`, `name`, `description`, `root_cause`, `entity`, `is_recursive`, `is_deleted`, `event_type`, `status`,
`occurrence_date`, `detection_date`, `category`, `owner`, `gross_loss`, `recoveries`, `net_loss`, `date_creation`,
`date_mod`.

### Categoria (`/Category`, `/Category/{id}`, somente leitura)

`id`, `name`, `completename` (caminho completo), `plugin_erm_categories_id` (pai, 0 para uma raiz), `level`, `entity`,
`is_recursive`, `comment`, `appetite_level`, `tolerance_level`, `appetite_statement`, `date_creation`, `date_mod`.

### Risco negligenciado (`/Risk/Neglected`, somente leitura)

| Campo | Significado |
|---|---|
| `id`, `name`, `entities_id` | Id, nome e entidade do risco |
| `level` | `low`, `medium`, `high` ou `critical`: nível residual, senão o inerente, senão médio |
| `owner_id` | Proprietário do risco (0 se não tem) |
| `deadline_days` | Dias que um motivo pode durar antes do primeiro aviso, conforme a matriz de prazos |
| `escalation_level` | 1 (proprietário), 2 (grupo ou supervisor) ou 3 (Comitê): o mais alto atingido por algum motivo |
| `urgency` | Número para ordenar, do maior para o menor (cresce com o nível e com quantas vezes o prazo foi ultrapassado) |
| `reasons` | Lista de `{reason, since, days}`: o motivo (`stalled_state`, `overdue_review`, `overdue_action`, `no_treatment`), a data em que começou (`AAAA-MM-DD`) e os dias desde então; somente os motivos que alcançaram o prazo |

## 10. Limites

- **Parâmetros repetidos na URL não são detectados**: com `?dry_run=true&dry_run=false` o servidor recebe um só valor.
  Envie cada parâmetro uma vez, e de preferência `dry_run` no corpo.
- **Um usuário com "Ver próprios" que cria um risco recebe seu `id`** mesmo que depois não o veja (por exemplo, se não se
  colocou como responsável). A tela permite o mesmo.
- `is_recursive` é `false` por padrão ao criar.
- Filtrar por uma propriedade não exposta é ignorado; as listas de revisões e medições não têm `limit` máximo.
- Um `PATCH` ou `PUT` vazio é `ok` e não salva nem registra nada.
- Uma **simulação** não desfaz o que sai do banco de dados (ganchos de outros plugins) e consome ids (seção 7).
- A validação descrita aqui (campos desconhecidos ou somente leitura, valores fora da lista) só vale nas rotas `/ERM`.
  A tela e a API antiga mantêm seu comportamento, exceto a opção de aceitação e a faixa de `event_review_days`.

## 11. Exemplos

Os exemplos usam `https://glpi.example.com`, um token em `$TOKEN` e, quando necessário, os cabeçalhos
`GLPI-Profile` e `GLPI-Entity`. Troque os ids pelos da sua instalação.

```bash
API=https://glpi.example.com/api.php/v2
AUTH="Authorization: Bearer $TOKEN"
JSON="Content-Type: application/json"
```

**Listar riscos (os primeiros 20 em tratamento)**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk?filter=status==in_treatment&limit=20"
```

**Um risco, trabalhando com outro perfil e outra entidade**

```bash
curl -s -H "$AUTH" -H "GLPI-Profile: 12" -H "GLPI-Entity: 0" -H "GLPI-Entity-Recursive: true" "$API/ERM/Risk/42"
```

**Criar um risco** (`201`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk" \
  -d '{"name":"Queda de um fornecedor","category":3,"owner":7,"inherent_probability":3,"inherent_impact":4,"treatment":"mitigate"}'
# {"ok":true,"dryRun":false,"id":42,"errors":[],"warnings":[]}
```

**Alterar um risco, simulando antes** (`200`, nada é salvo)

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42" -d '{"status":"in_treatment","dry_run":true}'
# {"ok":true,"dryRun":true,"id":null,"errors":[],"warnings":[]}
```

**Uma aceitação recusada** (`422`, opção desativada)

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42" -d '{"status":"accepted"}'
# {"ok":false,"dryRun":false,"id":null,"errors":[{"code":"acceptance_not_allowed","field":"status","message":"..."}],"warnings":[]}
```

**Vincular um chamado a uma ação, simulando antes** (`200` e depois `201`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action/17/Item" -d '{"itemtype":"Ticket","items_id":1234,"dry_run":true}'
# {"ok":true,"dryRun":true,"id":null,"errors":[],"warnings":[]}
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action/17/Item" -d '{"itemtype":"Ticket","items_id":1234}'
# {"ok":true,"dryRun":false,"id":9,"errors":[],"warnings":[]}
curl -s -H "$AUTH" "$API/ERM/Action/17/Item"
# {"items":[{"id":9,"itemtype":"Ticket","items_id":1234,"state":"started","dueDate":"2027-01-15","closedOn":null,"comment":""}],"hiddenCount":0}
```

**Registrar uma revisão**

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/42/Review" \
  -d '{"comment":"Controles testados, sem mudanças.","conclusion":"unchanged","participants":"Responsável do risco"}'
```

**Listar as revisões de um risco**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk/42/Review?limit=10"
```

**Criar uma ação** (o risco vai em `risk`, como número inteiro: `42.0` é recusado com `invalid_value`)

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Action" \
  -d '{"risk":42,"name":"Assinar um segundo fornecedor","owner":7,"due_date":"2027-06-30"}'
```

**Alterar uma ação**

```bash
curl -s -X PATCH -H "$AUTH" -H "$JSON" "$API/ERM/Action/17" -d '{"status":"done"}'
```

**Listar ações, KRIs, eventos e categorias**

```bash
curl -s -H "$AUTH" "$API/ERM/Action?filter=status==planned"
curl -s -H "$AUTH" "$API/ERM/Indicator"
curl -s -H "$AUTH" "$API/ERM/Event"
curl -s -H "$AUTH" "$API/ERM/Category/3"
```

**Medir um KRI**

```bash
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Indicator/5/Value" -d '{"value":3.5,"value_date":"2026-12-01"}'
curl -s -H "$AUTH" "$API/ERM/Indicator/5/Value"
```

**Cumprimento das revisões**

```bash
curl -s -H "$AUTH" "$API/ERM/ReviewCompliance?entity=0"
# {"active":24,"current":20,"reviewed":31,"onTime":27,"lateReviewIds":[3,9],"notCurrentIds":[5,11,12,30]}
```

**Ler a política de revisão e um ponto de partida**

```bash
curl -s -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy"
curl -s -H "$AUTH" "$API/ERM/ReviewPolicy/Preset/standard?entity=0"
```

**Salvar parte da política, simulando** (as células que não são enviadas não são tocadas)

```bash
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/ReviewPolicy?dry_run=true" \
  -d '{"cells":{"0":{"low":12,"high":6},"4":{"high":3,"critical":null}},"event_review_days":30}'
```

**Antecipar revisões: primeiro a simulação (o padrão), depois a real**

```bash
curl -s -X POST -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy/BringForward"
# {"ok":true,"dryRun":true,"moved":3,"skipped":1,"ids":[4,8,15],"skippedIds":[16],"errors":[]}
curl -s -X POST -H "$AUTH" "$API/ERM/Entity/0/ReviewPolicy/BringForward?dry_run=false"
```

**Riscos negligenciados: lista, simulação e execução real**

```bash
curl -s -H "$AUTH" "$API/ERM/Risk/Neglected?level=critical&reason=overdue_review"
# [{"id":12,"name":"...","entities_id":0,"level":"critical","owner_id":7,"deadline_days":7,"escalation_level":2,
#   "urgency":8.0,"reasons":[{"reason":"overdue_review","since":"2026-12-01","days":14}]}]
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/Neglected/Escalate" -d '{"entities_id":0}'
# {"ok":true,"dryRun":true,"sent":0,"plan":[{"risk_id":12,"level":2,"reason":"overdue_review","days":14,"recipients":[7,3]}]}
curl -s -X POST -H "$AUTH" -H "$JSON" "$API/ERM/Risk/Neglected/Escalate?dry_run=false" -d '{"entities_id":0}'
```

**Ler e salvar os prazos** (`*` é a linha geral; as células que não são enviadas não são tocadas)

```bash
curl -s -H "$AUTH" "$API/ERM/Entity/0/NeglectPolicy"
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/NeglectPolicy?dry_run=true" \
  -d '{"cells":{"*":{"critical":5,"low":null}}}'
```

**Normas: lista, cobertura, áreas de um risco e ativação**

```bash
curl -s -H "$AUTH" "$API/ERM/Standards"
# [{"key":"iso9001","number":"ISO 9001","title":"Sistemas de gestão da qualidade","managed_in_grc":false,"custom":false,"active":true,"area_count":11}]
curl -s -H "$AUTH" "$API/ERM/Standards/iso9001/Coverage"
# {"standard":{...},"summary":{"uncovered":10,"at_risk":1,"covered":0},"areas":[{"key":"supplier_reliability","name":"...",
#   "state":"at_risk","counts":{"treated":0,"untreated":1,"pending":0},"risks":[{"id":12,"name":"...","state":"untreated"}]}]}
curl -s -H "$AUTH" "$API/ERM/Risk/12/StandardAreas"
# {"risk_id":12,"links":[],"suggestions":[{"standard":"iso9001","area":"supplier_reliability","area_name":"...",...}]}

# Simulação (o padrão): o que seria vinculado e o que seria removido
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Risk/12/StandardAreas" \
  -d '{"links":[{"standard":"iso9001","area":"supplier_reliability"}]}'
# {"ok":true,"dryRun":true,"saved":1,"removed":0,"removedLinks":[],"errors":[]}
# Real: dry_run=false
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Risk/12/StandardAreas" \
  -d '{"links":[{"standard":"iso9001","area":"supplier_reliability"}],"dry_run":false}'
# Um par de uma norma inativa
# {"ok":false,"dryRun":false,"saved":0,"removed":0,"removedLinks":[],"errors":[{"code":"standard_inactive","standard":"iso37001","area":"tone_from_top",...}]}

# Ativação: ler, ativar (aplica) e deixar uma subentidade herdar
curl -s -H "$AUTH" "$API/ERM/Entity/0/Standards"
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/0/Standards" -d '{"standards":{"iso9001":true}}'
curl -s -X PUT -H "$AUTH" -H "$JSON" "$API/ERM/Entity/2/Standards?dry_run=true" -d '{"standards":{"iso9001":null}}'
```
