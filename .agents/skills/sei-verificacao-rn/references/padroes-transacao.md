# Padrões de Transação em InfraRN, Manual TRF4

Baseado em `sei_modulos_manual_dev_4_infraphp.md`, Seção "InfraRN (2ª Camada)".

---

## T1 - Sufixo correto por operacao

**Severidade:** Aviso
**Base:** Manual SEI MD §InfraRN - Mecanismo de Controle de Transacao

A classe `InfraRN` implementa controle automatico de conexao e transacao.
O capítulo 4 exige `Controlado` em `cadastrar`, `alterar`, `excluir`, `desativar`, `reativar` e `bloquear`. Use `Conectado` em `consultar`, `listar` e `contar`. O bloqueio é leitura com lock e usa `Controlado` até o fim da transação.
Aplicar esta regra apenas quando o nome do metodo realmente representar um CRUD
padrao.

| Tipo | Sufixo | Abre | Uso |
|------|--------|------|-----|
| Escrita | `Controlado` | Conexao + Transacao | insert, update, delete |
| Leitura | `Conectado` | Conexao apenas | select, count |
| Bloqueio | `Controlado` | Conexão + transação | `bloquear` mantém o lock até o fim da transação |

**Conforme:**
```php
protected function cadastrarControlado($objDTO) {
    // transacao aberta automaticamente
}

protected function consultarConectado($objDTO) {
    // apenas conexao, sem transacao
}
```

**Nao conforme:**
```php
// operacao de escrita com Conectado
protected function cadastrarConectado($objDTO) {
    // conexao sem transacao para operacao de escrita
}
```

---

## T2 - `inicializarObjInfraIBanco()`

**Severidade:** Erro
**Base:** Manual SEI MD §InfraRN

No controle automático, a RN implementa ou herda `inicializarObjInfraIBanco()` com retorno de `BancoSEI::getInstance()`. O controle manual do capítulo 3, linhas 109 a 165, dispensa a herança de `InfraRN`. Nesse caso, confira T4 e T10. Interface e classe de apoio que não persistem também dispensam a herança.

**Conforme:**
```php
class MdRiRestauranteRN extends InfraRN {

    protected function inicializarObjInfraIBanco() {
        return BancoSEI::getInstance();
    }
}
```

**Nao conforme:**
```php
// falta o metodo
class MdRiRestauranteRN extends InfraRN {
    // sem inicializarObjInfraIBanco()
}
```

---

## T3 - RN nao chama BD de outra classe

**Severidade:** Erro
**Base:** Manual SEI MD §Arquitetura em Camadas

RN se comunica apenas com sua propria BD. Para acessar logica de outra
entidade, a RN deve chamar a RN correspondente, que por sua vez usa sua propria
BD.

**Conforme:**
```php
protected function cadastrarControlado($objDTO) {
    $objBD = new MdRiRestauranteBD($this->getObjInfraIBanco());
    $objBD->cadastrar($objDTO);
}
```

**Nao conforme:**
```php
protected function cadastrarControlado($objDTO) {
    $objBD = new MdRiCardapioBD($this->getObjInfraIBanco()); // ERRO
}
```

---

## T4 - Controle manual de conexao/transacao merece revisao

**Severidade:** Aviso
**Base:** Manual SEI MD §InfraRN

O framework gerencia automaticamente abertura e fechamento de conexoes.
Chamadas como `fecharConexao()`, `commitTransacao()` e similares exigem
contexto claro, porque podem contornar o fluxo padrao da `InfraRN`.

**Conforme:**
```php
protected function cadastrarControlado($objDTO) {
    // a InfraRN controla conexao e transacao automaticamente
}
```

**Revisar:**
```php
protected function cadastrarControlado($objDTO) {
    $this->getObjInfraIBanco()->fecharConexao();
}
```

---

## T5 - `try/catch` com `InfraException` e encadeamento de erro

**Severidade:** Aviso
**Base:** Manual 4, seção InfraException

O manual exige tratamento com `try/catch` e orienta encadear o erro original em `InfraException` com mensagem contextual. A ausência detectada pelo auditor é aviso de triagem. Confira o fluxo e o tratamento existente antes de concluir a revisão.

**Conforme:**
```php
protected function cadastrarControlado($objDTO) {
    try {
        // logica...
    } catch (Exception $e) {
        throw new InfraException("Erro ao cadastrar restaurante.", $e);
    }
}
```

**Revisar:**
```php
protected function cadastrarControlado($objDTO) {
    // sem try/catch - excecao propagada sem contexto adicional
}
```

---

## T6 - Efeitos externos somente apos o retorno transacional

**Severidade:** Erro

Um método `*Controlado` contém somente persistência em banco. O wrapper público dispara e-mail, indexação no Solr e demais integrações externas após o commit. O retorno confirma o commit quando a operação encerra a transação que abriu. Se a operação reutilizar uma transação já aberta, o fluxo que a encerra dispara o efeito.

A gravação de uma coluna textual derivada `idx_` faz parte da mesma transação dos dados que a alimentam. Veja a [referência de busca textual](../../../references/padrao-metodos-crud-infraphp.md#coluna-derivada-para-busca-textual).

Motivo: efeito colateral que falha dentro da transacao pode acionar `cancelarTransacao()`
e desfazer silenciosamente a persistencia critica. Alem disso, efeito lento dentro da
transacao aumenta o tempo de lock no banco.

O exemplo do capítulo 3, linhas 225–244, acumula feeds e envia efeitos no método protegido. O padrão transacional do projeto exige o disparo após o commit. Se a transação pertencer ao chamador, delegue a ele o disparo.

Ao acumular feeds, confira também o caminho de rollback. Restaurar `setBolAcumularFeeds` apenas altera o indicador e não descarta a fila. Uma exceção tratada pelo chamador pode deixar feeds da transação cancelada disponíveis para indexação posterior. Antes de adotar acumulação, comprove isolamento ou descarte da fila no fluxo efetivo e preserve feeds anteriores. Sem mecanismo comprovado, registre a limitação e não apresente a acumulação como solução completa.

Para notificações após o commit, trate e registre falhas sem desfazer a persistência concluída. Para vários passos de persistência, um método interno pode organizar o código dentro da mesma fronteira transacional.

**Nao conforme, chamada direta ao metodo protegido:**
```php
public function gerarProcedimentoComEfeitos(MdAbcProcedimentoDTO $objDTO)
{
    $retorno = $this->gerarProcedimentoControlado($objDTO);
    FeedSEIProtocolos::getInstance()->indexarFeeds();
    return $retorno;
}
```

A chamada direta nao passa pelo fluxo publico da `InfraRN`, portanto o efeito
nao possui evidencia de que ocorreu depois do commit.

**Nao conforme (T006, BLOCK):**
```php
protected function gerarProcedimentoControlado($arrParametros)
{
    // persistencia e efeito colateral misturados na mesma transacao
    $objBD->cadastrar($objDTO);
    MdAbcEmailNotificacaoRN::notificar($arrParametros); // ERRO: dentro da transacao
}
```

### Divergencia consciente

O exemplo do capitulo 3 do manual coloca `indexarFeeds()` e o envio de e-mail dentro de `gerarProcedimentoControlado`. Este repositorio nao segue esse exemplo: efeito externo fica no wrapper publico, depois do retorno. Nao "corrigir" o codigo do modulo para a forma do exemplo.

A decomposicao em `<operacao>Interno` e adotada como organizacao de leitura, nao como fronteira transacional.

---

## A1 - Metodo de escrita deve usar `validarAuditarPermissao`

**Severidade:** Erro
**Base:** padrao observado em todos os modulos SEI com trilha de auditoria ativa

Métodos de escrita com sessão de usuário devem chamar
`SessaoSEI::getInstance()->validarAuditarPermissao(...)`, nunca `validarPermissao`
puro. O `validarPermissao` valida o acesso mas nao grava trilha; a omissao da
auditoria e silenciosa e so descoberta em auditoria forense posterior.

O terceiro argumento é o DTO ou a lista de DTOs da operação. O recurso precisa estar na regra SIP para gravar trilha. Sem essa regra, a chamada valida a permissão. Em métodos próprios, confira o recurso correspondente ao fluxo.

**Conforme:**
```php
protected function cadastrarControlado(MdAptEtapaPlDocModeloDTO $objDTO): MdAptEtapaPlDocModeloDTO
{
    try {
        SessaoSEI::getInstance()->validarAuditarPermissao('md_apt_etapa_pl_doc_modelo_cadastrar', __METHOD__, $objDTO);
        // ...
    } catch (Exception $e) {
        throw new InfraException('Erro ao cadastrar.', $e);
    }
}
```

**Nao conforme (A001, BLOCK):**
```php
protected function cadastrarControlado(MdAptEtapaPlDocModeloDTO $objDTO): MdAptEtapaPlDocModeloDTO
{
    SessaoSEI::getInstance()->validarPermissao('md_apt_etapa_pl_doc_modelo_cadastrar'); // sem trilha
}
```

---

## A2 - Metodo de escrita sem verificacao de permissao

**Severidade:** Aviso
**Base:** guardrail local, confirmar intencionalidade

Metodo de escrita sem nenhuma chamada de permissao ou auditoria. Pode ser
intencional quando o metodo e um helper chamado exclusivamente de contexto
interno (hook de evento, tarefa agendada) onde nao ha sessao de usuario ativa.
Nao bloqueia. Exige revisao para confirmar que o caminho de chamada nunca
vem de requisicao HTTP direta.

**Conforme (helper de hook):**
```php
protected function substituirConteudoDocumentoControlado(array $arrParametros): void
{
    // chamado apenas pelo hook md_apt_substituir_documento, sem sessao de usuario
    try {
        // logica interna...
    } catch (Exception $e) {
        throw new InfraException('Erro ao substituir conteudo.', $e);
    }
}
```

**Revisar (A002, WARN):**
```php
public function excluirEmLote(array $arrObjDTO): void
{
    foreach ($arrObjDTO as $objDTO) {
        $this->excluir($objDTO);
    }
}
```

Confira a permissão e a auditoria em cada chamada de `excluir` antes de classificar o aviso.

---

## A3 - Recurso de leitura correto por operacao

**Severidade:** Erro
**Base:** `.agents/references/padrao-auditoria-sip-sei.md`

Operacoes de leitura usam `validarAuditarPermissao`, e o recurso muda conforme a operacao. Nenhum recurso de leitura entra na regra de auditoria do SIP.

| Metodo | Recurso |
|---|---|
| `listarConectado` | `_listar` |
| `contarConectado` | `_listar`, compartilhado com listar |
| `consultarConectado` | `_consultar` |
| `bloquearControlado` | `_consultar`, compartilhado com consultar; e `Controlado` porque o lock so vale dentro da transacao (manual cap. 4) |

Helpers internos e caminhos de hook ou evento sem usuario nao recebem verificacao de sessao artificial.

**Conforme:**
```php
protected function consultarConectado(MdAbcItemDTO $objDTO)
{
    SessaoSEI::getInstance()->validarAuditarPermissao(
        'md_abc_item_consultar',
        __METHOD__,
        $objDTO
    );
}

protected function listarConectado(MdAbcItemDTO $objDTO)
{
    SessaoSEI::getInstance()->validarAuditarPermissao(
        'md_abc_item_listar',
        __METHOD__,
        $objDTO
    );
}
```

**Nao conforme:** usar `_listar` em `consultar` ou em `bloquear`. O recurso `_consultar` e registrado no SIP junto com os demais recursos base da entidade e e o que `sei-gerador-crud` produz.

---

## T7 - `getIdConexao()` nao devolve recurso de conexao

**Severidade:** Erro

O manual e explicito: `getIdConexao()` devolve um identificador, nao um recurso de conexao do PHP. Ele nao pode ser usado em chamada direta da extensao do banco. Por questao de seguranca, o recurso de conexao e privado e controlado pela classe de banco do `InfraPHP`.

Uso legitimo e apenas testar se ja existe conexao aberta antes de abrir:

```php
if (BancoSEI::getInstance()->getIdConexao() == null) {
    BancoSEI::getInstance()->abrirConexao();
}
```

**Nao conforme:** passar o retorno de `getIdConexao()` para `mysqli_*`, `oci_*`, `pg_*` ou equivalente. O modulo nunca fala direto com a extensao do banco.

## T8 - Contrato completo dos metodos `Conectado` e `Controlado`

**Severidade:** Erro
A T1 fixa qual sufixo usar por tipo de operacao. Esta regra fixa o resto do contrato, que o manual detalha e que a T1 sozinha nao cobre.

| Item | Regra |
|---|---|
| Classe | Para usar os sufixos, a classe de regra de negócio herda de `InfraRN`, direta ou indiretamente |
| Visibilidade | O metodo com sufixo e `protected`, nunca `public` nem `private` |
| Parâmetro | No CRUD, use um DTO ou lista conforme a operação. Para outros métodos, encapsule os dados de negócio em um argumento. `InfraRN::__call` admite zero argumentos e, em RN de módulo, um segundo argumento `InfraException`. As exceções internas de infraestrutura têm escopo próprio. |
| `Conectado` | Abre conexao **se ainda nao estiver aberta**. Nao abre transacao |
| `Controlado` | Abre conexao **e** transacao, cada uma **se ainda nao estiver aberta** |
| Chamada | O consumidor chama o metodo publico sem sufixo, resolvido pela `InfraRN`. Nunca o metodo protegido |

Em `InfraRN.php:95–197,230`, quem abre a transação confirma ou cancela. A conexão aberta pela chamada é fechada ao sair se `isBolManterConexaoAberta()` for falso. `BancoSEI` retorna verdadeiro nos quatro adaptadores. Confira o estado anterior no controle manual.

O detalhe do "se ainda nao estiver aberta" importa em chamada encadeada: uma RN que chama outra RN nao abre uma segunda transacao, reaproveita a que ja existe.

**Conforme:**
```php
class MdAbcPedidoRN extends InfraRN
{
    protected function inicializarObjInfraIBanco(): InfraIBanco
    {
        return BancoSEI::getInstance();
    }

    protected function cadastrarControlado(MdAbcPedidoDTO $objDTO): MdAbcPedidoDTO
    {
        // um unico parametro, visibilidade protected, sufixo correto
    }
}
```

**Nao conforme:**
```php
public function cadastrarControlado(MdAbcPedidoDTO $objDTO, $numIdUsuario) // ERRO: public e dois parametros
```

---

## T9 - Antipadrao: uma transacao por elemento do laco

**Severidade:** Erro

Metodo `Conectado` que percorre uma colecao e, para cada elemento, chama uma operacao `Controlado`, abre uma transacao por elemento. O manual manda analisar se o proprio metodo do laco nao deveria ser `Controlado`, para garantir uma unica transacao em todo o processamento.

**Nao conforme:**
```php
protected function processarTudoConectado(array $arrObjDTO): void
{
    foreach ($arrObjDTO as $objDTO) {
        $this->cadastrar($objDTO); // abre e fecha uma transacao a cada volta
    }
}
```

**Conforme:**
```php
protected function processarTudoControlado(array $arrObjDTO): void
{
    foreach ($arrObjDTO as $objDTO) {
        $this->cadastrar($objDTO); // reaproveita a transacao ja aberta
    }
}
```

Consequencia do antipadrao: falha no elemento 40 de 50 deixa 39 gravados e 11 fora, sem atomicidade. Alem disso, o custo de abrir e confirmar transacao repete por elemento.

Quando a atomicidade total nao for desejada, por exemplo em processamento em lote que deve continuar apos falha isolada, a escolha por `Conectado` e legitima e deve estar registrada em comentario no metodo.

---

## T10 - Controle manual exige mecanismo auxiliar de estado

**Severidade:** Aviso
Quando o modulo assume o controle manual pelo `BancoSEI`, o conjunto e `abrirConexao()`, `abrirTransacao()`, `confirmarTransacao()`, `cancelarTransacao()` e `fecharConexao()`.

Em chamadas encadeadas entre metodos, o manual exige **implementar um mecanismo de controle auxiliar** para saber se a conexao ou a transacao ja foi aberta antes de tentar abrir de novo. Sem esse controle, o metodo interno abre uma segunda transacao ou fecha uma conexao que o chamador ainda usa.

Antes de escrever esse mecanismo, reveja a T4: na maioria dos casos a resposta certa e usar `InfraRN` com sufixo e deixar o controle com o framework.

---

## T11 - A RN repete as validacoes ja feitas na interface

**Severidade:** Erro
Todas as regras de negocio levantadas sao implementadas na RN, **inclusive as regras simples que a interface ja valida**, como tamanho maximo de campo e obrigatoriedade.

Motivo: a interface nao e o unico caminho de entrada. A mesma RN e alcancada por WebService, por evento de outro modulo e por script de tarefa, e nenhum deles passa pela validacao da tela.

---

## T12 - Refatoração preserva o limite da transação

**Severidade:** Erro
**Base:** método `__call` de `fontes/sei/src/main/php/infra/infra_php/InfraRN.php`

Vale para refatoração que extrai, move, divide ou renomeia método de RN. Conexão e transação abrem, confirmam e cancelam nos mesmos pontos de antes. Mudar esse limite exige pedido explícito do desenvolvedor.

O `__call` só atua na chamada de nome público que não existe como método da classe. Método `private` roda na conexão e na transação de quem o chama.

| Mudança | Como fazer | Efeito na `InfraRN` |
|---|---|---|
| Extrair trecho de método com sufixo | Método `private` sem sufixo, chamado com `$this->metodo()` | Roda na mesma conexão e na mesma transação e aceita vários parâmetros |
| Usar classe BD em método extraído | Chamar o método extraído só de dentro de método com sufixo | Chamado de fora, roda sem conexão e sem transação |
| Mover escrita de lugar | Manter a escrita dentro de `*Controlado` | `*Conectado` e método sem sufixo não abrem transação |
| Dividir um `*Controlado` em etapas | Manter um `*Controlado` que chama as etapas | Etapas `*Controlado` chamadas por wrapper confirmam cada uma a sua transação, e falha na segunda deixa a primeira gravada |
| Mover `try/catch` em volta de chamada de RN | Manter o `try/catch` no mesmo ponto | Só o `__call` que abriu a transação a cancela; exceção capturada dentro de `*Controlado` deixa o que foi gravado seguir para o commit |
| Criar wrapper de operação | Usar nome diferente do nome público da operação | Método público com o nome da operação impede o `__call`, e a operação roda sem conexão e sem transação |
| Renomear método com sufixo | Procurar os consumidores pelo nome sem sufixo, em todas as classes | Nome antigo só falha em execução, com `Erro processando operação <nome>.` |
| Adicionar método com sufixo | Usar um só sufixo por nome de operação | `xConectado` e `xControlado` juntos fazem toda chamada de `x()` falhar |
| Criar RN usada pelo método | Usar `new`, em qualquer ponto do método | A RN não recebe dependência pelo construtor, e todo `new` usa o mesmo `BancoSEI`; a posição do `new` não muda a transação e não é achado de revisão |

Aplicar também T6 (efeitos externos), T8 (contrato do método com sufixo) e T9 (laço) ao código refatorado.

**Verificação:** a resposta lista cada método com sufixo criado, removido, renomeado ou dividido e cada `try/catch` movido, com o limite da transação antes e depois; sem nenhum deles, a resposta informa isso. Teste de caracterização da refatoração confere também a abertura, a confirmação e o cancelamento da transação.

---

## Matriz de severidade

| ID | Regra | Sev |
|----|-------|-----|
| T1 | Sufixo correto para CRUD padronizado | **Aviso** |
| T2 | inicializarObjInfraIBanco() | **Erro** |
| T3 | RN nao chama BD de outra classe | **Erro** |
| T4 | Controle manual de conexao/transacao merece revisao | **Aviso** |
| T5 | try/catch com `InfraException` e encadeamento de erro | **Aviso** |
| T6 | Efeitos externos somente apos retorno transacional | **Erro** |
| T7 | `getIdConexao()` usado como recurso de conexao | **Erro** |
| T8 | Contrato dos metodos `Conectado` e `Controlado` | **Erro** |
| T9 | Uma transacao por elemento do laco | **Erro** |
| T10 | Controle manual sem mecanismo auxiliar de estado | **Aviso** |
| T11 | RN sem as validacoes ja feitas na interface | **Erro** |
| T12 | Refatoração que muda o limite da transação | **Erro** |
| A1 | Escrita com validarPermissao sem auditoria | **Erro** |
| A2 | Escrita sem verificacao de permissao/auditoria | **Aviso** |
| A3 | Recurso de leitura errado por operacao | **Erro** |
