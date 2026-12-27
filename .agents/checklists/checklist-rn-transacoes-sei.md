# Checklist de RN e Transacoes SEI

Checklist operacional para revisar `*RN.php`, isolamento de camadas, transacoes
e efeitos colaterais em modulos SEI/SIP.

## Fontes de verdade

- `AGENTS.md` - `Padrão Transacional Obrigatório`, `Guardrails Universais`
- `.agents/skills/sei-verificacao-rn/SKILL.md` - `T1-T12` e `A1-A3`
- `.agents/security/matriz-vulnerabilidades-sei.md` - `V07`
- `.agents/checklists/checklist-seguranca.md` - secoes `1.3`, `1.6`

## Quando usar

- qualquer alteracao em `*RN.php`
- revisao de escrita em BD
- operacoes com email, Solr, indexacao ou integracao externa

## Checklist operacional

| # | Item | Origem | Severidade |
|---|---|---|---|
| 1 | A RN implementa ou herda `inicializarObjInfraIBanco()` e retorna o banco correto. Controle manual e classe sem persistência seguem T4 | `T2` | BLOQUEANTE |
| 2 | A RN acessa apenas sua propria BD; quando precisar outra entidade, delega para outra RN | `T3` | BLOQUEANTE |
| 3 | Metodos CRUD seguem o sufixo esperado quando aplicavel: escrita `Controlado`, consulta/lista/contagem `Conectado`, bloqueio `Controlado` com recurso de consulta | `T1` | AVISO |
| 4 | Controle manual de conexao ou transacao esta contextualizado e nao conflita com o ciclo do `InfraRN` | `T4` | AVISO |
| 5 | Efeitos externos ocorrem após o commit efetivo, pelo responsável pela transação | `V07`, `E2` | ALTA |
| 6 | Excecoes preservam contexto com `InfraException` encadeada quando o metodo faz orchestracao relevante | `T5` (padrao recorrente nos exemplos do manual) | AVISO |
| 7 | RN valida e audita o recurso da operação. A regra SIP determina a gravação da trilha | `L3` | ALTA |

Confira manualmente T7 a T12, inclusive assinatura, escopo de transação, lote e repetição das validações de tamanho e datas na RN.

## Sinais de risco comuns

- RN instanciando `OutraEntidadeBD` diretamente
- email ou integracao externa dentro de metodo `*Controlado`
- `abrirTransacao()` com varios retornos intermediarios sem clareza
- validacao de permissao comentada em metodos de escrita
