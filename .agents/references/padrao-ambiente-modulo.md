# Ambiente do Modulo SEI

Limites de ambiente que o modulo precisa respeitar.

Use Linux, PHP 8.2 com as extensões do manual de instalação, Bootstrap 5.3.1, jQuery 3.7.0 e jQuery UI 1.13.2. Confira versões e limites efetivos.

## Upload de arquivo

| Item | Valor de referencia | Observacao |
|---|---|---|
| `upload_max_filesize` no PHP | 200M | Limite de tamanho de um arquivo enviado |
| `post_max_size` no PHP | 201M, ligeiramente maior que `upload_max_filesize` | Se for igual ou menor, o upload no limite falha, porque o POST carrega o arquivo mais os demais campos |
| `SEI_TAM_MB_DOC_EXTERNO` no SEI | conforme a instalacao | Parametro do SEI que limita o documento externo em megabytes |

O modulo mantem **coerencia com o `SEI_TAM_MB_DOC_EXTERNO`** configurado no SEI como um todo. Nao adotar limite proprio maior que o do sistema.

Cada extensao pode ter limite proprio, em Mb, no menu **Administracao > Extensoes de Arquivos Permitidas** (`ArquivoExtensaoDTO`, atributo `TamanhoMaximo`). O modulo aplica a mesma regra do core em `AnexoRN::validarNumTamanhoRN0867`: vale o limite da extensao e, sem ele, o `SEI_TAM_MB_DOC_EXTERNO`.

Em `AnexoRN::validarNumTamanhoRN0867`, normalize a última extensão em minúsculas e retire espaços. Se o limite específico exceder o geral, informe configuração inválida. Confira o tamanho em bytes no servidor. Com limite geral de 10 MB, teste extensão de 5 MB, sem limite e de 15 MB. Nos dois primeiros casos, aceite o limite exato e recuse um byte a mais. No terceiro, recuse a configuração. Considere o POST completo.

Sintoma tipico da incoerencia: a tela do modulo aceita o arquivo, o servidor rejeita, e o usuario recebe erro sem mensagem util. A validacao do modulo precisa acontecer antes do envio, com o mesmo limite do sistema.

## Como consultar o parametro

```php
$objInfraParametro = new InfraParametro(BancoSEI::getInstance());
$numTamMb = $objInfraParametro->getValor('SEI_TAM_MB_DOC_EXTERNO');
```

Ver `.agents/references/padrao-classes-sistema-sei.md` para o contrato do `InfraParametro`.
