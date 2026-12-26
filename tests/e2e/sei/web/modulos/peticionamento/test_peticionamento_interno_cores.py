import re

from playwright.sync_api import Page, expect

from helpers.login import entrar_no_sei

ESQUEMAS = (
    "azul_celeste",
    "azul_claro",
    "cereja",
    "cinza_escuro",
    "preto",
    "roxo",
    "verde_floresta",
    "verde_mar",
    "vermelho",
)


def salvar_esquema(page: Page, configuracao: str, esquema: str) -> None:
    page.goto(configuracao)
    if page.locator("#selInfraCores").input_value() != esquema:
        with page.expect_navigation():
            page.locator("#selInfraCores").select_option(esquema)

    with page.expect_navigation():
        page.locator("#divInfraBarraComandosSuperior button[name=sbmUsuarioConfigurar]").click()


def verificar_tooltip(page: Page, esquema: str) -> None:
    resultado = page.evaluate(
        """(esquema) => {
            const tooltip = document.querySelector('#divInfraTooltip');
            const texto = tooltip.querySelector('.infraTooltipTexto');
            const temTexto = texto.textContent.trim().length > 0;
            const amostra = document.createElement('p');
            const escuro = esquema === 'preto' || esquema === 'cinza_escuro';
            amostra.style.color = escuro ? 'white' : 'black';
            amostra.style.backgroundColor = 'white';
            amostra.innerHTML = '<strong>Negrito</strong> <a href="#prova"><span>Link</span></a>';
            texto.append(amostra);

            function rgb(cor) {
                return (cor.match(/[\\d.]+/g) || []).map(Number);
            }
            function fundo(elemento) {
                for (let atual = elemento; atual; atual = atual.parentElement) {
                    const cor = rgb(getComputedStyle(atual).backgroundColor);
                    if (cor.length >= 3 && (cor.length < 4 || cor[3] === 1)) return cor;
                }
                return [255, 255, 255];
            }
            function luminancia(cor) {
                const canais = cor.slice(0, 3).map((valor) => {
                    valor /= 255;
                    return valor <= 0.04045 ? valor / 12.92 : ((valor + 0.055) / 1.055) ** 2.4;
                });
                return 0.2126 * canais[0] + 0.7152 * canais[1] + 0.0722 * canais[2];
            }
            function contraste(elemento) {
                const frente = luminancia(rgb(getComputedStyle(elemento).color));
                const atras = luminancia(fundo(elemento));
                return (Math.max(frente, atras) + 0.05) / (Math.min(frente, atras) + 0.05);
            }

            const elementos = [tooltip.querySelector('.infraTooltipTitulo'), texto,
                ...texto.querySelectorAll('p, li, strong, span, a')].filter((e) => e && e.textContent.trim());
            const link = amostra.querySelector('a');
            const corTexto = getComputedStyle(texto).color;
            const estilos = escuro
                ? getComputedStyle(amostra).color === corTexto
                    && getComputedStyle(link).color === corTexto
                    && getComputedStyle(amostra).backgroundColor === 'rgba(0, 0, 0, 0)'
                : getComputedStyle(amostra).color === 'rgb(0, 0, 0)'
                    && getComputedStyle(amostra).backgroundColor === 'rgb(255, 255, 255)';
            const resultado = {
                minimo: Math.min(...elementos.map(contraste)),
                estilos,
                temTexto,
                negrito: Number(getComputedStyle(amostra.querySelector('strong')).fontWeight) >= 700,
                destino: link.getAttribute('href'),
            };
            amostra.remove();
            return resultado;
        }""",
        esquema,
    )

    assert resultado["minimo"] >= 4.5, (esquema, resultado)
    assert resultado["estilos"], (esquema, resultado)
    assert resultado["temTexto"]
    assert resultado["negrito"]
    assert resultado["destino"] == "#prova"


def test_tooltips_do_peticionamento_interno_respeitam_os_esquemas_de_cores(page: Page) -> None:
    entrar_no_sei(page)
    configuracao = page.locator("#lnkInfraConfiguracaoSistema:visible").first.evaluate("(elemento) => elemento.href")
    page.goto(configuracao)
    esquema_original = page.locator("#selInfraCores").input_value()

    try:
        page.get_by_role("button", name="Peticionamento Interno", exact=True).click()
        page.locator("a[link='md_pet_pi_peticao_iniciar']").click()
        expect(page).to_have_url(re.compile("acao=md_pet_pi_peticao_iniciar"))
        inicio = page.url
        tipo = page.locator("a.ancoraOpcao[onmouseover]").first
        cadastro = tipo.evaluate("(elemento) => elemento.href")

        for esquema in ESQUEMAS:
            salvar_esquema(page, configuracao, esquema)
            page.goto(inicio)
            page.locator("a.ancoraOpcao[onmouseover]").first.hover()
            verificar_tooltip(page, esquema)

            page.goto(cadastro)
            page.locator("#lblNivelAcessoDocPrinc img").hover()
            verificar_tooltip(page, esquema)
    finally:
        salvar_esquema(page, configuracao, esquema_original)
        page.goto(configuracao)
        expect(page.locator("#selInfraCores")).to_have_value(esquema_original)
