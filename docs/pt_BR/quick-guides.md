# Guias rápidos por papel - ERM

Versão do plugin: 2.10.x · GLPI 12

Uma página por papel: o que fazer, onde e com que frequência. O mesmo conteúdo está dentro da ferramenta em
**Riscos corporativos (ERM) > Ajuda e glossário** (ou **Guia do meu papel** em "Meu espaço ERM"). O detalhe de cada tela está no
[manual do usuário](user-manual.md) e um exemplo completo no [caso de ponta a ponta](../en/full-case.md) (em inglês).

## Todo o pessoal

- **Relatar** algo que aconteceu, que quase aconteceu ou que poderia acontecer: menu da interface simplificada, **Relatar um risco
  ou incidente**. Basta contar o que aconteceu, onde e quando.
- Acompanhar o status em **Meus relatos**. A equipe de riscos analisa todos os relatos.
- Relatar de boa-fé nunca é punido.

## Proprietário do risco

| O quê | Onde | Quando |
|---|---|---|
| Registrar os riscos da área | Painel > **Registrar um risco passo a passo** ou **Biblioteca de riscos** | Ao começar e quando surge um risco novo |
| Atender as sugestões de qualidade | Formulário do risco, quadro amarelo | Toda vez que o risco é editado |
| Definir o plano de tratamento | Formulário do risco > aba **Plano de tratamento** | Se a decisão é mitigar ou transferir |
| Registrar eventos de perda | **Eventos de perda** > Adicionar, vinculado ao risco | Quando algo acontece (mesmo que não haja perda) |
| Revisar o risco | Formulário > aba **Revisões** > Registrar revisão | Quando chega a data da próxima revisão (fixada pela política de revisão) |

Tudo o que está pendente fica em **Meu espaço ERM**. Um risco próprio não pode ser aceito: quem o aceita é o Comitê (nem
quem integra o grupo responsável nem quem tem uma ação ou um KRI do risco). Se você mudar algo do que foi aceito
(avaliação, impacto econômico, tratamento, proprietário ou grupo responsável), a aceitação é revogada sozinha e o Comitê deve
aceitar de novo.

### Guia de uma página: minhas revisões

**1. Com que frequência vou revisar meus riscos?** Cada risco tem uma **próxima revisão** que o sistema calcula conforme
o seu **nível** e o seu **tipo**: por exemplo, um risco financeiro alto é revisado a cada 3 meses e um operacional baixo, a cada 12.
A regra é definida por quem administra o ERM na sua entidade; se ainda não a configurou, valem os valores iniciais
(entre 3 e 12 meses). Você não precisa colocar a data à mão: um risco novo já avaliado a recebe sozinho.

**2. Por que esta data?** Abaixo do campo **Próxima revisão** (no formulário e na aba **Revisões**) há uma
frase que o explica, por exemplo "Alto + Financeiro: a cada 3 meses (política da entidade ...)". Se a data é
anterior ao que a regra dá, é porque algo a antecipou; o histórico do risco diz o quê e quando.

**3. O que antecipa a minha data sem que eu faça nada:**

- O **nível do risco piora**.
- Uma **perda ou uma quase perda é vinculada** ocorrida na data da última revisão ou depois (por padrão a revisão passa a
  ficar dentro de 30 dias).
- Nunca se atrasa sozinha: melhorar o nível ou vincular um ganho não muda nada.

**4. O que acontece quando registro uma revisão** (formulário > **Revisões**):

1. Se a avaliação mudou, atualize-a primeiro na aba principal.
2. Preencha data, conclusão, participantes e comentários.
3. Deixe a **próxima revisão** que o sistema propõe ou altere-a (se a deixar vazia, usa-se a da política).
4. **Registrar revisão**: fica salvo o retrato da avaliação, e a data de próxima revisão do risco é
   atualizada. Conte com o aviso do resumo diário 14 dias antes de vencer.

**5. Onde vejo como estou indo:** **Meu espaço ERM** (próxima revisão de cada risco) e, no painel, o cartão
**Revisões em dia**.

## Responsável por ações ou indicadores

- **Meu espaço ERM** mostra as ações atribuídas e os indicadores a medir.
- Atualizar o status e o andamento de cada ação; anexar a evidência como documento.
- Registrar o valor de cada indicador na sua data.
- Avisar o proprietário do risco se uma ação não será cumprida a tempo (e mudar a data com o acordo dele).
- Vincular a cada ação os **chamados ou tarefas de projeto** que a executam (aba **Trabalho associado**) ou criar o chamado
  a partir da ação. O status de execução é calculado sozinho; se disser "Atrasado" ou mostrar uma divergência,
  atualizar a ação ou o trabalho.

## Gestor de riscos (CRO)

- **Semanal**: painel (fora do apetite, sem avaliar, com sugestões de qualidade, ações atrasadas) e relatos do
  pessoal (convertê-los em evento ou risco, ou descartá-los com motivo).
- **Trimestral**: gerar o retrato (**Relatório para a alta administração > Gerar retrato de ... agora**) e baixar o relatório para a alta administração.
- **Anual**: revisar com o Comitê o apetite e a tolerância de cada categoria, os critérios de impacto econômico e
  a metodologia (**Relatório para a alta administração > Baixar a metodologia (PDF)**).
- O cartão **Primeiros passos** do painel indica o que falta para que o processo funcione por completo.
- Controlar mensalmente o cartão **Revisões em dia** (riscos com revisão vigente e revisões feitas no prazo) e
  a sugestão "data de revisão além da política".
- Revisar o cartão **Execução verificada** (ações com evidência, concluídas no prazo e divergências entre o declarado e
  o trabalho real) e abrir o detalhe de cada número.
- Olhar toda semana a tela **Riscos negligenciados** (riscos que ninguém está tratando, com o motivo e o nível de
  escalonamento) e definir os seus prazos na entidade.
- Conferir a tela **Normas** antes de cada auditoria: as áreas **descobertas** e **em risco** de cada norma ativa, e
  verificar se os riscos estão vinculados às áreas certas.

### Guia de uma página: configurar a política de revisão em cinco minutos

Onde: **Administração > Entidades > (sua entidade) > aba "Riscos corporativos (ERM)" > Política de revisão**
(é preciso o direito "Categorias, apetite e tolerância" com Atualizar). Também leva até ela o passo **Definir a
política de revisão** de **Primeiros passos**.

1. **Escolha um ponto de partida (passo 1).** **Padrão (valores iniciais)** se você não sabe qual usar; **Exigente (metade
   do tempo)** se a organização precisa revisar com mais frequência; **Anual (tudo uma vez por ano)** para o mínimo.
   Apenas preenche a tabela: ainda não muda nada.
2. **Ajuste a tabela (passo 2).** Cada célula são meses entre revisões (1 a 36) por tipo de risco e nível; abaixo de
   cada uma você vê o valor vigente e a sua origem (Esta entidade, Herdado, Valor inicial). Deixe vazio o que deve ser herdado da
   entidade superior. Confira os **dias para um evento antecipar uma revisão** (30 por padrão) e pressione
   **Salvar**.
3. **Veja a visualização prévia (passo 3).** Conta quantos riscos ativos têm hoje a revisão mais distante do que a
   política permite. Com **Antecipar essas datas** abre-se uma confirmação que diz quantas datas são movidas e quantos
   riscos são omitidos porque você não pode atualizá-los; **Confirmar e antecipar** as aplica (só antecipa, nunca alonga, e
   deixa uma linha de histórico por risco).
4. **Verifique o resultado.** O passo de Primeiros passos fica feito e o cartão **Revisões em dia** do painel
   mostra o andamento.

### Guia de uma página: riscos negligenciados e o seu escalonamento em cinco passos

Onde: **Riscos corporativos (ERM) > Riscos negligenciados**; os prazos, em **Administração > Entidades > (sua entidade)
> aba "Riscos corporativos (ERM)" > Prazos de riscos negligenciados** (requer o direito "Categorias, apetite e
tolerância" com Atualizar).

1. **Veja a lista.** Cada linha diz por que o risco está negligenciado e há quantos dias; o nível 1, 2 ou 3 indica quem
   é avisado.
2. **Ajuste os prazos.** Dias por nível e tipo de risco (1 a 365; valores iniciais Crítico 7, Alto 15, Médio 45, Baixo
   90). Deixe vazio o que deve ser herdado. Valem na hora.
3. **Confira a visualização prévia.** "Avisos que a próxima execução enviaria" lista quem seria avisado e em que nível. A
   partir da tela nada é enviado.
4. **Ative a notificação (administrador).** **Configurar > Notificações > Notificações > Um risco corporativo não está
   sendo tratado (escalonamento)** é criada inativa: coloque-a em Ativa quando a visualização prévia estiver boa, porque
   a primeira execução pode avisar todo o atraso. As notificações do GLPI e o e-mail precisam estar ativados.
5. **Acompanhe.** Os proprietários tratam os seus riscos; cada aviso enviado fica no histórico do risco. O mesmo aviso
   não se repete antes de 7 dias.

### Guia de uma página: normas e sua cobertura em cinco passos

Onde: **Riscos corporativos (ERM) > Normas**; a ativação, em **Administração > Entidades > (sua entidade) > aba
"Riscos corporativos (ERM)" > Normas do catálogo** (exige o direito "Categorias, apetite e tolerância" com Atualizar).

1. **Ative as normas que se aplicam** (administração): **Ativada** em cada uma; as subentidades herdam ou a desativam.
   Começam inativas. O conteúdo é um rascunho a ser validado por quem conhece a norma.
2. **Acrescente as próprias** se precisar de uma que não está no catálogo (por exemplo segurança do trabalho): chave,
   nome e até 40 áreas com um resumo nas suas palavras.
3. **Vincule os riscos.** Na aba **Normas** de cada risco, confirme as sugestões que servirem ou escolha as áreas à mão.
   Nada é vinculado sem que uma pessoa confirme.
4. **Leia a cobertura.** As áreas descobertas não têm riscos; as em risco têm algum risco sem tratamento (identificado
   ou avaliado como Alto ou Crítico, em tratamento sem ações, ou com a aceitação vencida).
5. **Aja.** Trate os riscos sem tratamento e decida se as áreas descobertas se aplicam à organização. A ISO/IEC 27001 é
   gerida no GRC Manager.

## Comitê de riscos ou alta administração

- Aprovar o apetite e a tolerância por categoria.
- **Aceitar** formalmente os riscos que não serão tratados: formulário do risco, tratamento "Aceitar", justificativa e
  vigência. A aceitação vence aos 12 meses e deve ser renovada.
- Aprovar as avaliações de impacto dos sistemas de IA (nunca as próprias).
- Analisar em cada reunião o relatório trimestral e o mapa integrado.
- Olhar a tela **Riscos negligenciados** em cada reunião: os avisos de nível 3 chegam ao Comitê quando um risco continua
  sem tratamento depois do triplo do seu prazo. O Comitê decide; o ERM não aceita nem muda nada.

## Auditoria interna

- Acesso de leitura a todo o registro, às revisões, ao histórico de mudanças e aos eventos.
- Verificar: aceitações vigentes e não tomadas pelo proprietário, ações atrasadas, riscos sem revisão no ano,
  evidências das ações encerradas, aprovações de IA por terceiros.
- Evidência para baixar: metodologia em PDF (com a data de geração) e relatórios trimestrais.
- Confrontar o status declarado das ações com o trabalho associado (execução verificada e divergências); o
  encerramento de um chamado prova que o trabalho terminou, não a sua qualidade.

## Responsável por IA

- Registrar cada sistema de IA (propósito, dados, fornecedor, classe no AI Act) em **Sistemas de IA**.
- Preencher a avaliação de impacto e enviá-la para aprovação; quem aprova não pode tê-la escrito nem editado.
- Se o impacto é significativo, **Criar risco corporativo** a partir da avaliação.
- Repetir a avaliação uma vez por ano ou quando o sistema muda.
