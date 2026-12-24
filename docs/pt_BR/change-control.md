# Controle de mudanças - ERM (Gestão de Riscos Corporativos)

Este documento descreve como as mudanças do plugin são controladas: como são classificadas, o que é verificado antes
de publicá-las, como são publicadas e o que deve fazer quem administra a instalação ao atualizar. Descreve o que se
faz hoje; se o processo mudar, este documento é atualizado na mesma mudança.

Versão do plugin: 2.10.x · GLPI 12.0.x · PHP 8.2+ · Estado: **beta**

## 1. Escopo e responsabilidades

- **Mantenedor:** `daniellopez6` (proprietário do repositório e das versões publicadas). É o único que aprova e
  publica; o `CODEOWNERS` atribui todo o repositório a ele.
- **Quem administra a instalação:** decide quando atualizar, faz o backup e segue o guia da seção 6.
- **Vulnerabilidades:** informadas em privado, conforme o `SECURITY.md`. Somente a última versão recebe correções de
  segurança.

## 2. Classificação das mudanças

As versões seguem o versionamento semântico (`X.Y.Z`).

| Tipo | Versão | O que inclui | O que deve acontecer |
|---|---|---|---|
| Correção | `Z` | Erros e ajustes sem mudança de funcionamento. | Testes e verificações automáticas. |
| Funcionalidade | `Y` | Funções novas, tabelas novas, mudanças de comportamento documentadas. | O anterior, mais documentação nos três idiomas e revisão independente. |
| Segurança | `Z` ou `Y` | Mudanças em permissões, aceitação de riscos, entradas externas ou API. | O anterior, mais revisão de segurança; registra-se em `Security` no changelog. |
| Com mudança de comportamento | `Y` | Algo que antes funcionava de um jeito e agora funciona de outro. | Destacado em negrito no changelog, na seção `Changed`. |

Se uma mudança adiciona ou modifica tabelas do banco de dados, a versão sobe (`Y`) e o plugin as cria ao instalar
(ver seção 6).

## 3. O que se verifica antes de publicar

Toda mudança entra por um *pull request* contra `main`. O branch `main` é protegido: não aceita envios diretos nem
reescrita do histórico, exige que o branch esteja atualizado e que passem as verificações `checks` e `integration`
(também vale para o administrador do repositório).

**Verificações automáticas (CI em cada pull request):**
- Sintaxe PHP, testes unitários, estilo de código (PSR-12) e análise estática (PHPStan).
- Que os catálogos de idiomas compilados (`.mo`) coincidam com os `.po`, e que os `.po` estejam em dia com o código.
- Que exista a documentação em todos os idiomas (`tools/check_docs.py`).
- **Integração** em um GLPI 12 real com MySQL: instala o plugin, roda os testes de permissões e da API, desinstala e
  instala novamente.
- Análise de qualidade e segurança do código (SonarCloud).

**Revisão:** a mudança é revisada antes do merge. As mudanças funcionais e de segurança têm também uma revisão
independente do código e uma revisão final de todo o branch.

**Documentação e textos:** cada mudança visível atualiza o `CHANGELOG.md`, os guias (es, en, pt_BR) e as traduções na
mesma mudança.

**Regras de código** (`CONTRIBUTING.md`): acesso ao banco somente pelo iterador do GLPI, controle de permissões em
cada ponto de entrada, templates Twig sem `|raw` sobre dados do usuário e funcionamento sem o GRC Manager.

## 4. Publicação

1. Faz-se o merge do pull request em `main` com todas as verificações em verde.
2. Atualizam-se a versão (`setup.php`, `plugin.xml`) e o `CHANGELOG.md` com a data de publicação.
3. Cria-se a tag do git com o número da versão (por exemplo `2.6.0`) sobre o commit mesclado.
4. Publica-se a *release* no GitHub com o arquivo `glpi-erm-X.Y.Z.tar.bz2` e as notas tiradas do changelog. O arquivo
   não inclui testes nem ferramentas de desenvolvimento.
5. Verifica-se que o arquivo baixa pela URL pública e que é idêntico ao gerado.

A versão do `plugin.xml` aponta para o arquivo da release, por isso a publicação é feita junto com o merge. O estado
do plugin (`beta` ou estável) consta no `plugin.xml` e no `README.md`.

## 5. Volta atrás

- Cada versão publicada continua disponível nas *releases*; para voltar a uma versão anterior, substitui-se a pasta
  do plugin.
- **Faça backup do banco de dados antes de atualizar.** As atualizações adicionam tabelas e colunas mas não apagam
  dados; porém, uma versão anterior não conhece as tabelas novas. Se for preciso voltar depois de usar funções novas,
  restaure o backup.
- A correção de um erro grave é publicada como uma nova versão `Z` sobre `main`; versões já publicadas não são
  reescritas.

## 6. Guia para quem atualiza

1. Backup do banco de dados.
2. Substituir a pasta `glpi/plugins/erm/` pela nova versão.
3. Executar `plugin:install -u glpi --force erm`, `plugin:activate erm` e `cache:clear` (ver o
   [guia de administração](admin-guide.md), seção 2). A instalação é idempotente: cria o que falta e não modifica
   permissões nem dados existentes.
4. Ler no [changelog](../../CHANGELOG.md) a nova versão, em especial `Changed` (mudanças de comportamento) e
   `Security`.
5. Verificar com dois perfis (acesso total e "somente riscos próprios") que as telas afetadas funcionam.

**Versões com impacto para quem administra** (resumo; o detalhe está no changelog):

| Versão | O que revisar |
|---|---|
| 2.11.0 | Sem alterações de esquema nem migração de dados e sem novos direitos: bloco **Cobertura por norma** no painel, cobertura da ISO 27001 por tema do Anexo A (lida do GRC Manager, só se ativo e legível pelo usuário) na tela **Normas** e nova rota `GET /Standards/Overview`. O ERM não grava no GRC. |
| 2.10.1 | Sem alterações de esquema nem migração de dados: apenas a tela **Normas** muda quando nenhuma norma está ativa (aviso destacado com um botão *Ativar normas* para a aba da entidade). Sem novos direitos. |
| 2.10.0 | Quatro tabelas novas: `glpi_plugin_erm_standards` e `glpi_plugin_erm_standardareas` (normas próprias e suas áreas), `glpi_plugin_erm_standardsactive` (ativação por entidade) e `glpi_plugin_erm_risks_standardareas` (vínculos entre riscos e áreas); a atualização do plugin as cria (`plugin:install --force erm` depois de substituir a pasta), nada existente é modificado nem apagado e elas são removidas ao desinstalar. **Todas as normas começam inativas**: nada novo é visível até que quem administra ative normas na aba da entidade. Sem direito de perfil novo nem migração de dados. Tela nova **Normas**, aba **Normas** no risco, seção na aba da entidade e cinco rotas da API de alto nível. O conteúdo que acompanha o plugin (ISO 9001, 37001, 37301, 26000) é um rascunho a ser validado por quem conhece a norma. |
| 2.9.1 | Nova coluna, que aceita nulos, `glpi_plugin_erm_concerns.category_key` (tipo de risco escolhido no relato de autoatendimento); é adicionada automaticamente pela atualização do plugin (`plugin:install --force erm` depois de substituir a pasta), pode ser repetida sem risco e é removida com a tabela na desinstalação. Os relatos existentes ficam vazios. Sem novo direito nem outra migração de dados. |
| 2.9.0 | Novas tabelas `glpi_plugin_erm_neglectpolicies` (prazos por entidade, categoria e nível) e `glpi_plugin_erm_escalations` (avisos enviados); são criadas pela atualização do plugin (`plugin:install --force erm` depois de substituir a pasta) e removidas na desinstalação. Nova ação automática `ermescalate` (diária) e novo evento de notificação `erm_escalation`, **criado inativo**: um administrador precisa ativá-lo (e as notificações do GLPI) para que e-mails saiam; enquanto estiver inativo nada é registrado como enviado, e a primeira execução depois de ativá-lo pode avisar todo o atraso. Sem novo direito de perfil nem migração de dados. Nova tela **Riscos negligenciados**, seção de prazos na aba da entidade e quatro novas rotas da API de alto nível. |
| 2.8.0 | Sem mudança de esquema. O ERM lê o GRC Manager somente pela sua superfície documentada e exige o GRC Manager 2.113.0 ou superior para os controles de cada risco (versões anteriores: esses controles ficam ocultos; o mapa integrado e os riscos do GRC continuam funcionando). O titular dos riscos de fornecedores deixou de aparecer; o aviso por e-mail de controles com falha usa a sessão do proprietário do risco. |
| 2.7.0 | Tabela nova `glpi_plugin_erm_actions_items` (vínculos entre ações e chamados ou tarefas de projeto); criada com `plugin:install --force erm` depois de substituir a pasta; sem migração de dados; removida na desinstalação. Status de execução calculado (informativo), cartão "Execução verificada", `execution` e três rotas novas na API de alto nível. |
| 2.6.1 | Os dados do GRC Manager no mapa integrado, no relatório para a alta administração e nos controles de cada risco seguem os direitos que o próprio GRC Manager exige para cada seção (riscos, riscos de fornecedores, controles). Sem mudança de esquema. |
| 2.6.0 | Tabela nova `glpi_plugin_erm_settings`. Aceitar, revogar ou prorrogar a aceitação de um risco por qualquer API do GLPI fica bloqueado, a menos que se habilite a opção "Permitir aceitar riscos pela API" (desligada de fábrica). O intervalo de `event_review_days` é validado. |
| 2.5.0 | Política de revisão: as datas de revisão são calculadas também sem uma política salva. |

## 7. Compatibilidade

| Componente | Suporte |
|---|---|
| GLPI | `~12.0.0` (testado no CI com 12.0.2). |
| PHP | 8.2 ou superior. |
| GLPI GRC Manager | Opcional. O ERM funciona sem ele; se estiver instalado, o ERM lê seus dados somente para leitura. |

A compatibilidade com o GLPI é declarada no `plugin.xml` e testada no CI. Frente ao GRC Manager ainda não há teste
automático: verifica-se manualmente ao atualizar qualquer um dos dois plugins.
