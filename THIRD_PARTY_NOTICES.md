# Avisos de terceiros

Este arquivo identifica as skills de terceiros incluídas na stack do SEI. Consulte o [catálogo de skills](docs/stack_ai/README.md#skills-disponíveis) para saber quando usar cada uma. As revisões abaixo identificam a base de origem ou a cópia local indicada.

## Skills de terceiros

| Skill | Origem | Revisão de referência | Licença e registro |
|---|---|---|---|
| `caveman` | [Julius Brussee](https://github.com/JuliusBrussee/caveman) | v1.9.0 | MIT |
| `cloudflare-security-audit` | [Cloudflare](https://github.com/cloudflare/security-audit-skill/tree/b76cf16b6b6b9d386f37ca15dbc8b4d292c9a7f6) | `b76cf16b` | [MIT](.agents/security/cloudflare/upstream/LICENSE) e [proveniência](.agents/skills/cloudflare-security-audit/UPSTREAM.md) |
| `docx` | [Anthropic](https://github.com/anthropics/skills/tree/c82f95bc9d46711013adb11f692bcd915f559ce0/skills/docx) | `c82f95b` | [Apache-2.0](.agents/skills/docx/LICENSE.txt) |
| `frontend-design` | [Anthropic](https://github.com/anthropics/skills/tree/main/skills/frontend-design) | Cópia local em `791821d87c` | [Apache-2.0](.agents/skills/frontend-design/LICENSE.txt) |
| `grill-me` | [Matt Pocock](https://github.com/mattpocock/skills/tree/main/skills/productivity/grill-me) | v1.2.3 | MIT |
| `grilling` | [Matt Pocock](https://github.com/mattpocock/skills/tree/main/skills/productivity/grilling) | v1.2.3 | MIT |
| `impeccable` | [Paul Bakaus](https://github.com/pbakaus/impeccable/tree/179c3919db60d1b097268e241c96cd198698a929) | `skill-v4.13.2` | [Apache-2.0](.agents/skills/impeccable/LICENSE) e [proveniência](.agents/skills/impeccable/UPSTREAM.md) |
| `napkin` | [blader/napkin](https://github.com/blader/napkin) | v6.1.0 | MIT |
| `owasp-playbook` | [OWASP Secure Agent Playbook](https://github.com/OWASP/secure-agent-playbook/tree/79fea6b9115b55687818f8c4073844ee9ba907a6) | v0.2.7 | [CC-BY-4.0 para o playbook](.agents/skills/owasp-playbook/upstream/LICENSE.md) e [CC-BY-SA-4.0 para os dados OWASP e demais avisos](.agents/skills/owasp-playbook/upstream/THIRD_PARTY_NOTICES.md) |
| `pdf` | [Anthropic](https://github.com/anthropics/skills/tree/c82f95bc9d46711013adb11f692bcd915f559ce0/skills/pdf) | `c82f95b` | [Apache-2.0](.agents/skills/pdf/LICENSE.txt) |
| `skill-creator` | [Anthropic](https://github.com/anthropics/skills/tree/main/skills/skill-creator) | Cópia local em `90f7612dea` | [Apache-2.0](.agents/skills/skill-creator/LICENSE.txt) |
| `speckit-analyze`, `speckit-checklist`, `speckit-clarify`, `speckit-constitution`, `speckit-converge`, `speckit-implement`, `speckit-plan`, `speckit-specify`, `speckit-tasks` e `speckit-taskstoissues` | [GitHub Spec Kit](https://github.com/github/spec-kit) | [Template 1.0.3](docs/stack_ai/speckit.md) | MIT |
| `web-artifacts-builder` | [Anthropic](https://github.com/anthropics/skills/tree/c82f95bc9d46711013adb11f692bcd915f559ce0/skills/web-artifacts-builder) | `c82f95b` | Apache-2.0 em `.agents/skills/web-artifacts-builder/LICENSE.txt` |
| `webapp-testing` | [Anthropic](https://github.com/anthropics/skills/tree/c82f95bc9d46711013adb11f692bcd915f559ce0/skills/webapp-testing) | `c82f95bc9d46711013adb11f692bcd915f559ce0` | Apache-2.0 em `.agents/skills/webapp-testing/LICENSE.txt` |
| `writing-for-agents` | [Matt Pocock](https://github.com/mattpocock/skills/tree/main/skills/productivity/writing-for-agents) | v1.2.3 | MIT |

## Adaptações locais

A equipe ajustou os metadados de acionamento das oito skills de apoio administrativo e técnico conforme a [regra 6 de classificação](.agents/references/roteamento-de-skills.md#regras-de-classificacao). As revisões da Anthropic indicadas por `c82f95b` correspondem às cópias de referência do repositório Anatel `ai-skills` antes desses ajustes.

As fases do Spec Kit incluem instruções específicas do SEI. Em `cloudflare-security-audit` e `owasp-playbook`, os avisos se aplicam ao material de origem incorporado pelos adaptadores locais. A [manutenção da stack](docs/stack_ai/manutencao-da-stack.md) descreve como atualizar essas cópias.
