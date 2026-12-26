import re

from playwright.sync_api import Page, expect

from helpers.email import contar_emails
from helpers.login import SEGUNDO_USUARIO_EXTERNO, entrar_no_acesso_externo
from helpers.peticionamento import (
    COMPLEMENTO_COLADO,
    MENSAGEM_DO_CARACTERE_NAO_ACEITO,
    NOME_DO_ARQUIVO_VAZIO,
    RECUSA_DO_ARQUIVO_VAZIO,
    MENSAGEM_DO_ARQUIVO_INDISPONIVEL,
    LIMITE_DO_MODULO_EM_MB,
    LIMITE_DO_PDF_ACIMA_DO_MODULO_EM_MB,
    LIMITE_DO_PDF_EM_MB,
    PDF,
    PDF_ACIMA_DOS_DOIS_LIMITES,
    TIPO_DE_DOCUMENTO_INEXISTENTE,
    assinar_de_novo,
    assinar_na_janela,
    conferir_que_o_processo_nao_existe,
    definir_lista,
    conferir_recusa_de_nome_apos_upload,
    escolher_e_ler_recusa_por_tamanho,
    ler_processo_do_aviso_de_rollback,
    ler_processo_do_recibo,
    ler_rastreio_do_aviso_de_rollback,
    ler_rastro_no_log,
    limite_do_pdf,
    trocar_coluna,
)

CNPJ = "11.999.501/0001-40"
CNPJ_DO_PDF_ACIMA_DO_LIMITE = "11.999.502/0001-94"
CNPJ_DO_RASTRO = "11.999.503/0001-39"
CNPJ_DO_ARQUIVO_INDISPONIVEL = "11.999.504/0001-83"
# Empresa que o seed vincula ao primeiro usuário externo: o segundo, ao validar o CNPJ, pede a alteração do responsável legal
CNPJ_DA_EMPRESA_VINCULADA = "11.222.333/0001-81"
ASSUNTOS_DO_ROLLBACK_DA_ALTERACAO = [
    "SEI Peticionamento: rollback acionado (Alteração de Responsável Legal)",
    "SEI Peticionamento: rollback acionado (Encerramento do Responsável Legal)",
]
RAZAO_SOCIAL = "E2E Empresa do Rollback Ltda"
FLUXO = "Vinculação de Responsável Legal"
COLUNA_DO_TIPO_DE_DOCUMENTO = 1
COLUNA_DO_ARQUIVO_TEMPORARIO = 7
ASSUNTO_DO_ROLLBACK = "SEI Peticionamento: rollback acionado (Vinculação de Responsável Legal)"
MENSAGEM_DA_FALHA = (
    "Não foi possível concluir a Vinculação de Responsável Legal, e nenhum processo foi criado. Tente novamente. "
    "Se o erro continuar, entre em contato com a gestão do SEI deste órgão."
)
# O nome com marcação e "&" aparece na recusa sem "<", ">" e "&": o retorno do upload é lido como HTML
NOME_COM_MARCACAO = "<b>contrato<b> & anexo.pdf"
RECUSA_DO_PDF_ACIMA_DO_LIMITE = 'O arquivo "bcontratob  anexo.pdf" tem 1,50 MB. O tamanho máximo permitido para arquivos PDF é 1 MB.'


# Abre a Vinculação de uma empresa nova e preenche os dados dela e do ato constitutivo, até a escolha do arquivo.
def preencher_ate_o_arquivo(page: Page, cnpj: str) -> None:
    page.get_by_role("link", name="Responsável Legal de Pessoa Jurídica", exact=True).click()
    page.locator("#btnNovoResponsavelLegal").first.click()
    expect(page).to_have_url(re.compile("acao=md_pet_vinc_usu_ext_cadastrar"))

    page.locator("#txtNumeroCnpj").fill(cnpj)
    # A tela só pede o campo do captcha preenchido: a conferência do código está desligada no md_pet_vinc_usu_ext_acoes.php
    page.get_by_placeholder("Digite o código").fill("e2e")
    page.locator("#btnValidarSemWS").click()
    expect(page.locator("#fieldDocumentos")).to_be_visible()

    page.locator("#slTipoInteressado").select_option(index=1)
    page.locator("#txtRazaoSocial").fill(RAZAO_SOCIAL)
    page.locator("#txtLogradouro").fill("Rua A, 10")
    page.locator("#txtBairro").fill("Centro")
    page.locator("#slUf").select_option(index=1)
    expect(page.locator("#selCidade option").nth(1)).to_be_attached()
    page.locator("#selCidade").select_option(index=1)
    # Digitado, e não colado: a máscara do campo apaga o valor preenchido de uma vez
    page.locator("#txtNumeroCEP").press_sequentially("70000000")

    page.locator("#selTipoDocumento").select_option(index=1)
    page.locator("#txtComplementoTipoDocumento").fill("Contrato social")
    page.locator("#labelrdoNatoDigital").click()


# Preenche a Vinculação de uma empresa nova, com o ato constitutivo em PDF, sem assinar.
def preencher_vinculacao(page: Page, cnpj: str = CNPJ) -> None:
    preencher_ate_o_arquivo(page, cnpj)
    page.locator("#fileArquivo").set_input_files(
        files=[{"name": "contrato.pdf", "mimeType": "application/pdf", "buffer": PDF}]
    )
    page.locator("#btnAdicionarDocumentoBotao").click()
    expect(page.locator("#tbDocumento")).to_contain_text("contrato.pdf")
    page.locator("label[for='chkDeclaracao']").first.click()


# Módulo Peticionamento, RT-PET-018, RT-PET-019 e RT-PET-021. O tipo de documento inexistente passa pela tela e só o core
# recusa, na etapa 2, com o processo, o vínculo e o representante já confirmados pela etapa 1: é a falha que travava o
# rollback em produção. O rollback exclui tudo, a tela mostra o resultado sem texto técnico, o administrador do SEI recebe o
# aviso com o motivo, o usuário interno não acha o processo e a nova tentativa com o mesmo CNPJ conclui.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_falha_na_inclusao_dos_documentos_desfaz_a_vinculacao_e_a_nova_tentativa_conclui(page: Page, base_url: str) -> None:
    entrar_no_acesso_externo(page)
    preencher_vinculacao(page)
    documentos = page.locator("#hdnTbDocumento")
    lista_valida = trocar_coluna(documentos, COLUNA_DO_TIPO_DE_DOCUMENTO, TIPO_DE_DOCUMENTO_INEXISTENTE)

    page.get_by_role("button", name="Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DA_FALHA, timeout=60_000)
    expect(assinatura.locator("body")).not_to_contain_text(TIPO_DE_DOCUMENTO_INEXISTENTE)
    processo_desfeito = ler_processo_do_aviso_de_rollback(FLUXO, MENSAGEM_DA_FALHA)
    conferir_que_o_processo_nao_existe(page, base_url, processo_desfeito)

    definir_lista(documentos, lista_valida)
    assinar_de_novo(assinatura)

    assert ler_processo_do_recibo(page, "Responsável Legal") != processo_desfeito


# Módulo Peticionamento, RT-PET-026. O arquivo carregado some da área temporária antes da conclusão, como quando a limpeza
# programada roda com a tela aberta: a conclusão recusa antes de gravar, com a mensagem que orienta a repetir o
# procedimento, sem criar processo nem vínculo e sem acionar o rollback.
def test_arquivo_que_some_da_area_temporaria_e_recusado_antes_de_gravar_sem_rollback(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_vinculacao(page, CNPJ_DO_ARQUIVO_INDISPONIVEL)
    avisos_anteriores = contar_emails(ASSUNTO_DO_ROLLBACK)
    trocar_coluna(page.locator("#hdnTbDocumento"), COLUNA_DO_ARQUIVO_TEMPORARIO, "arquivo-apagado-pela-limpeza")

    page.get_by_role("button", name="Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DO_ARQUIVO_INDISPONIVEL, timeout=60_000)
    expect(assinatura.locator("body")).not_to_contain_text(MENSAGEM_DA_FALHA)
    assert contar_emails(ASSUNTO_DO_ROLLBACK) == avisos_anteriores


# Módulo Peticionamento, RT-PET-022 (ADR-PET-010). Com o limite do PDF em 1 MB, gravado pelo administrador do SEI, o PDF de
# 1,5 MB é recusado ao clicar em Adicionar, com o nome e o tamanho na mensagem, antes de ser transferido: nenhuma
# requisição sai para o servidor, e o arquivo não entra na lista. O nome com marcação aparece sem "<", ">" e "&".
def test_pdf_acima_do_limite_do_sei_e_recusado_antes_da_transferencia(page: Page, base_url: str) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_EM_MB):
        entrar_no_acesso_externo(page)
        preencher_ate_o_arquivo(page, CNPJ_DO_PDF_ACIMA_DO_LIMITE)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), NOME_COM_MARCACAO
        )

    assert mensagem == RECUSA_DO_PDF_ACIMA_DO_LIMITE
    assert requisicoes == []
    expect(page.locator("#tbDocumento")).not_to_contain_text("contrato")


# Módulo Peticionamento, RT-PET-022 (ADR-PET-010). Com a verificação da tela anulada, como quando o JavaScript é contornado, o
# PDF de 1,5 MB é transferido, e o servidor o recusa no upload com a mesma mensagem: o arquivo não entra na lista. O
# InfraUpload lê o retorno do upload como HTML, e o nome com marcação chega ao alerta sem "<", ">" e "&", sem virar marcação.
def test_pdf_acima_do_limite_do_sei_e_recusado_no_upload_sem_a_verificacao_da_tela(page: Page, base_url: str) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_EM_MB):
        entrar_no_acesso_externo(page)
        preencher_ate_o_arquivo(page, CNPJ_DO_PDF_ACIMA_DO_LIMITE)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page,
            page.locator("#fileArquivo"),
            page.locator("#btnAdicionarDocumentoBotao"),
            NOME_COM_MARCACAO,
            verificar_na_tela=False,
        )

    assert mensagem == RECUSA_DO_PDF_ACIMA_DO_LIMITE
    assert len(requisicoes) == 1
    expect(page.locator("#tbDocumento")).not_to_contain_text("contrato")


# Módulo Peticionamento, RT-PET-022 (ADR-PET-010). Com o limite do módulo em 1 MB, abaixo do limite de 2 MB do PDF, o PDF de
# 3 MB recebe, ao clicar em Adicionar, a mensagem do limite do módulo, que é o limite que vale, antes de ser transferido.
def test_arquivo_acima_do_limite_do_modulo_recebe_a_mensagem_do_modulo_antes_da_transferencia(
    page: Page, base_url: str
) -> None:
    with limite_do_pdf(page, base_url, LIMITE_DO_PDF_ACIMA_DO_MODULO_EM_MB, LIMITE_DO_MODULO_EM_MB):
        entrar_no_acesso_externo(page)
        preencher_ate_o_arquivo(page, CNPJ_DO_PDF_ACIMA_DO_LIMITE)
        mensagem, requisicoes = escolher_e_ler_recusa_por_tamanho(
            page,
            page.locator("#fileArquivo"),
            page.locator("#btnAdicionarDocumentoBotao"),
            "contrato.pdf",
            conteudo=PDF_ACIMA_DOS_DOIS_LIMITES,
        )

    assert mensagem == "Tamanho máximo para o arquivo é de 1Mb"
    assert requisicoes == []
    expect(page.locator("#tbDocumento")).not_to_contain_text("contrato.pdf")


# Módulo Peticionamento, RT-PET-020 (ADR-PET-009). Depois do rollback da Vinculação, o usuário interno acha em Infra > Log,
# pelo código do aviso, o rastro em frases legíveis: a etapa que criou o processo, a falha com o motivo informado ao usuário,
# os passos numerados do rollback, o rollback concluído e o aviso enviado.
# Cria um processo, que fica no banco do e2e até o reset do fim da rodada: o usuário externo não exclui processo.
def test_rollback_fica_no_log_do_sei_em_frases_legiveis_com_o_motivo(page: Page, base_url: str) -> None:
    entrar_no_acesso_externo(page)
    preencher_vinculacao(page, CNPJ_DO_RASTRO)
    trocar_coluna(page.locator("#hdnTbDocumento"), COLUNA_DO_TIPO_DE_DOCUMENTO, TIPO_DE_DOCUMENTO_INEXISTENTE)
    page.get_by_role("button", name="Peticionar").first.click()
    assinatura = assinar_na_janela(page)
    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DA_FALHA, timeout=60_000)
    processo = ler_processo_do_aviso_de_rollback(FLUXO, MENSAGEM_DA_FALHA)

    rastro = "\n".join(ler_rastro_no_log(page, base_url, ler_rastreio_do_aviso_de_rollback(FLUXO)))

    assert (
        f"{FLUXO}, etapa 1 de 3 (abertura do processo e gravação do vínculo, do responsável legal e do recibo): "
        f"concluída. Criado o processo {processo} (id "
    ) in rastro
    assert (
        f"{FLUXO}: a etapa em andamento falhou no processo {processo} (id "
    ) in rastro
    assert f"Motivo informado ao usuário: {MENSAGEM_DA_FALHA} Local técnico: " in rastro
    assert f"{FLUXO}, rollback passo 1: recibo " in rastro
    assert f"{FLUXO}: rollback concluído com sucesso. O processo {processo} (id " in rastro
    assert "Aviso enviado por e-mail ao administrador do SEI: rollback acionado." in rastro


# Módulo Peticionamento, RT-PET-024 e RT-PET-027. Ao clicar em Adicionar, antes da transferência e sem nenhuma requisição
# ao servidor, a tela recusa o Complemento colado com caractere que o SEI não aceita e, com o Complemento digitado, o arquivo
# vazio, com o nome sem "<", ">" e "&". Nos dois casos o documento não entra na lista.
def test_complemento_com_caractere_nao_aceito_e_arquivo_vazio_sao_recusados_ao_adicionar(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_ate_o_arquivo(page, CNPJ_DO_PDF_ACIMA_DO_LIMITE)
    complemento = page.locator("#txtComplementoTipoDocumento")
    complemento.fill("")
    complemento.click()
    page.keyboard.insert_text(COMPLEMENTO_COLADO)

    recusa_do_complemento, requisicoes_do_complemento = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), "contrato.pdf", conteudo=PDF
    )
    complemento.fill("Contrato social")
    recusa_do_vazio, requisicoes_do_vazio = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), NOME_DO_ARQUIVO_VAZIO, conteudo=b""
    )

    assert [recusa_do_complemento, recusa_do_vazio] == [MENSAGEM_DO_CARACTERE_NAO_ACEITO, RECUSA_DO_ARQUIVO_VAZIO]
    assert requisicoes_do_complemento + requisicoes_do_vazio == []
    expect(page.locator("#tbDocumento")).not_to_contain_text(".pdf")


# Abre, com o segundo usuário externo, a Alteração de Responsável Legal da empresa que o seed vincula ao primeiro: o CNPJ
# validado já tem vínculo, e a tela carrega a empresa ao marcar a declaração. Preenche o documento até o formato.
def abrir_alteracao_do_responsavel_legal(page: Page) -> None:
    entrar_no_acesso_externo(page, SEGUNDO_USUARIO_EXTERNO)
    page.get_by_role("link", name="Responsável Legal de Pessoa Jurídica", exact=True).click()
    page.locator("#btnNovoResponsavelLegal").first.click()
    page.locator("#txtNumeroCnpj").fill(CNPJ_DA_EMPRESA_VINCULADA)
    # A tela só pede o campo do captcha preenchido: a conferência do código está desligada no md_pet_vinc_usu_ext_acoes.php
    page.get_by_placeholder("Digite o código").fill("e2e")
    page.locator("#btnValidarSemWS").click()
    expect(page.locator("#hdnIdVinculo")).not_to_have_value("")
    page.locator("label[for='chkDeclaracao']").first.click()
    expect(page.locator("#txtRazaoSocial").first).to_have_value("E2E Empresa Vinculada Ltda")
    page.locator("#selTipoDocumento").select_option(index=1)
    page.locator("#labelrdoNatoDigital").click()


# Módulo Peticionamento, RT-PET-024 e RT-PET-027. Na Alteração de Responsável Legal, ao clicar em Adicionar, antes da
# transferência e sem nenhuma requisição ao servidor, a tela recusa o Complemento colado com caractere que o SEI não aceita
# e, com o Complemento digitado, o arquivo vazio. Nos dois casos o documento não entra na lista.
def test_alteracao_recusa_complemento_com_caractere_nao_aceito_e_arquivo_vazio_ao_adicionar(page: Page) -> None:
    abrir_alteracao_do_responsavel_legal(page)
    complemento = page.locator("#txtComplementoTipoDocumento")
    complemento.click()
    page.keyboard.insert_text(COMPLEMENTO_COLADO)

    recusa_do_complemento, requisicoes_do_complemento = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), "contrato.pdf", conteudo=PDF
    )
    complemento.fill("Contrato social")
    recusa_do_vazio, requisicoes_do_vazio = escolher_e_ler_recusa_por_tamanho(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), NOME_DO_ARQUIVO_VAZIO, conteudo=b""
    )

    assert [recusa_do_complemento, recusa_do_vazio] == [MENSAGEM_DO_CARACTERE_NAO_ACEITO, RECUSA_DO_ARQUIVO_VAZIO]
    assert requisicoes_do_complemento + requisicoes_do_vazio == []
    expect(page.locator("#tbDocumento")).not_to_contain_text(".pdf")


# Módulo Peticionamento, RT-PET-026. Na Alteração de Responsável Legal, o arquivo carregado some da área temporária antes da
# conclusão: a conclusão recusa antes de gravar os dados da empresa e de encerrar o responsável legal anterior, com a
# mensagem que orienta a repetir o procedimento, sem acionar o rollback.
def test_alteracao_recusa_arquivo_que_some_da_area_temporaria_antes_de_gravar(page: Page) -> None:
    abrir_alteracao_do_responsavel_legal(page)
    # A empresa do seed não tem endereço, que a tela exige para peticionar
    page.locator("#txtLogradouro").fill("Rua A, 10")
    page.locator("#txtBairro").fill("Centro")
    page.locator("#slUf").select_option(index=1)
    expect(page.locator("#selCidade option").nth(1)).to_be_attached()
    page.locator("#selCidade").select_option(index=1)
    # Digitado, e não colado: a máscara do campo apaga o valor preenchido de uma vez
    page.locator("#txtNumeroCEP").press_sequentially("70000000")
    page.locator("#txtComplementoTipoDocumento").fill("Contrato social")
    page.locator("#fileArquivo").set_input_files(
        files=[{"name": "contrato.pdf", "mimeType": "application/pdf", "buffer": PDF}]
    )
    page.locator("#btnAdicionarDocumentoBotao").click()
    expect(page.locator("#tbDocumento")).to_contain_text("contrato.pdf")
    avisos_anteriores = [contar_emails(assunto) for assunto in ASSUNTOS_DO_ROLLBACK_DA_ALTERACAO]
    trocar_coluna(page.locator("#hdnTbDocumento"), COLUNA_DO_ARQUIVO_TEMPORARIO, "arquivo-apagado-pela-limpeza")

    page.get_by_role("button", name="Peticionar").first.click()
    assinatura = assinar_na_janela(page)

    expect(assinatura.locator("body")).to_contain_text(MENSAGEM_DO_ARQUIVO_INDISPONIVEL, timeout=60_000)
    assert "acao=md_pet_usuario_ext_vinc_pj_concluir_alt" in page.frame(name="modal-frame").url
    assert [contar_emails(assunto) for assunto in ASSUNTOS_DO_ROLLBACK_DA_ALTERACAO] == avisos_anteriores


# RF-PET-046: Vinculação e Alteração de Responsável Legal usam o mesmo quadro de documentos.
def test_nome_de_anexo_recusado_apos_upload_na_vinculacao(page: Page) -> None:
    entrar_no_acesso_externo(page)
    preencher_ate_o_arquivo(page, CNPJ_DO_PDF_ACIMA_DO_LIMITE)
    page.locator("#txtComplementoTipoDocumento").fill("Contrato social")

    conferir_recusa_de_nome_apos_upload(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), page.locator("#tbDocumento")
    )


def test_nome_de_anexo_recusado_apos_upload_na_alteracao_de_responsavel_legal(page: Page) -> None:
    abrir_alteracao_do_responsavel_legal(page)
    page.locator("#txtComplementoTipoDocumento").fill("Contrato social")

    conferir_recusa_de_nome_apos_upload(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), page.locator("#tbDocumento")
    )


# A tela de Atos Constitutivos exige uma vinculação com processo. O teste cria a sua no banco do e2e.
def test_nome_de_anexo_recusado_apos_upload_na_atualizacao_de_atos_constitutivos(page: Page) -> None:
    cnpj = "11.999.506/0001-72"
    entrar_no_acesso_externo(page)
    preencher_vinculacao(page, cnpj)
    page.get_by_role("button", name="Peticionar").first.click()
    assinar_na_janela(page)
    ler_processo_do_recibo(page, "Responsável Legal")

    page.get_by_role("link", name="Responsável Legal de Pessoa Jurídica", exact=True).click()
    page.locator("#txtCnpj").fill(cnpj)
    page.locator("#btnPesquisar").click()
    empresa = page.locator("tr", has_text=cnpj)
    empresa.get_by_role("link", name="Atualizar Atos Constitutivos da Pessoa Jurídica").click()
    expect(page).to_have_url(re.compile("acao=md_pet_vinc_usu_ext_alterar"))
    expect(page.locator("#ifrfrmDocumentoAto")).to_be_attached()
    page.locator("#selTipoDocumento").select_option(index=1)
    page.locator("#txtComplementoTipoDocumento").fill("Contrato social atualizado")
    page.locator("#labelrdoNatoDigital").click()

    conferir_recusa_de_nome_apos_upload(
        page, page.locator("#fileArquivo"), page.locator("#btnAdicionarDocumentoBotao"), page.locator("#tbDocumento")
    )
