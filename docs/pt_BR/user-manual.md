# Manual do usuário - ERM (Gestão de Riscos Corporativos)

Versão do plugin: 2.10.x · GLPI 12

Este manual explica como usar o registro de riscos corporativos no dia a dia. A instalação e as permissões
estão no [guia de administração](admin-guide.md).

> Este conjunto em português do Brasil traduz a documentação em espanhol e em inglês. O
> [caso completo de ponta a ponta](../en/full-case.md) e a [revisão de segurança](../en/security-review.md)
> existem apenas em inglês e em espanhol.

**Por onde começo?**

- Se você só precisa saber o que é da sua conta: [guias rápidos por papel](quick-guides.md) (uma página por papel).
- Se quer ver como tudo se encaixa: [caso completo de ponta a ponta](../en/full-case.md) (em inglês).
- Se tem uma dúvida pontual: [perguntas frequentes](#19-perguntas-frequentes) no fim deste manual.
- Dentro da ferramenta: **Riscos corporativos (ERM) > Ajuda e glossário** (guia por papel, glossário e perguntas frequentes).

## Ajuda dentro da ferramenta

Não é preciso conhecer a metodologia para começar:

- Cada campo do formulário do risco tem um **"?"** com uma explicação e um exemplo. A ajuda do impacto mostra os
  valores da sua empresa para cada nível.
- Acima do formulário e de cada aba há um quadro **"Para que serve…?"**: clique para lê-lo.
- O formulário mostra **sugestões para melhorar o risco** quando falta informação ou algo não é coerente (por
  exemplo, um residual maior que o inerente ou uma decisão de mitigar sem ações). Elas não impedem o salvamento.
- O painel conta os riscos **com sugestões de qualidade**; um clique abre a lista.

### Registrar um risco passo a passo (assistente)

No painel ou em "Meu espaço ERM", **Registrar um risco passo a passo** abre um assistente com cinco perguntas em
linguagem simples:

1. O que poderia acontecer? (o evento, a área e quem o gerencia)
2. Por que poderia acontecer e o que provocaria? (causas e consequências)
3. Qual a probabilidade e a gravidade, se nada nos protegesse? (com os valores da sua empresa)
4. O que nos protege hoje? (controles, se funcionam, e como o risco fica com eles)
5. O que vamos fazer? (decisão, primeira ação e data de revisão)

O assistente preenche o formulário do risco; depois tudo pode ser ajustado no formulário.

### Primeiros passos e metodologia

Quem administra o ERM vê no painel o cartão **Primeiros passos**: critérios de impacto, apetite, perfis
atribuídos, política de revisão, primeiros riscos, avaliações, KRI, primeira revisão, primeiro retrato e notificações.
Cada passo é marcado sozinho quando os dados o cumprem, e o cartão desaparece ao ser concluído.

**Baixar a metodologia (PDF)** (no painel, no relatório para a alta administração e na ajuda) gera o documento de
metodologia com a configuração vigente: escalas com os valores da empresa, matriz, apetite e tolerância por categoria,
papéis, aceitação, acompanhamento e critérios de qualidade. Serve como evidência para auditoria e como material de
treinamento.

**Biblioteca de riscos**: 25 riscos típicos de um contact center com clientes financeiros e serviços de IA, com
causas, consequências, controles e indicadores habituais. **Usar este modelo** abre o assistente com os dados
pré-carregados para adaptá-los.

## 1. Conceitos

| Conceito | O que significa no plugin |
|---|---|
| **Risco corporativo** | Evento incerto que pode afetar os objetivos da organização (não apenas de TI). |
| **Categoria** | Classificação hierárquica: Estratégico, Financeiro, Operacional, Conformidade e jurídico, Fraude, Reputacional, ESG e clima. É criada na instalação no idioma de quem instala e pode ser adaptada. |
| **Risco inerente** | Nível do risco **sem** considerar os controles existentes. |
| **Risco residual** | Nível do risco **depois** dos controles existentes. É o que se compara com o apetite. |
| **Apetite** | Nível residual máximo que a organização **deseja** assumir em uma categoria. |
| **Tolerância** | Nível residual máximo **admissível**. Ultrapassá-lo exige ação imediata. |
| **Evento de perda** | Algo que aconteceu: um incidente com perda, uma **quase perda** (aconteceu mas não custou) ou um ganho inesperado. É a evidência de que o risco se materializa. |
| **Risco próprio** | Um risco do qual você é proprietário, da sua área, ou em que você tem uma ação ou um indicador atribuído. |

## 2. Onde está

Menu **Riscos corporativos (ERM)** (o plugin sempre tem o seu próprio menu de primeiro nível, também quando o GLPI GRC Manager está instalado):

- **Riscos corporativos (ERM)**: painel.
- **Meu espaço ERM**: minhas ações, meus indicadores e meus riscos.
- **Riscos negligenciados**: riscos que ninguém está tratando, do mais urgente ao menos, com o motivo e o nível de escalonamento.
- **Normas**: cobertura dos riscos pelas normas que cada entidade segue (ISO 9001, 37001, 37301, 26000 e as próprias), área por área.
- **Mapa integrado de riscos**: riscos corporativos, de segurança da informação e de fornecedores juntos.
- **Relatório para a alta administração**: relatório em PDF e retratos trimestrais.
- **Registro de riscos corporativos**: lista e busca.
- **Planos de ação**: todas as ações de tratamento.
- **Eventos de perda**: base de incidentes com efeito econômico, quase perdas e ganhos inesperados.
- **Relatos recebidos**: relatos de riscos e incidentes enviados pelo pessoal (para a equipe de riscos).
- **Sistemas de IA**: inventário de sistemas de inteligência artificial e suas avaliações de impacto.
- **Categorias e apetite (ERM)**: taxonomia, apetite e tolerância.

O que você vê depende do seu perfil: com "ver próprios" só aparecem os seus riscos, e um aviso indica isso no painel.

## 3. Escalas de avaliação (matriz 5×5)

**Probabilidade**: 1 Rara (< 5% ao ano) · 2 Improvável (5-25%) · 3 Possível (25-50%) · 4 Provável (50-80%) ·
5 Quase certa (> 80%).

**Impacto**: 1 Insignificante · 2 Menor · 3 Moderado · 4 Maior · 5 Catastrófico. Cada organização define os
limites econômicos de cada nível na sua metodologia (por exemplo, na declaração de apetite); considere também o
impacto legal, reputacional e operacional, não apenas o econômico. Os valores são informados na moeda da organização.

**Nível** = probabilidade × impacto: **1-4 Baixo**, **5-9 Médio**, **10-16 Alto**, **20-25 Crítico**.

## 4. Registrar um risco

1. **Registro de riscos corporativos → Adicionar**.
2. **Identificação**: nome do risco (redija-o como evento: "Deterioração da carteira por…"), categoria,
   proprietário, grupo responsável, descrição, **causas** e **consequências**. O código é atribuído sozinho com o prefixo da sua empresa (por exemplo RC-001 ou CDV-001).
3. **Avaliação inerente**: probabilidade e impacto sem controles. O nível é calculado ao salvar. Preencha a
   velocidade de materialização e o impacto econômico mínimo e máximo (aceita `1.500.000,50` ou `1500000.5`, na moeda da organização).
4. **Controles existentes e risco residual**: descreva os controles, sua eficácia e a tendência; depois
   probabilidade e impacto residuais. Se o GRC Manager estiver instalado, o formulário mostra o resultado do último
   teste dos controles do SGSI vinculados ao risco (diretamente ou por meio dos riscos do SGSI
   vinculados): se algum falhou, revise a eficácia e o residual. É exibida a **posição em relação ao apetite** da categoria.
5. **Risco-alvo**: probabilidade e impacto que o plano de tratamento deve atingir, e a data.
   Normalmente, dentro do apetite da categoria.
6. **Tratamento**: escolha a decisão (Mitigar, Transferir, Evitar, Aceitar), o status, a justificativa e as
   datas de revisão. Se você não informar a data de revisão de um risco novo e ele já estiver avaliado, o sistema a preenche
   com a [política de revisão](#91-política-de-revisão).
7. **Salvar**.

![Formulário do risco](../screenshots/risk-form.png)

## 5. Plano de tratamento

Aba **Plano de tratamento** do risco. No topo, a **eficácia do tratamento**: inerente → residual →
alvo, o andamento do plano (ações encerradas) e o status:

| Status | Significado |
|---|---|
| Alvo atingido | O residual já está no nível-alvo ou abaixo dele. |
| Tratamento em andamento | Restam ações abertas. |
| Plano concluído, alvo não atingido | Todas as ações foram encerradas mas o residual não baixou: é preciso revisar o plano ou os controles. |
| Acima do alvo sem plano | O residual supera o alvo e não há ações. |


- **Adicionar**: descrição, responsável, prazo e custo estimado.
- **Atualizar**: altere o status (Planejado, Em andamento, Concluído, Cancelado). Ao marcar "Concluído" a
  data é preenchida se você não a informou.
- As ações atrasadas são destacadas em vermelho e aparecem no painel.
- Um risco a **mitigar ou transferir não pode ser encerrado** sem pelo menos uma ação.
- Cada ação tem o seu próprio formulário (descrição, responsável, prazo, status, custo, comentários e
  histórico): clique na descrição.

**Planos de ação** (menu): reúne as ações de todos os riscos que você pode ver, com o buscador do GLPI
(filtros por responsável, status, prazo, entidade ou nível do risco; exportação para Excel/PDF; pesquisas
salvas). A partir do painel, "Ver todos os planos de ação" abre as ações atrasadas.

![Planos de ação](../screenshots/action-plans.png)

### 5.1 Trabalho associado e execução verificada

Uma ação pode indicar **que trabalho a executa**. Na aba **Trabalho associado** da ação você vincula **chamados** e
**tarefas de projeto** do GLPI (tarefas, não projetos inteiros). Assim o status que você declara é confrontado com o
que realmente aconteceu nesses chamados e tarefas. No chamado ou na tarefa de projeto aparece a aba **Ações ERM** com as
ações que o utilizam (somente as de riscos que você pode ver). Cada uma dessas telas, e o cartão do painel, tem um texto de ajuda breve sobre como lê-la.

- **Vincular**: há um seletor de chamados e outro de tarefas de projeto, com um comentário opcional. Eles só oferecem o
  que você pode ver, inclusive de outra entidade. Modelos de tarefa não são vinculados e o mesmo trabalho não pode ser
  vinculado duas vezes a uma ação. É preciso poder atualizar a ação.
- **Remover um vínculo** não apaga o chamado nem a tarefa.
- **Criar chamado**: o botão abre uma janela com o título (o nome da ação) e a descrição (a da ação, o risco e um link)
  para editar. O chamado fica em seu nome como requerente, com o responsável da ação como atribuído, na entidade da ação
  e **sem prazo** (quem o define é o SLA). Se o responsável não puder ser atribuído, o chamado é criado sem atribuído e
  você recebe um aviso. O chamado e o vínculo são criados juntos ou nada é criado. As regras de negócio de chamados do
  GLPI são aplicadas depois e podem, por exemplo, mover o chamado para outra entidade. O botão aparece se você pode criar
  chamados e editar a ação.

**Status de cada vínculo** (sempre lido do GLPI, nunca guardado):

| Status | Chamado | Tarefa de projeto |
|---|---|---|
| Não iniciado | Novo ou em aprovação | Sem andamento e sem data real de início |
| Em andamento | Atribuído, planejado ou em espera | Andamento maior que 0 ou com data real de início |
| Encerrado | Solucionado ou fechado | Andamento 100% ou um estado de projeto "concluído" |
| Na lixeira | Na lixeira | Na lixeira |
| Excluído do GLPI | Não existe mais | Não existe mais |

A data de encerramento é a data de solução do chamado (ou, se faltar, a de fechamento) e a data real de término da
tarefa. Um chamado em espera conta como em andamento e pendente, com o prazo guardado no chamado.

**Status de execução.** A partir dos vínculos, o ERM calcula um status e o mostra ao lado do declarado. Vale a primeira
regra que se aplica (vínculos na lixeira ou excluídos não contam como trabalho pendente nem como evidência):

| Status | Quando |
|---|---|
| Sem evidência | Não há vínculos válidos |
| Concluído | Todo o trabalho válido está encerrado |
| Atrasado | Há trabalho pendente e venceu o prazo da ação ou o prazo próprio de algum pendente |
| Em andamento | Há trabalho iniciado ou encerrado e não ocorre nenhum dos casos anteriores |
| Planejado | Há trabalho vinculado, nada iniciado e nada vencido |

**O status calculado é apenas informativo: nunca altera o status declarado da ação**, não deixa histórico e não entra na
eficácia do tratamento. É calculado para qualquer status declarado, inclusive "Cancelado" (essas ações não contam nos
indicadores nem nas divergências). Se um chamado é reaberto, a ação deixa de estar "Concluído" sozinha.

**Avisos.** Ao lado do status aparecem, nesta ordem, os que se aplicam:

| Aviso | Quando |
|---|---|
| Declarada como concluída, mas o trabalho vinculado continua aberto | Declarada "Concluído" e há trabalho válido sem encerrar |
| Todo o trabalho vinculado está fechado, mas a ação não está marcada como concluída | Calculada "Concluído" e declarada "Planejado" ou "Em andamento" |
| Vencida e sem trabalho vinculado | A ação não está concluída nem cancelada, venceu e não tem trabalho |
| Parte do trabalho vinculado foi excluída ou está na lixeira | Algum vínculo na lixeira ou excluído (informativo) |
| Parte do trabalho foi fechada sem data registrada | Calculada "Concluído" e algum encerramento sem data |

Os três primeiros são **divergências** entre o declarado e o real.

**No prazo.** Para as ações calculadas "Concluído", compara-se a data de encerramento mais tardia do trabalho com o prazo
da ação: "No prazo" ou "Com atraso". Não há resultado se a ação não tem prazo ou se algum encerramento não tem data. É
independente da data de conclusão que foi declarada.

O que convém ter presente:

- **O encerramento prova que o trabalho terminou, não a sua qualidade.** O GLPI não tem status "cancelado": um chamado
  fechado como "não procede" conta como encerrado.
- **O aviso de ação vencida não muda**: continua saindo (resumo diário, painel) enquanto o status declarado não for
  "Concluído" nem "Cancelado", mesmo que todo o trabalho esteja encerrado. É o que leva a atualizar a ação.
- **Quem vê o quê**: o status calculado e os contadores são calculados com todos os dados reais e quem vê a ação os vê.
  O tipo, o título, o status e o prazo de cada vínculo só aparecem se você pode ver esse chamado ou tarefa; do restante
  aparece apenas a quantidade ("N itens associados que você não pode ver").
- **Histórico**: a ação registra "Trabalho associado: Chamado #123 vinculado", "desvinculado", "criado a partir da ação"
  ou "excluído do GLPI", com o tipo e o número, nunca o título. Se um chamado ou uma tarefa é expurgado no GLPI, o
  vínculo é removido sozinho e fica essa linha de histórico.
- A execução também aparece na coluna **Execução** do plano de tratamento e da lista de ações, no resumo do plano
  (quantidade de divergências) e em **Meu espaço ERM**.

### 5.2 Riscos negligenciados (2.9.0)

Um risco está **negligenciado** quando os seus responsáveis não o estão tratando: está há tempo demais no mesmo status, a
sua revisão ou as suas ações de tratamento estão vencidas, ou ele tem impacto alto e nenhuma ação para tratá-lo. O ERM
não muda nada no risco nem decide por ninguém: **mostra** esses riscos, do mais urgente ao menos, e **avisa** os
responsáveis por níveis.

Onde: menu **Riscos corporativos (ERM) > Riscos negligenciados**. É preciso permissão para ver riscos; com "ver próprios"
só aparecem os seus.

**Os quatro motivos.** Um risco pode ter vários ao mesmo tempo. Os riscos encerrados e os aceitos nunca contam.

| Motivo | Quando ocorre | Os dias contam desde |
|---|---|---|
| Parado no estado atual | O risco está aberto (Identificado, Avaliado ou Em tratamento) e o seu status não mudou | A última mudança de status no histórico; se não houver nenhuma, a data de criação |
| Revisão vencida | A data da próxima revisão passou | Essa data |
| Ação de tratamento vencida ou sem responsável | Uma ação que não está concluída nem cancelada passou do prazo, ou não tem responsável | O prazo mais antigo entre as vencidas; para uma ação sem responsável que não está vencida, a data de criação do risco |
| Impacto alto sem ação de tratamento | O risco é Alto ou Crítico, está no status **Avaliado** e não tem nenhuma ação | O dia em que entrou no status Avaliado |

**Prazo e níveis.** Cada risco tem um prazo em dias que depende do seu **nível** (o residual; se faltar, o inerente; se
faltarem os dois, Médio) e do seu **tipo** (a categoria raiz). Os valores iniciais são Crítico 7, Alto 15, Médio 45 e
Baixo 90 dias, e o administrador pode alterá-los em cada entidade (guia de administração, 4.2). Um risco aparece na lista
quando os dias de algum dos seus motivos alcançam o prazo, e o **nível de escalonamento** é o mais alto atingido por
algum dos seus motivos, contando desde o dia em que esse motivo começou:

| Nível | É atingido em | Quem é avisado |
|---|---|---|
| 1 | O prazo | O proprietário do risco |
| 2 | O dobro do prazo | O grupo responsável ou, se não houver, o supervisor do proprietário (o proprietário também é avisado) |
| 3 | O triplo do prazo | O Comitê (os usuários que podem aceitar riscos) |

Se o proprietário não tem supervisor e o risco não tem grupo, o aviso vai direto para o Comitê.

**A tela.** Filtra-se por entidade, nível e motivo. Cada linha é um risco, do mais urgente ao menos (a urgência cresce
com o nível do risco e com quantas vezes ele ultrapassou o prazo). As colunas são: **Risco** (link para o formulário),
**Entidade**, **Nível**, **Por que está negligenciado** (cada motivo com os seus dias; passando o cursor sobre os dias
você vê a data em que começou; abaixo, o prazo do risco), **Escalonamento** (1/3, 2/3 ou 3/3 com o seu texto) e
**Proprietário** ("Sem responsável" se não houver). Quem tem o direito "Categorias, apetite e tolerância" vê também os
avisos que a próxima execução enviaria. A partir desta tela nada é enviado.

**Avisos.** Uma vez por dia o ERM envia os avisos devidos, mas somente se o administrador ativou as notificações (guia
de administração, 5.1). O mesmo aviso não se repete antes de 7 dias, e se o motivo desaparece não há mais avisos. Você só
recebe avisos de riscos que pode ver, e cada um fica no histórico do risco.

**O que fazer.** Tratar a causa: mudar o status quando ele realmente mudou, registrar a revisão, dar a cada ação um
responsável e um prazo, acrescentar uma ação a um risco Alto ou Crítico que não tem nenhuma. Quando o motivo
desaparece, o risco sai da lista.

### 5.3 Catálogo de normas (2.10.0)

O catálogo de normas responde a uma pergunta que surge antes de cada auditoria: **de cada norma que se aplica à minha
organização, quais áreas estão cobertas por riscos tratados e quais ficam descobertas?** Ele não certifica nada nem
pontua a conformidade: mostra como os riscos do registro cobrem os temas de cada norma.

**O que vem de série.** ISO 9001 (qualidade), ISO 37001 (antissuborno), ISO 37301 (conformidade) e ISO 26000
(responsabilidade social). Cada uma tem de 10 a 11 **áreas**, nomeadas por tema em palavras simples ("Confiabilidade dos
fornecedores", "Conflitos de interesses"), cada uma com um resumo curto de redação própria. O ERM **não guarda texto de
nenhuma norma**: de cada uma cita apenas o número e o título público. **O conteúdo é um rascunho a ser validado por quem
conhece a norma, e um guia que não substitui a norma**; a tela avisa. A ISO/IEC 27001 aparece como um cartão **Gerida no
GRC Manager**: seus controles e evidências ficam lá e o ERM não define áreas para ela. Quem administra pode acrescentar
normas próprias (por exemplo uma de segurança do trabalho): guia de administração, 4.3.

**As normas começam inativas.** Nada aparece até que quem administra ative as normas que se aplicam à entidade.

**Onde.**
- Tela: menu **Riscos corporativos (ERM) > Normas**. É preciso permissão para ver riscos. Um cartão para cada norma
  ativa, com a quantidade de áreas em cada estado e uma tabela com, para cada área, seu nome e resumo, seu estado (texto
  e ícone, nunca só cor), os riscos vinculados (com link para a ficha) e quantos estão tratados, sem tratamento ou
  pendentes. O filtro **Entidade** mostra a entidade e suas filhas (somente as que você pode acessar).
- Aba **Normas** de cada risco: as áreas às quais o risco está vinculado.

**Vincular um risco a áreas (aba Normas do risco).**
- **Áreas vinculadas**: norma e área, com um botão para remover o vínculo. Alterar vínculos exige o direito de atualizar
  o risco; sem ele a aba é somente leitura.
- **Áreas sugeridas**: o ERM propõe as áreas das normas ativas que costumam se relacionar com a categoria do risco (ou
  com a sua categoria mãe). **Uma sugestão é apenas uma proposta: nada é vinculado até você confirmar com Confirmar.**
  "Descartar por ora" não vincula nem guarda nada: a sugestão volta a aparecer da próxima vez. Uma categoria sem chave
  interna (renomeada ou própria) não gera sugestões.
- **Vincular outra área**: escolha qualquer área das normas ativas da entidade do risco.
- Se depois a norma for desativada, os vínculos **são mantidos** e aparecem como "norma não ativa para esta entidade";
  uma área que saiu do catálogo aparece como "área que não está mais no catálogo". Eles não contam na tela de cobertura.

**Como os estados são calculados.** Só são contados ou listados os riscos que **você pode ler**. Cada risco vinculado está:

| Estado do risco | Quando |
|---|---|
| Tratado | Fechado; ou Aceito com aceitação vigente (vigente ou a vencer); ou Em tratamento com pelo menos uma ação (as canceladas não contam) |
| Sem tratamento | Em tratamento sem ações; ou Aceito com a aceitação vencida ou sem data de aceitação; ou Identificado ou Avaliado com nível Alto ou Crítico |
| Pendente | Identificado ou Avaliado com nível Baixo ou Médio (ou sem nível), e qualquer outro estado: ainda não é nem uma coisa nem outra |

O nível usado é o residual; se faltar, o inerente. Cada **área** fica assim:

| Estado da área | Quando |
|---|---|
| Descoberta | Nenhum risco legível está vinculado a ela |
| Em risco | Pelo menos um risco vinculado está sem tratamento |
| Coberta | Tem riscos vinculados e nenhum está sem tratamento (os pendentes não colocam a área em risco) |

Uma área sem riscos está "descoberta", o que não é o mesmo que em risco: significa que ninguém se perguntou ainda se
esse tema se aplica. Use a lista de áreas descobertas para preparar uma auditoria.

**O cartão Gerida no GRC Manager.** Para a ISO/IEC 27001 o cartão não tem áreas próprias: diz que a norma é gerida no
GRC Manager e, se houver números do GRC disponíveis para você, acrescenta uma tabela por tema do Anexo A (A.5 a A.8) com
os controles em Cobertura completa, Cobertura parcial e Sem cobertura, e uma linha com os **Outros controles** (os de
código fora de A.5 a A.8; contam no total mas em nenhum tema). Ele leva ao GRC Manager somente se o GRC Manager estiver
ativo e você puder ver seus riscos.

**Mapa de cobertura por norma (2.11.0).** Além do detalhe por área, o painel principal tem um bloco **Cobertura por
norma** (com um link para a tela Normas): uma barra por norma ativa com quantas áreas ou controles estão com **Cobertura
completa**, **Cobertura parcial** ou **Sem cobertura**. As regras:

| Base | Completa | Parcial | Sem cobertura |
|---|---|---|---|
| ISO 27001, por testes de efetividade (GRC Manager), por controle | O último teste de efetividade do controle foi efetivo | Tem testes, mas o último foi parcial ou não efetivo | Não tem nenhum teste |
| Normas do catálogo, por áreas vinculadas a riscos | Tem riscos vinculados e nenhum está sem tratamento | Algum risco vinculado está sem tratamento | Não tem riscos vinculados |

**O GRC Manager é a fonte de verdade para a ISO 27001 e o ERM não compete com ele.** Os números da 27001 são lidos do
GRC Manager quando ele está ativo e o usuário pode lê-lo; aparecem por tema do Anexo A (A.5 organizacionais, A.6
pessoas, A.7 físicos, A.8 tecnológicos) na tela Normas e no painel. Sem o GRC Manager (ou sem permissão para lê-lo) a
linha da 27001 não aparece no painel nem na API e o ERM mostra apenas as próprias normas; a tela Normas mantém o cartão
"Gerida no GRC Manager" sem números. O ERM não grava nada no GRC.

**Indicador de evidência (2.12.0).** Na tela Normas, cada área que já está **Coberta** mostra também se essa
cobertura pode ser demonstrada a quem audita:

- **Demonstrável**: todos os riscos tratados da área têm respaldo. Um risco encerrado, ou aceito com uma aceitação
  vigente, conta como respaldado (o encerramento ou a aceitação com data já é o registro). Um risco em tratamento só
  tem respaldo se tiver uma **revisão registrada cuja próxima data não passou** (uma próxima data preenchida
  automaticamente em um risco nunca revisado não conta) e **trabalho registrado**: pelo menos uma ação não cancelada
  com um chamado ou uma tarefa de projeto vinculados, iniciados ou encerrados (um chamado ainda não iniciado, ou
  removido, não conta).
- **Sem respaldo**: pelo menos um risco tratado não o tem. Abaixo desse risco a tela indica o que falta: **Falta
  revisão** ou **Falta trabalho registrado**. Uma área coberta apenas por riscos ainda pendentes (nenhum tratado)
  também fica Sem respaldo, porque não há nada a demonstrar.

As áreas parciais ou descobertas não mostram indicador. A linha acima da tabela soma as áreas demonstráveis e as
sem respaldo. O indicador **não altera** os estados de cobertura nem os números da 2.11.0, **não é uma medida de
conformidade**, e a ISO 27001 (gerida no GRC Manager) não mostra nada novo.

**Limites a conhecer.**
- "Por testes de efetividade" **não é uma medida de conformidade nem de implementação**: indica quais controles têm um
  teste e como o último resultou, nada mais.
- O GRC Manager não documenta a aplicabilidade nem a implementação de um controle: um controle que não se aplica e não
  tem testes conta como **Sem cobertura**.
- Os testes **ainda não vencem**: um teste efetivo de anos atrás continua contando como cobertura completa.
- Os números de controles da 27001 (completa, parcial, nenhuma e total) são **globais à instalação do GRC Manager, não
  por entidade do ERM** (os controles não têm entidade). Os **vínculos com riscos** de cada tema são os riscos do GRC que
  você vê nas entidades ativas da sua sessão e com o seu direito sobre Riscos do GRC. O filtro Entidade não altera
  nenhuma das duas coisas: afeta apenas as normas do catálogo.
- "Vínculos com riscos" conta vínculos controle-risco: um risco vinculado a dois controles de um tema conta duas vezes.
- Os controles cujo código está fora de A.5 a A.8 contam no total mas em nenhum tema; a tela os mostra como **Outros
  controles**.

## 6. Indicadores-chave de risco (KRI)

Aba **Indicadores (KRI)**:

1. **Novo indicador**: nome, unidade, sentido ("maior é pior" ou "menor é pior"), limite de alerta, limite
   crítico e frequência.
2. **Registrar valor**: data, valor e comentário. O gráfico mostra as últimas 12 medições em verde
   (normal), laranja (alerta) ou vermelho (crítico).

Os KRIs em alerta ou críticos aparecem no painel.

**KRIs automáticos**: ao criar o indicador, escolha a fonte "Pesquisa salva do GLPI" e uma pesquisa salva
sua (por exemplo, incidentes abertos de uma categoria); quem administra a configuração do ERM pode usar
qualquer pesquisa visível. O valor é o número de resultados: é medido sozinho conforme a
frequência (ação automática ermkri) ou com **Medir agora**.

![Indicadores](../screenshots/kri.png)

## 7. Aceitação formal de um risco

Aceitar um risco é uma decisão da alta administração ou do Comitê de Riscos:

1. O proprietário propõe a decisão **Aceitar** com a sua justificativa.
2. Um usuário com a permissão **Aceitar riscos** abre o risco, deixa a decisão "Aceitar", altera o
   status para **Aceito** e salva.
3. O sistema registra automaticamente **quem e quando** aceitou.

**Validade**: a aceitação vale até a data "Aceitação válida até" (12 meses por padrão, definida pelo Comitê).
30 dias antes o proprietário recebe um aviso e o painel a mostra em "Aceitações a renovar". Para renová-la, o Comitê
estende a data: fica registrada como uma nova aceitação.

Regras:

- **Segregação de funções**: não pode aceitar o risco ninguém que esteja vinculado a ele: nem o **proprietário**, nem quem
  integra o **grupo responsável**, nem os **responsáveis por suas ações ou por seus KRIs**. O controle usa os valores
  que ficam depois de salvar, portanto entregar o risco a outra pessoa na mesma operação não habilita quem
  aceita. A lista de quem pode aceitar já exclui essas pessoas.
- Sem a permissão, a opção "Aceito" não aparece; revogar uma aceitação também exige a permissão.
- O Comitê só pode modificar a decisão, o status, a justificativa e as datas de revisão: a avaliação
  fica bloqueada.
- **A aceitação é revogada sozinha quando muda o que foi aceito.** Se depois de aceito mudar a avaliação (inerente,
  residual ou alvo), o impacto econômico, a decisão de tratamento, o proprietário ou o grupo responsável, o risco
  volta a "Avaliado", são apagados quem, quando e a vigência da aceitação, e o Comitê deve aceitá-lo de novo.
  O sistema avisa na tela quando isso acontece. Mudar a data de revisão ou a justificativa não a revoga.

## 8. Vincular com outros itens

Aba **Itens relacionados**: escolha o tipo (risco ou processo do SGSI, controle, obrigação, fornecedor,
contrato, aplicação, equipamento, projeto, grupo, mudança) e o item. A partir desses objetos, a aba
**Riscos corporativos** mostra o caminho inverso. Exemplo: o risco de ciberataque corporativo vinculado aos
riscos de ransomware e phishing do SGSI.

Quando o item é um processo de negócio do GRC Manager que você pode ver, a aba mostra sob o nome a categoria e o RTO,
RPO e MTPD em horas (os que valem 0 são omitidos; "Não definido" se nenhum estiver definido). O ERM apenas os lê; são
mantidos no GRC Manager.

## 9. Revisões do risco

Aba **Revisões**: cada revisão periódica (oficina, comitê) fica registrada como evidência.

1. Se a avaliação mudou, atualize-a primeiro na aba principal.
2. Em **Revisões**, preencha data, **conclusão** (avaliação confirmada, atualizada, escalada ao Comitê ou
   proposta para encerramento), **participantes**, comentários e a **próxima revisão**. O campo vem proposto com a
   [política de revisão](#91-política-de-revisão) e abaixo mostra [por que essa data](#93-por-que-esta-data).
3. **Registrar revisão**: é salvo um retrato da avaliação daquele momento (inerente, residual, alvo, status
   e decisão). As revisões não podem ser modificadas. A data da última e da próxima revisão do risco são atualizadas.

Se você deixar vazia a próxima revisão, o sistema usa a que a política determina, contada a partir da data da revisão que
você registrou. Se o risco ainda não tem nível (não está avaliado), não há política a aplicar e é proposta uma data
a 12 meses.

O gráfico **Evolução do risco** mostra como o inerente, o residual e o alvo mudaram em cada revisão.

### 9.1 Política de revisão

A **política de revisão** define **com que frequência um risco é revisado** conforme o seu **nível** atual (o residual; se não
tem residual, o inerente) e o seu **tipo** (a categoria raiz: Financeiro, Operacional, etc.). É expressa em **meses
entre revisões** (de 1 a 36). Quem administra o ERM a define em cada entidade (veja o
[guia de administração](admin-guide.md#41-política-de-revisão)); enquanto ninguém a configurar, valem os **valores
iniciais** que o plugin traz (meses entre revisões):

| Tipo de risco | Baixo | Médio | Alto | Crítico |
|---|---|---|---|---|
| Financeiro | 12 | 6 | 3 | 3 |
| Operacional | 12 | 12 | 6 | 3 |
| Conformidade e Fraude | 12 | 6 | 3 | 3 |
| Estratégico, Reputacional, ESG, IA e qualquer outra categoria | 12 | 12 | 6 | 6 |

Um risco financeiro alto é então revisado a cada 3 meses e um baixo, uma vez por ano. Uma entidade pode alterar estes
valores e as suas subentidades os herdam.

**Quando a data da próxima revisão é calculada:**

- **Risco novo sem data de revisão**: o sistema coloca hoje mais os meses da política, desde que o risco
  já tenha nível. Se ainda não está avaliado, fica sem data e o formulário continua mostrando a sugestão de qualidade
  até que seja avaliado; ao avaliá-lo, a data é preenchida sozinha com a política.
- **Ao registrar uma revisão**: a próxima revisão é proposta com a política, contada a partir da data dessa
  revisão. Você pode alterá-la; se a deixar vazia, usa-se a da política.

Ao atualizar o plugin **nenhuma data já informada é modificada**.

### 9.2 Gatilhos que antecipam a data

Além disso, o sistema **antecipa** a próxima revisão quando ocorre algo relevante, sem que ninguém precise lembrar:

| O que acontece | O que o sistema faz |
|---|---|
| **O nível do risco piora** (por exemplo, de Médio a Alto) | A próxima revisão passa a ser a mais próxima entre a data atual e hoje mais os meses do **novo** nível. |
| **Um evento de perda ou uma quase perda é vinculado** ao risco | A próxima revisão passa a ser a mais próxima entre a data atual e hoje mais os **dias para eventos** da entidade (30 por padrão). |
| **Um risco é criado sem data** | Recebe a data da política (veja 9.1). |

Regras que convém conhecer:

- **Só se antecipa, nunca se atrasa.** Se a data que o risco já tem é mais próxima (por exemplo, uma que você
  colocou à mão), ela não é tocada. Alongar um prazo só ocorre ao registrar uma revisão.
- **Um nível que melhora não muda nada.** Tampouco um ganho inesperado: só contam as **perdas** e as
  **quase perdas**.
- **O evento precisa ter ocorrido na data da última revisão ou depois dela** (ou o risco nunca ter sido revisado): um
  evento anterior já pôde ser considerado nessa revisão, então carregar histórico antigo não move datas. Um evento
  sem data de ocorrência conta como recente. Aplica-se em cada vínculo, também quando o risco é vinculado ao criar
  o evento.
- **Mudar a categoria do risco não dispara nada.**
- **Cada mudança automática deixa uma linha no histórico do risco** com o motivo, por exemplo "Próxima revisão
  antecipada para 2027-03-01: o nível aumentou". Se a data já era anterior, nada é feito nem registrado.
- Funciona igual quando a mudança vem da tela ou da API: não depende de alguém ter o navegador
  aberto.
- Um risco com aceitação vigente segue as mesmas regras: antecipar a data de revisão não revoga a aceitação
  (veja o capítulo 7), mas uma piora do nível a revoga, porque muda a avaliação.

### 9.3 Por que esta data

Junto ao campo **Próxima revisão** do formulário do risco e da aba **Revisões** aparece uma explicação curta
de qual regra dá o prazo e de onde ela vem. Por exemplo:

- "Alto + Financeiro: a cada 3 meses (política da entidade Empresa SA)": o prazo vem do que essa entidade salvou.
- "Alto + Financeiro: a cada 3 meses (valor inicial)": ninguém configurou essa célula e usa-se o valor que o plugin traz.

É o que se deve mostrar a um auditor para justificar uma data: nível, tipo, meses e de qual entidade vem a regra.
Não aparece enquanto o risco não tem nível. A explicação fala da **regra**: a data que consta no campo
pode ser anterior se um gatilho a antecipou (o histórico do risco diz quando e por quê).

### 9.4 Aviso "data de revisão além da política"

Entre as sugestões de qualidade do formulário aparece: *"A data de revisão está mais distante do que a política de
revisão permite para este nível: antecipe a data ou revise o risco agora."* Ela marca os riscos cuja próxima
revisão supera hoje mais os meses da sua política (por exemplo, uma data colocada à mão a 12 meses em um risco que deve
ser revisado a cada 3).

- **Só aparece depois que a entidade do risco, ou uma superior, salvou uma política.** Uma entidade que nunca a
  configurou não tem regra e, portanto, não recebe este aviso: ao atualizar o plugin o painel não se enche de
  avisos de um dia para o outro.
- É uma sugestão de qualidade, como as demais: não impede o salvamento e não gera e-mail. Os riscos sem nível ou sem
  data não recebem este aviso (os sem data já têm o seu).
- Não há um campo de "exceção aceita": se você deixar uma data mais distante de propósito, registre o motivo no comentário da
  revisão.

### 9.5 Cartão "Revisões em dia" do painel

O cartão **Revisões em dia** do painel resume o cumprimento com dois números:

- **Riscos ativos com data de revisão vigente**, por exemplo `42 / 50`: dos riscos ativos (não encerrados nem
  eliminados), quantos têm a próxima revisão **sem vencer**. Um risco sem data conta como não vigente. Ao
  clicar no número (ou em **Ver riscos sem data de revisão vigente**, que aparece quando falta algum) abre-se
  a lista dos riscos que faltam, com o botão para voltar ao painel.
- **Revisões dos últimos 12 meses feitas no prazo**, por exemplo `18 / 20` (os dois números do cartão abrem um detalhe: este, quando há alguma fora do prazo, lista os riscos em questão): uma revisão é **no prazo** se foi
  registrada na data que o risco tinha fixada, ou antes. Compara-se com o prazo que estava vigente **quando foi
  registrada** a revisão (incluídas as antecipações por eventos ou por nível e as datas colocadas à mão): esse prazo é
  guardado em cada revisão. Para as revisões anteriores a esta função usa-se a próxima revisão que havia sido fixada pela
  revisão anterior do mesmo risco, e a primeira revisão de um risco conta como no prazo.

Os números ficam laranja quando há riscos ou revisões fora do prazo. Servem como evidência de que a regra é
cumprida.

## 10. Avisos por e-mail

Se o administrador ativou as notificações do GLPI, o plugin avisa por e-mail:

- **Ao atribuírem um risco a você** como proprietário, ou **uma ação de tratamento** como responsável (não se você mesmo atribuir).
- **Quando uma ação do seu risco é cumprida** (se você é o proprietário). Se era a última ação aberta, o aviso diz se
  o risco atingiu o alvo ou se é preciso revisar a avaliação ou o plano.
- **Resumo diário** por risco, ao seu proprietário e aos responsáveis pelas ações e indicadores envolvidos:
  ações atrasadas ou que vencem em 7 dias, revisão atrasada ou nos próximos 14 dias, residual acima do apetite ou
  da tolerância, KRI em alerta ou com medição pendente, plano concluído sem atingir o alvo e avaliação abaixo
  do histórico de perdas. O mesmo alerta se repete no máximo uma vez por semana.
- **Escalonamento de riscos negligenciados**, se o administrador ativou essa notificação: o proprietário, o grupo ou
  supervisor e o Comitê são avisados, por níveis, quando um risco continua negligenciado (veja 5.2). O mesmo aviso se
  repete no máximo a cada 7 dias.

Tudo isso também está sempre à vista em **Meu espaço ERM** e no painel.

## 11. Mapa integrado e relatório para a alta administração

**Mapa integrado de riscos**: reúne os riscos corporativos (ERM) com os de segurança da informação e de
fornecedores do GRC Manager (se estiver instalado e você tiver acesso), contados por nível, com a lista de riscos altos e
críticos de todas as origens. O controle de **coerência** marca os riscos corporativos avaliados abaixo dos
riscos do SGSI ou de fornecedores vinculados: um risco corporativo os agrega, então não deveria ser menor.

**Relatório para a alta administração** (PDF): escolha com qual trimestre comparar e baixe-o. Inclui resumo executivo com a
variação, mudanças do período (riscos que subiram, baixaram, novos, que saíram ou voltaram ao apetite,
encerrados), mapa de calor residual, riscos fora do apetite, os dez principais, tratamento, perdas e a
visão integrada. É gerado para a entidade escolhida no GLPI.

![Relatório para a alta administração](../screenshots/board-report.png)

Os **retratos trimestrais** guardam a avaliação de todos os riscos no começo de cada trimestre (ação
automática) e permitem comparar períodos. Quem tem a permissão de configuração pode gerá-lo à mão.

## 12. Relatar um risco ou um incidente

Qualquer pessoa pode relatar algo que deu errado, que quase deu errado ou que poderia dar errado. Na interface
simplificada está no menu **Plugins → ERM**; na interface padrão, em **Meu espaço ERM → Relatar um
risco ou incidente**. Escolhe-se o tipo (aconteceu algo com perda, quase aconteceu, poderia acontecer), descreve-se e envia-se.
Em **Meus relatos** acompanha-se o status: recebido, considerado ou encerrado sem ação (com o motivo).

A lista opcional **Tipo de risco** indica à equipe de riscos que tipo de risco é ("Não sei" é válido). Se a sua
organização usa o plugin GLPI GRC Manager, a segurança da informação não está na lista: abaixo aparece "É um assunto de
segurança da informação? Relate aqui" (somente se o seu perfil puder usar o relato de autoatendimento do GRC Manager),
que leva a esse relato. Se o GRC Manager estiver ativo mas o seu perfil não puder usar esse relato, a segurança da
informação não é oferecida na lista nem indicada por link: escolha "Não sei" e a equipe de riscos fará a classificação.

A equipe de riscos os analisa em **Relatos recebidos** e os registra como **evento de perda** (incidentes e
quase perdas) ou como **risco corporativo** a avaliar, ou os encerra explicando o motivo. O painel avisa quantos
aguardam análise.

## 13. Sistemas de IA e avaliações de impacto

**Inventário** (menu **Sistemas de IA**): para cada sistema, seu propósito e caso de uso, tipo (IA generativa, voz,
analítica, previsão, visão, decisão automática), implantação e fornecedor, modelo, proprietário, dados pessoais ou
sensíveis, pessoas afetadas, supervisão humana e **classe no AI Act** (mínimo, limitado, alto, proibido).

**Avaliação de impacto** (aba do sistema, ISO/IEC 42001 6.1.4): para nove dimensões (viés, privacidade,
transparência, segurança, confiabilidade e alucinações, supervisão humana, uso indevido, impacto social, conformidade
legal) pontua-se o impacto de 1 a 5 com sua fundamentação. O **nível geral** segue a pior dimensão (e sobe a
crítico com três dimensões significativas). Informam-se as mitigações, o impacto residual e a próxima
avaliação.

Circuito: **rascunho → enviada para aprovação → aprovada ou rejeitada**. Quem a aprova é alguém com a permissão "Aprovar
avaliações" (Comitê de IA ou de riscos) **diferente do autor**; uma avaliação aprovada não é modificada (cria-se uma
nova). A partir de uma avaliação aprovada de nível médio ou superior, **Criar risco corporativo** registra o risco na
categoria "Inteligência artificial", vinculado ao sistema.

**Lacunas de governança** (no formulário e no painel): sistemas em desenvolvimento ou produção de risco limitado ou alto
sem avaliação aprovada vigente, e práticas proibidas.

## 14. Eventos de perda e histórico

A ISO 31000 pede que a análise se apoie em informação confiável. Os eventos de perda são essa evidência.

**Registrar um evento**: menu **Eventos de perda → Adicionar**, ou melhor a partir de onde foi gerenciado: aba
**Eventos de perda → Registrar evento de perda** de um chamado, problema, mudança ou risco. O formulário é
preenchido com os dados da origem (nome, descrição, data, entidade) e o evento fica vinculado.

![Registrar a partir de um chamado](../screenshots/event-from-ticket.png)

- **Tipo**: perda, quase perda ou ganho inesperado. Somente as perdas contam para a probabilidade; as
  quase perdas mostram que o risco está ativo.
- **Datas** de ocorrência (obrigatória) e de detecção.
- **Perda bruta e recuperações** (seguros, reclamações). A **perda líquida** é calculada sozinha.
- **Causa raiz**, para aprender com o evento.
- Aba **Riscos e itens vinculados**: um evento pode materializar vários riscos e estar associado a
  vários chamados.
- Ao vincular uma perda ou quase perda a um risco, sua próxima revisão pode ser antecipada (veja
  [9.2](#92-gatilhos-que-antecipam-a-data)).

**O que diz o histórico** (aba **Eventos de perda** do risco):

![Histórico do risco](../screenshots/risk-loss-history.png)

- **Frequência anual**: eventos com perda dos últimos 3 anos, dividido por 3.
- **Probabilidade anual**: probabilidade de ocorrer pelo menos um evento no ano (1 − e^−frequência), levada à
  escala: 1 evento em 3 anos ≈ 28% (Possível); 4 eventos em 3 anos ≈ 74% (Provável).
- **Impacto sugerido**: a maior perda líquida em relação aos **critérios de impacto econômico** da entidade.
- Compara-se com a avaliação **residual**. Se o histórico sugere um nível maior, aparece um alerta: revise
  a avaliação, ou deixe documentado por que o histórico já não é representativo (por exemplo, os
  controles foram reforçados depois dos eventos).

O sistema **sugere**, não altera a avaliação: a decisão é do proprietário do risco.

**Análise quantitativa** (mesma aba):

- **Perda anual esperada segundo a avaliação**: centro da faixa de probabilidade × centro da faixa de impacto
  econômico.
- **Perda anual esperada segundo o histórico**: frequência anual × perda líquida média dos eventos.
- **Simulação de Monte Carlo**: 10.000 anos simulados com a frequência observada e as perdas registradas; mostra
  a mediana, o **P90** (em 9 de cada 10 anos a perda é menor) e o P99. Serve para dimensionar seguros,
  previsões ou o apetite em dinheiro.

Se a perda esperada segundo o histórico é muito maior que a da avaliação, aparece um aviso.

![Registro de eventos](../screenshots/loss-events.png)

## 15. Meu espaço ERM

Tela pessoal com o que você precisa fazer:

- **Minhas ações pendentes**, ordenadas por prazo (em vermelho as atrasadas, em laranja as que vencem nos
  próximos 30 dias). Você pode mudar o status sem abrir o risco.
- Em cada ação, ao lado do status, a **execução** calculada a partir do trabalho vinculado (ver 5.1).
- **KRIs que eu meço**: último valor, **próxima medição** conforme a frequência e um campo para registrar o valor
  na hora.
- **Riscos de que sou proprietário** (como proprietário ou pela sua área), com seu nível, a posição em relação ao apetite e a próxima
  revisão.

## 16. Painel

![Painel](../screenshots/dashboard.png)

- **Indicadores** por nível residual e exposição econômica máxima total.
- **Mapas de calor** inerente e residual: cada célula mostra quantos riscos e seus códigos (passe o mouse para
  vê-los todos). Comparar os dois mapas mostra o efeito dos controles.
- **Riscos e exposição por categoria**.
- **Fora do apetite**: riscos residuais acima do apetite (laranja) ou acima da tolerância (vermelho).
- **10 maiores riscos residuais**, **ações atrasadas** e **KRIs em alerta**.
- **Todos os números podem ser clicados**: os cartões por nível, cada célula dos mapas de calor, cada
  categoria, os contadores por entidade, "fora do apetite" e "KRIs em alerta" abrem a lista dos riscos que
  estão por trás, com o filtro aplicado à visão e um botão para voltar ao painel.

![Detalhe a partir do painel](../screenshots/drilldown.png)

- **Avaliação × histórico de perdas**: os riscos cuja avaliação é menor do que o que o seu histórico sugere,
  e as perdas líquidas dos últimos 12 meses.
- **Eficácia do tratamento**: quantos riscos atingiram o alvo, estão em andamento, concluíram o plano sem
  atingi-lo ou estão acima do alvo sem plano ("Ver riscos que exigem ação" abre a lista).
- **Revisões em dia**: quantos riscos ativos têm a próxima revisão vigente e quantas revisões dos
  últimos 12 meses foram feitas no prazo (veja 9.5).
- **Execução verificada**: sobre as ações não canceladas dos riscos ativos que você pode ver, quantas têm **evidência**
  (trabalho vinculado), quantas das concluídas foram encerradas **no prazo** ("No prazo (a de b)") e quantas são
  **divergências** entre o declarado e o real. Cada número pode ser clicado e abre a lista dos riscos com ações sem
  evidência, com trabalho concluído fora do prazo ou com divergências. As mesmas cifras vão em uma linha do relatório
  para a alta administração.
- **Riscos por entidade**: se o seu perfil vê várias empresas, uma tabela compara seus indicadores; o nome de cada
  entidade leva ao registro filtrado. Para trabalhar sobre uma única empresa, escolha-a no seletor de entidade do GLPI.

## 17. Categorias e apetite

**Categorias e apetite (ERM)** (exige a permissão de configuração para modificar): cada categoria tem
apetite, tolerância e declaração de apetite padrão. Se uma subcategoria não os define, **herda** os da
superior. Cada empresa pode ajustá-los na aba "Riscos corporativos (ERM)" da sua entidade.
Mudar o apetite atualiza imediatamente a posição de todos os riscos dessa categoria.

## 18. Boas práticas

- Revise cada risco com a frequência que a política da sua organização fixa (a data da "Próxima revisão" é
  calculada pelo sistema) e sempre diante de uma mudança relevante.
- Um risco acima da tolerância deve ter um plano de tratamento com datas, ou uma aceitação formal justificada.
- Registre **todos** os eventos, também as quase perdas: sem dados, a probabilidade é apenas uma opinião.
- Use os KRIs para antecipar: um indicador que se aproxima do limite de alerta é um sinal para o proprietário.
- Os riscos de segurança da informação são geridos em detalhe no SGSI (GRC Manager); no ERM,
  vincule-os a um risco corporativo agregado (por exemplo, "Ciberataque com paralisação do negócio").

## 19. Perguntas frequentes

**Não sei que probabilidade colocar.** Escolha a sua melhor estimativa e explique por quê na descrição. Se já aconteceu nos
últimos anos, é pelo menos Possível. Os eventos de perda e as revisões vão ajustá-la.

**Qual a diferença entre inerente e residual?** O inerente é sem controles; o residual, com os controles que
funcionam hoje. A diferença mostra quanto os controles contribuem.

**Meu risco aparece fora do apetite. Está errado?** Não: significa que é preciso decidir. Mitigue-o com ações até o
alvo, ou peça ao Comitê que o aceite formalmente com uma justificativa.

**Por que não posso aceitar o meu próprio risco?** Por segregação de funções: quem gerencia o risco não pode
decidir sozinho conviver com ele. Isso inclui o proprietário, o grupo responsável e quem tem uma ação ou um KRI
do risco.

**O risco estava aceito e voltou a "Avaliado". O que aconteceu?** Mudou algo do que foi aceito (avaliação, impacto
econômico, decisão de tratamento, proprietário ou grupo responsável) e a aceitação foi revogada sozinha. O Comitê precisa
aceitá-lo de novo.

**O que faço com as sugestões de qualidade?** Leia-as no formulário e complete o que falta. Elas não bloqueiam nada.

**Com que frequência é preciso revisar um risco?** Quem diz é a política de revisão da sua entidade conforme o nível e o tipo do
risco (com os valores iniciais, entre 3 e 12 meses). Antes, se ocorrer uma perda ou quase perda, se o nível piorar
ou se os controles mudarem. Veja o capítulo 9.

**Por que a próxima revisão tem esta data?** Veja a explicação abaixo do campo: indica nível, tipo, meses e
de qual entidade vem a regra. Se a data é anterior à que a regra dá, um evento ou uma piora do nível a
antecipou; o histórico do risco registra isso.

**Os avisos por e-mail não chegam.** Dependem da configuração de e-mail do GLPI: consulte o
administrador.

**Onde vejo o que tenho que fazer?** Em **Meu espaço ERM**.

**Por que o meu risco está em Riscos negligenciados?** Veja a coluna **Por que está negligenciado**: ela informa o motivo
e os dias. Trate a causa (atualize o status, registre a revisão, dê a cada ação um responsável e um prazo, acrescente uma
ação se um risco Alto ou Crítico não tem nenhuma) e o risco sai da lista.

**Por que o meu supervisor ou o Comitê recebeu um aviso do meu risco?** Porque o risco continuou negligenciado por o
dobro (grupo ou supervisor) ou o triplo (Comitê) do seu prazo. O prazo depende do nível e do tipo do risco e é definido
pelo administrador para cada entidade.

O glossário completo está em **Ajuda e glossário** dentro da ferramenta.
