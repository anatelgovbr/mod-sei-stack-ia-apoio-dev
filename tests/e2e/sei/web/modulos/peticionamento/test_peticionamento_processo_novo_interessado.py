import re

import pytest
from playwright.sync_api import Page, expect

from helpers.login import entrar_no_acesso_externo

# Tipo para peticionamento que o tests/e2e/seeds/peticionamento/seed.php grava com os interessados indicados por CPF ou
# CNPJ. O seed também grava o tipo de contato da seleção de interessado, que o Validar consulta.
TIPO_PROCESSO = "Acompanhamento Legislativo: Estadual/Distrital"
JANELA_DE_CADASTRO = "iframe[name='modal-frame']"


def abrir_indicacao_de_interessado(page: Page, tipo_pessoa: str) -> None:
    """Abre o Processo Novo do tipo com indicação por CPF ou CNPJ e escolhe Pessoa Física ou Pessoa Jurídica."""
    entrar_no_acesso_externo(page)
    page.get_by_role("button", name="Peticionamento", exact=True).click()
    page.get_by_role("link", name="Processo Novo", exact=True).click()
    page.get_by_role("link", name=TIPO_PROCESSO, exact=True).click()
    expect(page).to_have_url(re.compile("acao=md_pet_usu_ext_cadastrar"))
    # A InfraPHP desenha dois rótulos para o rádio; o primeiro recebe o clique
    page.locator(f"label[for='{tipo_pessoa}']").first.click()


def acionar_validacao(page: Page, campo: str, forma: str) -> list[str]:
    """Aciona a validação pelo botão Validar ou pelo Enter no campo, que chamam a mesma função da tela, e devolve os
    alertas. O alerta sai dentro do clique, que só termina depois que alguém o aceita: o tratador guarda a mensagem e
    aceita."""
    alertas: list[str] = []
    page.once("dialog", lambda alerta: (alertas.append(alerta.message), alerta.accept()))
    if forma == "Enter":
        page.locator(f"#{campo}").press("Enter")
        return alertas

    page.locator("#btValidarCPFCNPJ").click()
    return alertas


# Módulo Peticionamento, RF-PET-036 (issue 260 do mod-sei-peticionamento). CPF ou CNPJ incompleto, ou com dígito
# verificador errado, é recusado com alerta, sem abrir o cadastro de interessado. Antes da correção, o CPF de 10 dígitos e o
# CNPJ de 13 passavam, porque a validação completava o número com zeros à esquerda.
@pytest.mark.parametrize(
    ("tipo_pessoa", "campo", "digitos", "forma", "mensagem"),
    [
        pytest.param("optTipoPessoaFisica", "txtCPF", "0684108674", "Validar", "CPF Inválido.", id="cpf com 10 digitos"),
        pytest.param("optTipoPessoaJuridica", "txtCNPJ", "1222333000128", "Validar", "CNPJ Inválido.", id="cnpj com 13 digitos"),
        pytest.param("optTipoPessoaFisica", "txtCPF", "0684108674", "Enter", "CPF Inválido.", id="cpf com 10 digitos e Enter no campo"),
        pytest.param("optTipoPessoaFisica", "txtCPF", "52998224726", "Validar", "CPF Inválido.", id="cpf com digito verificador errado"),
    ],
)
def test_indicacao_de_interessado_recusa_cpf_ou_cnpj_invalido(
    page: Page, tipo_pessoa: str, campo: str, digitos: str, forma: str, mensagem: str
) -> None:
    abrir_indicacao_de_interessado(page, tipo_pessoa)
    page.locator(f"#{campo}").press_sequentially(digitos)

    alertas = acionar_validacao(page, campo, forma)

    assert alertas == [mensagem]
    expect(page.locator(JANELA_DE_CADASTRO)).to_have_count(0)


# Módulo Peticionamento, RF-PET-036. O CPF completo e válido, sem contato cadastrado, abre o cadastro de interessado com o
# CPF informado.
def test_indicacao_de_interessado_abre_cadastro_para_cpf_valido_sem_contato(page: Page) -> None:
    abrir_indicacao_de_interessado(page, "optTipoPessoaFisica")
    page.locator("#txtCPF").press_sequentially("39053344705")

    page.locator("#btValidarCPFCNPJ").click()

    cadastro = page.frame_locator(JANELA_DE_CADASTRO)
    expect(cadastro.locator("#txtCPF")).to_have_value("390.533.447-05")
