# Origem e integridade

A equipe aprovou a [revisão b76cf16b6b6b9d386f37ca15dbc8b4d292c9a7f6](https://github.com/cloudflare/security-audit-skill/tree/b76cf16b6b6b9d386f37ca15dbc8b4d292c9a7f6) em 12 de dezembro de 2026. Licença MIT. Copyright (c) 2025-2026 Cloudflare, Inc. O texto integral acompanha a distribuição.

A cópia literal fica em `.agents/security/cloudflare/upstream/` para impedir a descoberta recursiva de uma segunda skill. Contém `LICENSE`, `README.md` e toda a árvore `skills/security-audit/`. O arquivo adjacente `manifesto.json` registra o SHA-256 dos bytes, o identificador do objeto Git e o modo de origem. Os atributos locais impedem conversão automática de texto. Use Node explicitamente para os validadores. Não dependa de bits de execução no Windows.

Na manutenção, execute `python -B ops/cloudflare-security-audit/verificar.py --git <clone-local-da-origem>`. Confira o inventário e os objetos contra o commit aprovado. Durante a revisão, use a política e o manifesto da versão confiável em leitura. Não aceite um manifesto alterado pelo alvo como prova. Uma divergência interrompe a contribuição. A atualização substitui o conjunto inteiro e preserva o adaptador, conforme `docs/stack_ai/manutencao-da-stack.md`. Não instale uma segunda cópia global.

## Materiais de comparação

A conferência de manutenção com Node.js 24.24.0 sobre os objetos originais produziu os seguintes SHA-256 em UTF-8. As duas representações derivam da mesma revisão e mantêm a licença MIT da origem. Não as regenere durante uma revisão.

| Representação no contrato de integração | SHA-256 |
|---|---|
| `hostMethod()` | `df48349ab823f03edc32c72469380048b4e915e0a712faed5e1c9332ba74ada1` |
| `reviewerSection()` | `c0f86198992d8411577d66129409dbdb28c4fe1c1de2ba28e6c34cb2a6528713` |
