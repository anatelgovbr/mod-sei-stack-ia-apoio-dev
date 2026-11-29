# Critérios para Intercorrente

Em Administração > Peticionamento Eletrônico > Critérios para Intercorrente, o administrador do módulo define o critério próprio de cada tipo de processo e o critério padrão do Peticionamento Intercorrente.

Fora do escopo: uso do critério na conclusão do Peticionamento Intercorrente.

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Alterar critério próprio

### RF-PET-029: Recusar tipo de processo que já tem outro critério

Se o administrador do módulo alterar um critério próprio para um tipo de processo que já tem outro critério próprio, então o sistema deve recusar a alteração com a mensagem "Tipo de Processo já possui Critério Intercorrente associado.".

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetCriterioRNTest.php`.

## Salvar o critério padrão

### RF-PET-030: Manter o critério padrão atual na recusa do novo

Se o sistema recusar o novo critério padrão, então o sistema deve manter gravado o critério padrão atual.

- Verificação: teste automatizado, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetCriterioRNTest.php`.
