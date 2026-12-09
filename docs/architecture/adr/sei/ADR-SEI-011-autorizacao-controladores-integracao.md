# ADR-SEI-011: A verificação de autorização dos arquivos de integração nega por padrão

- Status: aceita
- Data: 2026-12-02
- Proprietário: Equipe SEI
- Participantes afetados: desenvolvimento de módulos, revisão técnica e mantenedores da stack de IA
- Escopo: skill `sei-verificacao-controladores` e revisão técnica dos `*Integracao.php` e dos endpoints SOAP dos módulos; nenhum ID de requisitos ancorados afetado
- Substitui: nenhuma
- Substituída por: nenhuma

## Contexto

O arquivo de integração de um módulo recebe as ações Ajax internas e externas, os serviços do `controlador_ws.php` e a lista de ações sem login. O módulo também pode publicar um endpoint SOAP próprio. Em todas essas portas de entrada, o core valida no máximo o link, e a autorização fica com o módulo.

A verificação anterior exigia `validarPermissao` ou `validarAuditarPermissao` no próprio `case`, antes da primeira linha executável, com um recurso plausível para a ação. Duas premissas dessa regra não se sustentam:

- A autorização não precisa estar no `case`. No padrão da InfraPHP, a RN valida a permissão com `validarAuditarPermissao`, e a regra não seguia a chamada, então bloqueava também esse código. Nos 13 controladores do `master` de 2026-12-02, a regra bloqueava 159 `case`. Seguindo as chamadas, 41 `case` chegam a um método de RN que não valida a permissão em nenhum ponto da cadeia.
- A permissão do SIP só vale no Ajax interno. Na sessão externa e no web service, a `SessaoSEI` sobe desabilitada e `verificarPermissao` devolve `true`. Além disso, `SessaoSEIExterna::validarPermissao` sempre devolve `true`. Nessas portas, a regra aceitava como prova uma chamada que não protege nada.

Também ficavam fora da verificação o endpoint SOAP do módulo, as ações sem login e a entrada e a saída no caminho do controlador.

## Critérios da decisão

- Negar por padrão e falhar fechado: o que não se comprova conta como não autorizado.
- Mediação completa: toda chamada de cada ação é verificada.
- A prova exigida vale na porta de entrada em que a ação roda.
- Toda prova exigida tem correção possível no próprio código, para o bloqueio não virar ruído.
- O passivo legado fica visível sem travar a entrega que não o toca.

## Alternativas consideradas e tradeoffs

### Manter a autorização no próprio `case`

Não exige mudança, mas bloqueia o código que valida a permissão na RN, como a InfraPHP recomenda, e o bloqueio vira ruído. Também aceita, no Ajax externo e no web service, uma chamada que não protege nada. Rejeitada.

### Seguir as chamadas e parar em qualquer RN

Aceita o código que valida na RN, mas também aprova a ação que chega a uma RN sem validação. Também aprova, pela RN, a ação externa e o serviço de web service, em que a permissão não vale. Se a classe do objeto só for conhecida pelo `new` no próprio método, o objeto injetado por atributo, por parâmetro tipado ou por fábrica, que é a prática recomendada, fica fora do drill. Rejeitada.

### Avisar quando a autorização não se comprova

Reduz o atrito com o legado, mas deixa o código novo passar sem prova, e o aviso depende de o agente agir. Rejeitada no Ajax interno e no web service, em que a prova existe no código. Adotada no Ajax externo e nas ações sem login, em que a propriedade do dado não se comprova por análise estática.

### Bloquear o que não se comprova, com a classe resolvida por evidência

Exige tipo declarado ou instanciação visível, e validação na RN alcançada ou no `case`. O legado passa a mostrar os casos sem prova, e a regra de origem da revisão técnica impede que esse passivo bloqueie a mudança que não o agrava. Adotada.

### Usar só testes de autorização em execução

Os testes provam a recusa, mas não cobrem as ações que ninguém testou. Adotada como complemento.

## Decisão e justificativa

A verificação dos arquivos de integração nega por padrão:

1. Cada `case` passa pelo drill com mediação completa, e o resultado é o pior entre as chamadas.
2. A classe de cada objeto se comprova por evidência: tipo declarado, instanciação na classe ou retorno do método que cria o objeto. O nome da variável e o PHPDoc não provam a classe.
3. O drill só para em uma RN cujo método, ou um método que ele chama, valida a permissão.
4. A prova segue a porta de entrada. No Ajax interno, vale a RN que valida ou o recurso validado no `case`. No web service, vale a credencial do sistema. No Ajax externo e nas ações sem login, valem o filtro pelo usuário da sessão ou o dado público, confirmados pelo agente.
5. O endpoint SOAP do módulo passa toda operação pelo gateway `__call`.
6. A entrada crua no caminho do controlador bloqueia, e a saída montada à mão gera aviso.
7. A ação ou o serviço novo ou alterado ganha teste negativo de autorização.
8. A origem do achado segue a revisão técnica: havendo delta, o passivo preexistente sem agravamento vira aviso.

A decisão atende aos critérios porque toda prova exigida se corrige no próprio código: declarar o tipo, validar na RN ou no `case`, ou validar a credencial. O legado fica visível sem travar a entrega.

## Consequências

### Favoráveis

- O código que valida a permissão na RN, como a InfraPHP recomenda, deixa de ser bloqueado.
- O bloqueio mostra o caminho sem prova, até a RN que não valida a permissão.
- O objeto injetado por atributo, por parâmetro tipado ou por fábrica entra no drill.
- O Ajax externo e o web service passam a exigir a prova que vale em cada porta, e o endpoint SOAP e as ações sem login entram na verificação.

### Desfavoráveis

- O legado continua com bloqueios: nos 13 controladores do `master` de 2026-12-02, a CI4 passa de 159 bloqueios para 41 bloqueios e 17 avisos, e a verificação de entrada e saída acrescenta 14 bloqueios e 83 avisos.
- O código sem tipo declarado precisa ganhar o tipo para passar.
- A propriedade do dado no Ajax externo continua dependendo do agente e dos testes.
- A análise é estática: a chamada por variável, como `$obj->$metodo()` ou `$funcao()`, não aparece no drill.

## Verificação

Os testes da skill `sei-verificacao-controladores` falham no auditor anterior e passam no novo. A medição nos controladores do `master` fica registrada na descrição da MR.

## Gatilhos de revisão

- Mudança no `SessaoSEI`, no `SessaoSEIExterna` ou no `controlador_ws.php` que altere onde a permissão do SIP vale.
- Adoção, no core, de autorização por registro.
- Falso positivo recorrente que leve a equipe a ignorar o gate.

## Referências

- `.agents/skills/sei-verificacao-controladores/`: `SKILL.md`, `references/padroes-controladores.md` e `audit.py`
- `.agents/security/matriz-vulnerabilidades-sei.md`, V03
- [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)
- [OWASP Application Security Verification Standard 4.0.3](https://owasp.org/www-project-application-security-verification-standard/), requisitos 4.1.3, 4.1.5 e 4.2.1
