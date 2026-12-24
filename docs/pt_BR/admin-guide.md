# Guia de administração - ERM (Gestão de Riscos Corporativos)

Versão do plugin: 2.10.x · GLPI 12.0.x · PHP 8.2+

## 1. Instalação

1. Baixe o arquivo da versão (`glpi-erm-x.y.z.tar.bz2`) e descompacte-o em `glpi/plugins/`: deve ficar
   a pasta `glpi/plugins/erm/` (o nome da pasta não pode ser alterado).
2. Instale e ative:
   ```bash
   cd /var/www/html/glpi
   sudo -u www-data php bin/console plugin:install -u glpi erm
   sudo -u www-data php bin/console plugin:activate erm
   sudo -u www-data php bin/console cache:clear
   ```
   Também é possível fazer isso em **Configurar → Plugins**.
3. A instalação cria as tabelas `glpi_plugin_erm_*`, a taxonomia inicial de categorias com apetite e
   tolerância (no idioma do usuário que instala), as colunas padrão do registro e as permissões com valores iniciais por perfil.
4. Os usuários conectados devem **fazer login novamente** (ou trocar de perfil) para ver o menu.

## 2. Atualização

1. Substitua a pasta `glpi/plugins/erm/` pela nova versão.
2. Execute:
   ```bash
   sudo -u www-data php bin/console plugin:install -u glpi --force erm
   sudo -u www-data php bin/console plugin:activate erm
   sudo -u www-data php bin/console cache:clear
   ```
   A instalação é idempotente: cria o que falta e **não modifica** permissões nem dados existentes.
3. Faça um backup do banco de dados antes de qualquer atualização.

## 3. Permissões por papel

**Administração → Perfis → (perfil) → aba "Riscos corporativos (ERM)"**.

![Matriz de permissões](../screenshots/profile-rights.png)

| Linha | Colunas | Efeito |
|---|---|---|
| **Registro de riscos corporativos** (`plugin_erm`) | Ver todos · Ver próprios · Atualizar · Atualizar próprios · Criar · Lixeira · Eliminar · Ler/Atualizar notas | "Próprios" limita a lista, o painel, os seletores e o acesso direto aos riscos em que o usuário é proprietário, pertence ao grupo responsável ou tem uma ação ou KRI atribuído. |
| **Tratamento e monitoramento** (`plugin_erm_treatment`) | Criar · Atualizar · Eliminar | Ações, indicadores e medições dos riscos que o usuário pode ver. O registro "Planos de ação" respeita a mesma visibilidade: com "Ver próprios", apenas as ações dos seus riscos ou atribuídas ao usuário. |
| **Categorias, apetite e tolerância** (`plugin_erm_config`) | Ver todos · Atualizar · Criar · Lixeira · Eliminar | Taxonomia e apetite. A taxonomia também pode ser **consultada** com permissão de leitura do registro. Com **Atualizar** também se configura por entidade o apetite, os critérios de impacto e a **política de revisão** (veja 4.1). |
| **Eventos de perda e incidentes** (`plugin_erm_event`) | Ver todos · Atualizar · Criar · Lixeira · Eliminar · Ler/Atualizar notas | Registrar eventos, vinculá-los a riscos e chamados. Para que o service desk possa relatar eventos basta "Ver todos + Criar". |
| **Sistemas de IA e avaliações de impacto** (`plugin_erm_ai`) | Ver · Atualizar · Criar · Lixeira · Eliminar · Notas · **Aprovar avaliações** | Inventário de IA e avaliações de impacto. "Aprovar" permite aprovar ou rejeitar avaliações enviadas, nunca as próprias. |
| **Aceitação formal de riscos** (`plugin_erm_accept`) | Aceitar riscos | Aceitar ou revogar uma aceitação. Nunca sobre um risco próprio: o proprietário, os integrantes do grupo responsável e os responsáveis por ações ou KRIs do risco também não podem aceitá-lo. Com apenas esta permissão, o usuário edita decisão, status, justificativa e datas de revisão. Uma aceitação é **revogada sozinha** se depois mudar o que foi aceito (veja mais adiante). |

**Aceitação e segregação de funções.** Quem tem a permissão "Aceitar riscos" não pode aceitar um risco ao qual
está vinculado: excluem-no ser o **proprietário**, pertencer ao **grupo responsável** ou ser **responsável por uma ação ou
por um KRI** do risco. A verificação usa os valores que ficam depois de salvar, e a lista de possíveis aceitantes já
os exclui. Além disso, a aceitação **é revogada sozinha quando muda o que foi aceito**: avaliação (inerente, residual ou
alvo), impacto econômico, decisão de tratamento, proprietário ou grupo responsável. O risco volta a "Avaliado" e o
Comitê deve aceitá-lo de novo; mudar datas de revisão ou a justificativa não a revoga. As contas de serviço e
os agentes que escrevem pela API não devem receber a permissão de aceitar.

Sem nenhuma permissão, o usuário não vê o menu, o painel, o registro nem a aba "Riscos corporativos" em
outros objetos.

### Trabalho associado às ações (2.7.0)

As ações podem ser vinculadas a chamados e tarefas de projeto do GLPI (não a projetos inteiros). Os vínculos têm a sua
própria tabela (`glpi_plugin_erm_actions_items`); a tabela de chamados do GLPI não é usada e o núcleo não é alterado.

- **Para vincular ou remover**: o direito de atualizar de "Tratamento e acompanhamento", poder atualizar a ação (o que
  exige ver o risco) e poder **ver** o chamado ou a tarefa. Trabalho de **outra entidade** é aceito se a pessoa o vê.
  Para remover um vínculo cujo trabalho não existe mais ou está na lixeira não é preciso vê-lo. Com direitos limitados
  ("somente os meus") o seletor de tarefas oferece apenas as que o usuário pode ver pelos seus direitos em projetos.
- **Quem vê o quê**: o status calculado e os contadores são vistos por quem vê a ação, mesmo sem direitos sobre chamados
  ou projetos; o tipo, título, status e prazo de cada vínculo apenas com permissão sobre esse trabalho. O painel, o
  relatório e a API de alto nível contam com todos os dados reais (a ação é vista igual por todos); não mostram títulos
  nem ids do trabalho que o usuário não vê.
- **Criar um chamado a partir da ação** exige o direito de criar chamados e acesso à entidade (a verificação é a do
  próprio GLPI). O atribuído (responsável da ação) é omitido, com um aviso, se quem cria não tem o direito de atribuir ou
  se o usuário não pode ser atribuído nessa entidade. Convém saber: o GLPI **não exige os campos obrigatórios dos modelos
  de chamado** quando o chamado é criado por código a partir da ação (observado com uma categoria obrigatória); revise o
  chamado criado. E as **regras de negócio de chamados** (RuleTicket) podem mover o chamado para outra entidade depois das
  verificações do ERM.
- **Expurgo**: ao expurgar um chamado ou uma tarefa de projeto, o vínculo é removido e a ação mantém a linha de histórico
  "Chamado #id" (sem título). Ao expurgar uma ação ou um risco, seus vínculos são removidos. Ao desinstalar o plugin, a
  tabela é eliminada junto com o resto.
- **API antiga do GLPI**: como a API de alto nível do ERM, não devolve `itemtype`, `items_id` nem o comentário dos vínculos
  com trabalho que o usuário não pode ver (e portanto também não o título); a lista da API antiga só devolve os vínculos com trabalho que o usuário pode ler; os demais não são listados nem contados. A lista replica apenas as regras de visibilidade do núcleo do GLPI: restrições que outros plugins acrescentam pelo gancho de permissões do item não são replicadas nela (um vínculo lido diretamente continua sem ser revelado, pois essa verificação usa `can()`).
- **O status calculado é informativo**: não altera o status declarado nem os avisos de ação vencida. Não há novos avisos
  por e-mail.

### Perfis prontos para atribuir

A instalação cria seis perfis de **interface padrão sem acesso ao inventário** (equipamentos, software, redes,
etc.): apenas gestão de riscos e o mínimo do GLPI para cada papel. São atribuídos em **Administração → Usuários →
(usuário) → Autorizações**, por entidade.

| Perfil | Para quem | Registro | Tratamento | Categorias | Aceitação | Eventos | GLPI |
|---|---|---|---|---|---|---|---|
| ERM - Gestor de riscos | Responsável pelo processo (CRO) | Tudo + notas | Tudo | Tudo | — | Tudo + notas | Documentos, chamados/problemas/mudanças (leitura), entidades, usuários e grupos (leitura) |
| ERM - Proprietário do risco | Gerentes proprietários de riscos | Ver e atualizar próprios | Criar + Atualizar | — | — | Ver + Criar | Documentos, chamados/problemas/mudanças (leitura) |
| ERM - Responsável pelo tratamento | Quem executa ações ou mede KRIs | Ver próprios | Criar + Atualizar | — | — | Ver + Criar | Documentos |
| ERM - Comitê de Riscos | Alta administração / Comitê | Ver todos + notas | — | Ver + Atualizar | Aceitar | Ver | Documentos (leitura) |
| ERM - Responsável por IA | Quem mantém o inventário de IA | Ver e atualizar próprios | Criar + Atualizar | — | — | Ver + Criar | Documentos; IA: criar, atualizar e notas (não aprova) |
| ERM - Auditoria interna | Auditores | Ver todos + notas | — | Ver | — | Ver + notas | Documentos e chamados/problemas/mudanças (leitura) |

Em IA: o Gestor tem tudo menos aprovar, o Comitê vê e **aprova avaliações**, a Auditoria lê. Todos incluem base de conhecimento, preferências pessoais e troca de senha. Cada perfil é criado **uma
única vez** (é reconhecido por uma marca `[erm:...]` no comentário, mesmo que se mude o nome) e a instalação
**nunca o modifica**: pode ser adaptado livremente (a única exceção é o caso de reinstalar, veja a seção 10). Se for apagado, é recriado na próxima atualização;
para evitar isso, mantenha a marca em outro perfil. A desinstalação não apaga os perfis (podem ter usuários
atribuídos) mas sim as suas permissões do plugin; ao reinstalar, os perfis que ficaram sem nenhuma recuperam as permissões
padrão do seu papel.

### Configuração sugerida

| Papel | Registro | Tratamento | Categorias | Aceitação | Eventos |
|---|---|---|---|---|---|
| Colaborador (autoatendimento) | — | — | — | — | — |
| Service desk / técnicos | Ver próprios | Criar + Atualizar | — | — | Ver + Criar |
| Proprietário do risco | Ver próprios + Atualizar próprios | Criar + Atualizar | — | — | Ver + Criar |
| Gestor de riscos / CRO | Tudo | Tudo | Tudo | — | Tudo |
| Comitê de riscos / Alta administração | Ver todos + Ler notas | — | Ver + Atualizar | Aceitar | Ver |
| Auditoria interna | Ver todos + Ler notas | — | Ver | — | Ver + Ler notas |

Valores que a instalação atribui aos perfis padrão: Super-Admin (tudo, inclusive a aceitação), Admin
(tudo menos aceitar), Supervisor (ver, atualizar e criar), Technician (ver/atualizar próprios e tratamento),
Observer e Read-Only (ver todos).

## 4. Entidades e várias empresas

Cada risco pertence a uma entidade (com opção de visibilidade em subentidades). As permissões são atribuídas por
entidade em **Usuários → (usuário) → Autorizações**: um consultor pode gerenciar várias empresas e o pessoal de
cada cliente apenas a sua.

Em **Administração → Entidades → (entidade) → aba "Riscos corporativos (ERM)"** (permissão "Categorias, apetite e
tolerância") configura-se por empresa:

- **Prefixo do código**: os riscos novos são numerados `PREFIXO-001`, `PREFIXO-002`... de forma independente em
  cada entidade. Vazio = herda o da entidade superior (por padrão `RC`). O código é único dentro da entidade.
- **Apetite e tolerância por categoria**: ajustam os valores padrão da taxonomia para essa empresa, com a sua
  própria declaração de apetite. O que se deixa em "Herdado" assume o valor da entidade superior ou o da
  categoria. A coluna "Efetivo" mostra o resultado.
![Configuração ERM da entidade](../screenshots/entity-config.png)

- **Critérios de impacto econômico**: perda líquida mínima de cada nível de impacto (Menor, Moderado, Maior,
  Catastrófico) na moeda da organização. Dão uma régua comum à avaliação e permitem sugerir o impacto
  a partir do histórico de perdas. Vazios = herdados da entidade superior. Os valores devem crescer com o nível.

![Critérios de impacto](../screenshots/impact-criteria.png)

- **Política de revisão**: com que frequência cada tipo de risco é revisado conforme o seu nível (veja 4.1).
- **Prazos de riscos negligenciados**: quantos dias um risco pode ficar sem atenção antes de ser considerado
  negligenciado e de os avisos começarem, conforme o seu nível e o seu tipo (veja 4.2).
- **Categorias próprias**: uma empresa pode ter subcategorias próprias criando-as na sua entidade (por exemplo,
  "Licenças sanitárias" para uma clínica).

Quando um usuário vê várias entidades ao mesmo tempo, o painel acrescenta a tabela **Riscos por entidade** (riscos por
nível, fora do apetite, ações atrasadas, KRIs em alerta e exposição), com acesso ao registro filtrado.

![Riscos por entidade](../screenshots/dashboard-entities.png)

### 4.1 Política de revisão

A seção **Política de revisão** da aba "Riscos corporativos (ERM)" da entidade define com que frequência deve
ser revisado um risco conforme o seu nível e o seu tipo. Dela saem a data de próxima revisão dos riscos novos, a
proposta ao registrar uma revisão e os prazos que os gatilhos antecipam (o detalhe do ponto de vista de
quem usa a ferramenta está no [capítulo 9 do manual](user-manual.md#9-revisões-do-risco)).

**A matriz.** Uma linha para cada **categoria raiz** da taxonomia (Estratégico, Financeiro, Operacional,
Conformidade e jurídico, Fraude, Reputacional, ESG e clima, Inteligência artificial e as raízes que a organização
tenha criado) mais uma linha **Geral (categorias sem valor próprio)**, e uma coluna por nível (Baixo, Médio, Alto,
Crítico). Cada célula são os **meses entre revisões**: um número inteiro de 1 a 36. Sob cada célula vê-se o **valor
vigente** e a sua **origem**:

| Origem | Significa |
|---|---|
| **Esta entidade** | A entidade salvou esse valor. |
| **Herdado** | Foi salvo por uma entidade superior. |
| **Valor inicial** | Ninguém o configurou: vale o valor que o plugin traz. |

Uma célula vazia herda; o valor vigente aparece como sugestão em cinza dentro da célula. Os valores iniciais são
(meses para Baixo / Médio / Alto / Crítico): Financeiro 12/6/3/3; Operacional 12/12/6/3; Conformidade e Fraude
12/6/3/3; Estratégico, Reputacional, ESG, IA e qualquer outra raiz 12/12/6/6. Um valor fora de 1 a 36, com decimais ou
que não seja um número é rejeitado com uma mensagem e nada é salvo. Ao salvar, cada mudança fica no histórico da
entidade.

**Herança.** Para cada risco procura-se o valor nesta ordem: primeiro a **categoria mais próxima** do risco (a sua
e depois as suas categorias superiores até a raiz) e, dentro de cada uma, a **entidade mais próxima** (a do risco e
depois as suas entidades superiores); se não houver nenhum valor salvo, o **valor inicial** da categoria raiz e, para
raízes sem valores próprios, o da linha Geral. A política que se aplica a um risco é sempre a da cadeia de
entidades **do próprio risco**. A tela edita apenas as categorias raiz.

**Dias para eventos.** O campo **Dias para um evento antecipar uma revisão** (1 a 365; 30 se estiver vazio e ninguém
superior o definiu) fixa o prazo para o qual se leva a próxima revisão quando uma perda ou quase perda é vinculada ao
risco (hoje mais esses dias, se for mais próximo que a data atual). Vazio herda.

**O assistente de três passos.** Pensado para configurar a política em poucos minutos:

1. **Passo 1: escolher um ponto de partida.** Três botões que apenas preenchem a tabela abaixo (não salvam nada até que
   se pressione **Salvar**):
   - **Padrão (valores iniciais)**: os valores iniciais da tabela anterior.
   - **Exigente (metade do tempo)**: a metade de cada valor inicial, com mínimo de 1 mês (por exemplo, Financeiro
     alto passa de 3 a 1 mês).
   - **Anual (tudo uma vez por ano)**: 12 meses em todas as células.
2. **Passo 2: ajustar os meses entre revisões.** Edite as células que forem necessárias e **Salvar**. Ao salvar com um
   ponto de partida carregado escrevem-se **todas as células** (também as do Padrão), assim a política da entidade
   fica registrada e não muda se uma versão futura do plugin alterar os valores iniciais. As células deixadas
   vazias herdam.
3. **Passo 3: datas de revisão além da política.** Com uma política salva, a visualização prévia indica quantos
   riscos ativos (não encerrados nem eliminados, da entidade e de suas subentidades) têm hoje a próxima revisão mais
   distante do que a política que lhes corresponde permite. Sem política salva a seção diz que primeiro é preciso
   salvá-la. O botão **Antecipar essas datas** ainda não muda nada: abre uma **confirmação** que informa, antes
   de aplicar (simulação prévia), quantas datas seriam antecipadas e quantos riscos ficariam como estão porque a
   pessoa não pode atualizá-los. **Confirmar e antecipar** as aplica e **Cancelar** descarta a operação.

O que faz "Antecipar essas datas":

- Leva a data de cada risco para **hoje mais os meses da sua política**; nunca alonga uma data.
- Aplica a cada risco a política que lhe corresponde (a da sua própria cadeia de entidades) e deixa uma linha no
  histórico de cada risco movido.
- Move apenas os riscos que a pessoa **pode atualizar**; os demais são omitidos e a mensagem final informa quantos
  foram ("Datas de revisão antecipadas: N. Riscos que ficaram como estavam: M").
- A visualização prévia conta os riscos que seriam movidos sem olhar as permissões de quem a solicita: se entre eles há riscos
  que essa pessoa não pode atualizar, a confirmação os informa como omitidos. Os riscos sem nível ou sem data não são tocados.

**Direitos necessários.** Salvar a política e executar a antecipação exigem o direito **Categorias, apetite e
tolerância** (`plugin_erm_config`) com **Atualizar** e acesso à entidade. Para mover a data de um risco, além disso, a
pessoa deve poder **atualizar esse risco**. Quem tem apenas leitura vê a matriz, mas os campos e botões estão
desabilitados ou ocultos (o botão **Antecipar essas datas** não é exibido).

**Aviso de qualidade e lista de partida.** Uma vez que a entidade (ou uma superior) salvou uma política, os riscos com
a revisão mais distante do permitido recebem a sugestão "data de revisão além da política"; antes não há
regra e portanto não há aviso. Além disso, o painel acrescenta ao cartão **Primeiros passos** o passo **Definir a política
de revisão: com que frequência cada tipo de risco é revisado**, que leva a esta aba e é marcado como feito quando há pelo
menos uma célula salva na entidade ou em uma superior. O resultado é medido no cartão **Revisões em dia** do
painel.

**Ao atualizar o plugin** nenhuma data de revisão existente é modificada: as mudanças automáticas apenas antecipam
e deixam uma linha no histórico do risco.

### 4.2 Prazos de riscos negligenciados (2.9.0)

A seção **Prazos de riscos negligenciados** da mesma aba define quantos dias um risco pode ficar sem atenção antes de ser
considerado negligenciado e de sair o primeiro aviso. O que significa "negligenciado" para quem usa a ferramenta está na
[seção 5.2 do manual](user-manual.md#52-riscos-negligenciados); como os avisos saem, na
[seção 5.1 deste guia](#51-escalonamento-de-riscos-negligenciados-290).

**A matriz.** Tem o mesmo formato da política de revisão: uma linha para cada **categoria raiz** mais a linha **Geral
(categorias sem valor próprio)**, e uma coluna por nível (Baixo, Médio, Alto, Crítico). Cada célula é uma quantidade de
**dias**, um número inteiro de **1 a 365**. Abaixo de cada célula aparecem o valor efetivo e a sua origem (Esta
entidade, Herdado, Valor inicial); uma célula vazia herda. Os valores iniciais são iguais para todas as categorias:
**Crítico 7, Alto 15, Médio 45 e Baixo 90** dias.

**Qual prazo vale para um risco.** O nível usado é o residual; se faltar, o inerente; se faltarem os dois, Médio. O
prazo é o primeiro valor encontrado, nesta ordem: a célula da categoria raiz do risco na entidade do risco e depois nas
suas entidades superiores; a linha Geral na entidade e depois nas superiores; o valor inicial. Existe uma única matriz
para todos os motivos (parado no status, revisão vencida, ação vencida, sem tratamento): cada motivo é medido contra o
mesmo prazo. O aviso do nível 2 vale para o **dobro** do prazo e o do nível 3 para o **triplo** (múltiplos fixos),
sempre contados a partir do dia em que o motivo começou, não do aviso anterior.

**Direitos.** Os mesmos da política de revisão: **Categorias, apetite e tolerância** (`plugin_erm_config`) com
**Atualizar** e acesso à entidade; com apenas leitura, os campos ficam desabilitados. Um valor que não seja um inteiro de
1 a 365 é rejeitado com uma mensagem e nada é salvo; cada mudança fica no histórico da entidade. Nada é guardado por
risco, então a mudança vale na hora: encurtar um prazo pode tornar alguns riscos negligenciados, ou aumentar o seu
nível, na próxima vez que a lista for exibida ou a ação automática rodar.

**Visualização prévia.** Quem tem Atualizar nesse mesmo direito vê também, abaixo da lista da tela **Riscos
negligenciados**, os avisos que a próxima execução enviaria (até 50; a partir da tela nada é enviado). Serve para
conferir o efeito de uma mudança antes de ativar as notificações.

### 4.3 Catálogo de normas (2.10.0)

O catálogo e o que ele significa para quem o usa estão na [seção 5.3 do manual](user-manual.md#53-catálogo-de-normas-2100).
Quem administra decide quais normas se aplicam a cada entidade e pode acrescentar as próprias da organização.

**Direitos.** Nenhum direito novo. Quem administra precisa de **Categorias, apetite e tolerância** (`plugin_erm_config`)
com **Atualizar** e acesso à entidade (o mesmo direito da política de revisão e dos prazos de riscos negligenciados); com
somente leitura os campos ficam desabilitados e o Salvar não aparece. Quem pode ler riscos vê a tela Normas; vincular um
risco a áreas exige o direito de atualizar esse risco. Não é preciso mudar nenhum perfil depois de atualizar.

**Ativar normas.** Em **Administração > Entidades > (sua entidade) > aba "Riscos corporativos (ERM)" > Normas do
catálogo**, cada norma tem três opções: **Herdar**, **Ativada** e **Desativada**, e a tela mostra o que vale e de onde
vem (inativa por padrão, definida nesta entidade, herdada da entidade mãe).
- Vale a escolha explícita da entidade mais próxima, então uma **subentidade pode desativar** uma norma que a mãe ativou
  (e o contrário). Sem nenhuma escolha, uma norma fica **inativa**.
- A ISO/IEC 27001 pode ser ativada para mostrar o cartão "Gerida no GRC Manager": não tem áreas próprias e, se o usuário tiver números do GRC,
  acrescenta uma tabela por tema do Anexo A.
- Cada mudança fica no histórico da entidade.
- Desativar uma norma não apaga nada: os vínculos dos riscos são mantidos (e aparecem como inativos), e a norma deixa de
  aparecer na tela de cobertura e nos seletores.

**Normas próprias.** Na mesma aba, seção **Normas próprias**:
- **Chave**: de 2 a 53 caracteres, letras minúsculas, dígitos, `_` ou `-`; o ERM acrescenta o prefixo `custom:`. Não
  pode ser alterada depois e é **única em toda a árvore de entidades** (não usada por um ancestral nem por uma
  subentidade). **Nome** (obrigatório, até 255 caracteres) e comentário.
- **Áreas**: até 40, cada uma com chave (mesma regra, única dentro da norma), nome, um **resumo de até 280 caracteres**
  e **categorias sugeridas** opcionais (as categorias da biblioteca de riscos cujos riscos costumam pertencer a essa
  área). O formulário oferece três linhas em branco; deixe vazias as que não usar. **A chave de uma área existente
  é mostrada como texto e não pode ser alterada. Uma área com riscos vinculados não pode ser removida nem renomeada: o
  salvamento é recusado com uma mensagem que nomeia a área e o número de riscos vinculados; desvincule antes esses riscos.**
- **Também para subentidades**: uma norma definida em uma entidade é vista por essa entidade e, se você marcar, por suas
  subentidades, que podem ativá-la ou não. Na subentidade aparece como "definida na entidade ...; só pode ser alterada
  lá".
- Tudo é validado antes de salvar e nada é salvo se algo estiver errado: cada erro diz qual chave ou campo.
- **Excluir** pede uma confirmação e **apaga** a norma, suas áreas, suas ativações e os vínculos dos riscos com suas
  áreas (na entidade e nas subentidades que alcançava). Não pode ser desfeito.
- Escreva com as suas próprias palavras: o conteúdo que acompanha o plugin também é de redação própria e ninguém deve
  colar aqui o texto de uma norma. O que você escrever fica no seu banco de dados.

**Atualização.** A atualização do plugin cria quatro tabelas (`glpi_plugin_erm_standards`,
`glpi_plugin_erm_standardareas`, `glpi_plugin_erm_standardsactive`, `glpi_plugin_erm_risks_standardareas`; o conteúdo que
acompanha o plugin está nos seus arquivos, não no banco) e as remove ao desinstalar. Nada existente é modificado nem
apagado e **todas as normas começam inativas**, então nada novo aparece até você ativar alguma. Excluir um risco
definitivamente remove seus vínculos.

**Idiomas.** O conteúdo que acompanha o plugin existe em espanhol, inglês e português do Brasil e segue o idioma de cada
usuário; as normas próprias aparecem como você as escreveu.

## 5. Notificações por e-mail

A instalação cria cinco notificações do tipo **Risco corporativo** (Configurar → Notificações →
Notificações), com o seu modelo, e as ações automáticas **ermalerts** e **ermescalate** (Configurar → Ações automáticas,
diária entre 6 e 8 horas):

| Notificação | Quando | Destinatários padrão |
|---|---|---|
| Alertas de riscos corporativos | Resumo diário por risco (ermalerts) | Proprietário do risco, responsáveis pelas ações e pelos KRIs em alerta |
| Um risco corporativo foi atribuído a você | Ao criar o risco ou mudar o proprietário | Proprietário do risco |
| Uma ação de tratamento foi atribuída a você | Ao criar a ação ou mudar o responsável | Responsável pela ação |
| Uma ação de tratamento do seu risco foi concluída | Ao marcar uma ação como Concluído (se for a última, informa se o risco atingiu o alvo) | Proprietário do risco |
| Um risco corporativo não está sendo tratado (escalonamento) | Diária (ermescalate), para cada motivo que continua vencido; veja 5.1 | Pessoas do nível de escalonamento: proprietário, grupo ou supervisor, Comitê. **É criada inativa** |

Também está disponível o destinatário "Grupo responsável pelo risco". Os textos são criados no idioma de quem
instala; podem ser editados nos modelos. O mesmo alerta se repete no máximo uma vez por semana
(tabela `glpi_plugin_erm_alerts`).

Para que sejam enviadas:

1. **Configurar → Notificações**: ativar o acompanhamento por notificações e por e-mail, e configurar o
   servidor SMTP (aba Configuração de e-mail).
2. **Configurar → Geral → URL da aplicação**: o endereço real do GLPI (é usado nos links do
   e-mail).
3. O cron do GLPI deve estar ativo (`php bin/console glpi:cron` a cada minuto), porque ermalerts e ermescalate rodam em modo
   externo.

### 5.1 Escalonamento de riscos negligenciados (2.9.0)

A ação automática **ermescalate** (Configurar → Ações automáticas, diária entre 6 e 8 horas, modo externo) procura todos
os dias, em todas as entidades, os riscos negligenciados (veja a [seção 5.2 do manual](user-manual.md#52-riscos-negligenciados))
e envia os avisos que são devidos. O ERM apenas detecta e avisa: nunca muda o status de um risco nem aceita nada.

**Passo do administrador: a notificação é criada INATIVA e é preciso ativá-la.** Enquanto estiver inativa, nenhum
e-mail sobre riscos negligenciados sai do sistema. O motivo é que a idade de um risco é contada a partir do dia em que
o seu motivo começou, então em uma instalação com atraso a primeira execução depois de ativá-la pode avisar **todo o
atraso de uma vez**, cada risco no nível que já atingiu (inclusive o Comitê no nível 3). Ative com critério:

1. Revise a tela **Riscos negligenciados** (é a mesma lista que a execução usa) e a visualização prévia **Avisos que a
   próxima execução enviaria**, ou simule pela API (`POST /ERM/Risk/Neglected/Escalate`, que é uma simulação a menos que
   você envie `dry_run=false`). Ajuste os prazos se ficarem curtos demais (seção 4.2).
2. Confira se as notificações do GLPI e o e-mail estão ativados e configurados (seção 5, passos 1 a 3).
3. **Configurar → Notificações → Notificações**: abra **Um risco corporativo não está sendo tratado (escalonamento)** e
   coloque-a em **Ativa**. Uma atualização do plugin nunca mexe em uma notificação existente, ativa ou não.

Enquanto a notificação estiver inativa, ou as notificações do GLPI desativadas, **nada é enviado nem registrado como
enviado**: os avisos saem quando você as ativar, no nível que cada risco tiver atingido até então.

| Nível | Vale para | Quem recebe |
|---|---|---|
| 1 | O prazo | O proprietário do risco |
| 2 | O dobro do prazo | O proprietário mais os integrantes do grupo responsável pelo risco; sem grupo, o supervisor do proprietário (o campo *Supervisor* do usuário do GLPI); sem nenhum dos dois, o Comitê |
| 3 | O triplo do prazo | O Comitê |

- O **Comitê** são os usuários ativos que têm o direito **Aceitar riscos** (`plugin_erm_accept`) na entidade do risco
  ou, de forma recursiva, em uma entidade superior, por meio de um perfil que **não** é Super-Admin; os perfis
  Super-Admin nunca são usados como alternativa. O ERM não marca contas de serviço nem de IA: a garantia é que essas
  contas nunca recebem o direito de aceitar (guia da API, seção 2), portanto nunca fazem parte do Comitê.
- **Ninguém recebe um aviso de um risco que não pode ver.** Cada possível destinatário é verificado com os seus próprios
  direitos e entidades (um usuário desabilitado ou excluído não o recebe). Se não sobrar ninguém, um aviso de nível 1 ou
  2 vai para o Comitê e um de nível 3 para quem o nível 2 avisaria; se também não houver ninguém, nada é enviado nem
  registrado.
- Há um aviso por risco **e motivo** (um risco com dois motivos pode receber dois). O mesmo nível do mesmo motivo **não
  se repete antes de 7 dias**, e nunca se envia um nível menor depois de um maior dentro do mesmo episódio (um episódio
  começa quando o motivo começa; se o motivo some e volta, começa de novo). Quando o motivo desaparece, não há mais
  avisos.
- Cada aviso é gerado com a sessão do proprietário do risco quando esse usuário pode ter uma, e uma falha com um risco
  não interrompe os demais (fica no registro do ERM).
- Cada aviso enviado é registrado na tabela `glpi_plugin_erm_escalations` (risco, nível, motivo, data e destinatários)
  e deixa uma linha no histórico do risco ("Aviso de escalonamento nível N enviado: ...").

## 6. Relatos do pessoal

A interface simplificada (autoatendimento) mostra a entrada **Plugins → ERM** para relatar riscos e incidentes.
Qualquer usuário autenticado pode relatar (na sua entidade ativa) e ver os seus próprios relatos. Quem os analisa são os que
têm a permissão de criar eventos de perda ou riscos.

## 7. Integração com o GLPI GRC Manager (opcional)

O ERM é **independente**: instala-se e funciona sem o GRC Manager, com o seu próprio menu **Riscos corporativos (ERM)**.
Se o GRC Manager estiver ativo:

- o ERM mantém o seu próprio menu de primeiro nível, separado do do GRC Manager;
- os riscos corporativos podem ser vinculados a riscos, processos de negócio, controles, objetivos, obrigações e
  riscos de fornecedores do SGSI;
- o **mapa integrado** e o **relatório para a alta administração** somam os riscos do SGSI e de fornecedores, somente leitura e
  somente para usuários que tenham o direito que o próprio GRC Manager exige para cada seção (riscos do SGSI,
  riscos de fornecedores, controles); o ERM consulta o GRC Manager, de modo que, se o GRC Manager dividir seus direitos
  por seção, o ERM acompanha. Quem pode ver apenas algumas seções vê somente essas.

O ERM lê o GRC Manager **somente pela sua superfície de integração documentada**: suas classes, seus direitos
(`canView()` e `can(READ)` em cada objeto) e seus métodos de leitura documentados; nunca pelas tabelas. É somente
leitura e nunca escreve no GRC Manager. Os controles de cada risco exigem o **GRC Manager 2.113.0 ou superior**;
com uma versão anterior esses controles ficam ocultos, enquanto o mapa integrado e os riscos do GRC Manager continuam funcionando.

- O **titular dos riscos de fornecedores** deixou de aparecer no mapa integrado, porque o GRC Manager não o declara
  como campo estável.
- O **aviso por e-mail de controles com falha** roda com a sessão do proprietário do risco corporativo: se o risco não
  tem proprietário, ou o proprietário não tem acesso aos controles no GRC Manager, o aviso não é enviado. O e-mail
  continua levando apenas a contagem. O aviso depende de o perfil padrão do proprietário (o ativo nessa sessão) dar
  acesso aos controles, em qualquer uma das entidades dos seus direitos.
- Os vínculos a processos do GRC mostram, sob o nome, a categoria do processo e o RTO, RPO e MTPD em horas (valor 0
  não é exibido; "Não definido" se nenhum estiver definido).

A ação automática **ermkri** (diária, entre 1 e 5 horas) mede os KRIs automáticos cuja próxima medição
é devida, executando a sua pesquisa salva com as permissões do proprietário da pesquisa (igual aos alertas de
pesquisas salvas do GLPI).

A ação automática **ermsnapshot** (diária, entre 2 e 5 horas) gera o retrato trimestral do perfil de riscos
na primeira vez que roda em cada trimestre.

## 8. API REST

Desde a 2.6.0 o plugin também publica seus dados e operações na **API de alto nível** do GLPI (prefixo `/ERM`,
OAuth 2, OpenAPI), com simulação e códigos de erro: veja o [guia da API](api-guide.md). **Aceitar riscos por qualquer API
do GLPI, a antiga incluída, está bloqueado por padrão**: só é permitido se alguém ativar na tela "Permitir aceitar riscos
pela API", na aba ERM da entidade raiz (exige o direito de configuração; cada mudança fica no histórico da entidade).
Além disso, a API antiga agora valida a faixa de `event_review_days` (1 a 365).

Sobre a API antiga:

Os objetos estão disponíveis na API v1 do GLPI com os nomes de classe completos (codificados na URL):
`GlpiPlugin\Erm\Risk`, `Category`, `Action`, `Indicator`, `IndicatorValue`, `Risk_Item`. A API respeita as mesmas
permissões e validações que a interface, e as regras de revisão (data inicial, antecipação por nível ou por evento)
são aplicadas igualmente quando a mudança chega pela API. As contas de serviço não devem receber a permissão de aceitar
riscos: a aceitação é uma decisão humana do Comitê. Exemplo:

```
GET /api.php/v1/GlpiPlugin%5CErm%5CRisk?range=0-49
```

## 9. Biblioteca de riscos e ajuda

Os modelos do assistente estão em `data/risk-library/es.json` (espanhol), `pt.json` (português do Brasil) e `en.json` (demais idiomas). Cada
modelo tem uma chave, a chave da sua categoria (por exemplo `operational.technology` ou `ai.reliability`), a
decisão de tratamento sugerida, o nome, a descrição, as causas, as consequências, os controles e os KRIs.
Podem ser editados ou ampliados para a realidade da organização (convém versionar as mudanças, porque uma
atualização do plugin substitui estes arquivos).

A ajuda (guias por papel, glossário e perguntas frequentes) está em `data/help/es.json`, `pt.json` e `en.json`, com o mesmo
critério: pode ser adaptada à organização. Os links de cada tarefa usam chaves fixas (`dashboard`, `myspace`,
`wizard`, `library`, `risks`, `actions`, `events`, `concern`, `ai`, `consolidated`, `report`, `categories`,
`methodology`).

As categorias padrão são reconhecidas por uma chave interna, mesmo que se mude o nome. Se uma categoria foi criada ou
renomeada antes da versão 2.2, os seus modelos usam a categoria principal.

## 10. Desinstalação

**Configurar → Plugins → ERM → Desinstalar** (ou `php bin/console plugin:uninstall erm`).
**Elimina todas as tabelas e dados do plugin** (riscos, eventos, ações, indicadores, avaliações de IA), as suas
notificações e ação automática, as suas permissões, preferências de exibição, vínculos de documentos, **notas** e
histórico. Faça um backup antes: reinstalar **não recupera os dados**.

**O que se conserva de propósito:** os perfis de papel «ERM - …» (podem ter usuários atribuídos). Ficam sem permissões
do plugin e, ao reinstalar, voltam a receber as permissões padrão do seu papel, desde que não lhes reste nenhuma
linha de permissões do plugin (um perfil cujas permissões foram zeradas à mão não é modificado). Se você não quiser
conservá-los, apague esses perfis em **Administração → Perfis**.

## 11. Idiomas

O plugin está em inglês, espanhol da Argentina (`es_AR`), espanhol da Espanha (`es_ES`) e português do Brasil (`pt_BR`); é exibido no idioma
de cada usuário. Para adicionar um idioma, criar um `.po` a partir de `locales/erm.pot` e compilá-lo para `.mo`.

## 12. Solução de problemas

| Sintoma | Causa e solução |
|---|---|
| O menu não aparece depois de instalar | O menu é guardado na sessão: sair e entrar de novo. |
| Mudanças de tela não aparecem depois de atualizar | Executar `php bin/console cache:clear` (modelos compilados). |
| "Você não tem permissão para executar esta ação" | Revisar a matriz do perfil e a entidade do usuário; com "Ver próprios" só se acessam riscos próprios. |
| Os e-mails não chegam | Verificar se as notificações e o e-mail estão ativos, o SMTP, a fila (Administração → Fila de notificações), se o usuário tem e-mail e perfil na entidade do risco, e se o cron do GLPI roda. |
| Um usuário do Comitê não consegue aceitar | Precisa da permissão "Aceitar riscos", a decisão deve ser "Aceitar" e ele não pode ser o proprietário do risco, integrar o seu grupo responsável nem ser responsável por uma de suas ações ou KRIs. |
| Um risco aceito voltou a "Avaliado" | Mudou algo do que foi aceito (avaliação, impacto econômico, tratamento, proprietário ou grupo responsável): a aceitação é revogada sozinha e é preciso aceitá-lo de novo. |
| Não consigo salvar a política de revisão nem antecipar as datas | É preciso o direito "Categorias, apetite e tolerância" com Atualizar e acesso à entidade. Cada valor deve ser um inteiro de 1 a 36 (dias para eventos: 1 a 365). Os riscos que você não pode atualizar são omitidos na antecipação. |
| Nenhum e-mail sobre riscos negligenciados sai | A notificação de escalonamento é criada **inativa**: ative-a (seção 5.1), junto com as notificações do GLPI e o e-mail. Enquanto estiver desativada, nada é enviado nem registrado. Confira também se a ação automática **ermescalate** está ativa e se os destinatários podem ver o risco. |
| Um risco que eu esperava não aparece em Riscos negligenciados | Ele aparece somente quando um motivo atinge o seu prazo; os riscos encerrados e aceitos nunca contam; com "Ver próprios" você só vê os seus. Confira o prazo do seu nível e tipo na sua entidade (um risco sem nível residual nem inerente usa o de Médio). |
| Não consigo salvar os prazos de riscos negligenciados | É preciso o mesmo direito da política de revisão: "Categorias, apetite e tolerância" com Atualizar e acesso à entidade. Cada valor deve ser um inteiro de 1 a 365. |
