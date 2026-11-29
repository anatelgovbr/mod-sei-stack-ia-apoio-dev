# Gerar Intimação Eletrônica

O usuário interno gera, a partir de um documento do processo, a intimação eletrônica para usuários externos ou pessoas jurídicas, com o Tipo de Acesso Externo que o destinatário recebe no processo.

Fora do escopo: o cumprimento e a resposta da intimação no acesso externo ([intimacao-eletronica-no-acesso-externo.md](intimacao-eletronica-no-acesso-externo.md)); a gravação do parâmetro em Infra > Parâmetros (tela do SEI).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Tipo de Acesso Externo

### RF-PET-054: Ocultar a opção Integral pelo parâmetro do módulo

Onde o parâmetro `MODULO_PETICIONAMENTO_OCULTA_GERAR_INTIMACAO_ACESSO_INTEGRAL` tiver o valor 1, o sistema deve ocultar e desabilitar a opção Integral do Tipo de Acesso Externo na tela Gerar Intimação Eletrônica, para destinatário pessoa física e pessoa jurídica.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/rn/MdPetIntimacaoRNTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_gerar_intimacao_acesso_integral.py`.
