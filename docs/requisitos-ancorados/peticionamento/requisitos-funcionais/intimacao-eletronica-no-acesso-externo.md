# Intimação Eletrônica no acesso externo

O usuário externo vê, na página inicial do acesso externo, quais processos têm intimação eletrônica dirigida a ele e se alguma ainda está pendente de cumprimento.

Fora do escopo: o cumprimento da intimação e a Resposta a Intimação (telas do processo no acesso externo).

Regras de negócio: [regras-de-negocio.md](../regras-de-negocio.md).

## Controle de Acessos Externos

### RF-PET-044: Sinalizar o processo com intimação pendente de cumprimento

Enquanto um processo do Controle de Acessos Externos tiver pelo menos uma intimação pendente de cumprimento, o sistema deve mostrar na linha do processo um único ícone de intimação, em tons vermelhos, com o texto "Existe intimação eletrônica dentro desse processo com pendência de cumprimento." e "Clique para acessar o processo." no tooltip.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intimacao_controle_acessos_externos.py`.

### RF-PET-045: Sinalizar o processo com todas as intimações cumpridas

Enquanto um processo do Controle de Acessos Externos tiver intimação e nenhuma estiver pendente de cumprimento, o sistema deve mostrar na linha do processo um único ícone de intimação, no tom normal, com o texto "Existe intimação eletrônica dentro desse processo e todas já estão cumpridas. Verifique se precisa Responder Intimação." e "Clique para acessar o processo." no tooltip.

- Verificação: testes automatizados, `tests/unit/sei/web/modulos/peticionamento/PeticionamentoIntegracaoTest.php` e `tests/e2e/sei/web/modulos/peticionamento/test_peticionamento_intimacao_controle_acessos_externos.py`.
