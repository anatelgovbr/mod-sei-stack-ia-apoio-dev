"""Exemplo de entrada e testes sintéticos do contrato executivo da ADR-SEI-013."""
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from hashlib import sha256
from pathlib import Path
from unittest.mock import patch

import relatorio


def exemplo():
    local = "Exemplo.php:17"
    registro = {
        "execucoes": {
            "s": dict(fonte="SEI", modalidade="automática", regra="Q1", prova="teste-1",
                      estado="concluída", evidencia="Conferência da sequência.", locais=[local],
                      total_alertas=3, alertas=[
                          dict(id="s1", regra="Q1", local=local),
                          dict(id="s2", regra="Q1", local="Exemplo.php:19"),
                          dict(id="s3", regra="Q1", local="Outro.php:6")]),
            "r": dict(fonte="revisor", modalidade="manual", estado="concluída", regra="Q1",
                      evidencia="Leitura do contrato.", locais=[local], prova="leitura", total_alertas=0),
            "c": dict(fonte="Cloudflare/guiada", modalidade="guiada em homologação",
                      estado="parcial", regra="Comparação", prova="comparação",
                      evidencia="Cobertura limitada ao recorte.", locais=[],
                      total_alertas=1, alertas=[dict(id="c1", local=local, regra="Comparação")]),
        },
        "vinculos": [dict(id=1, local=local, detectou=["s"], confirmou=["r"])],
        "decisoes": [
            dict(alerta="s1", decisao="confirmado", motivo="Duplicidade na comparação.", achado=1),
            dict(alerta="s2", decisao="agrupado", motivo="Mesma comparação.", achado=1),
            dict(alerta="s3", decisao="refutado", motivo="Outra condição de saída."),
            dict(alerta="c1", decisao="pendente", prova_faltante="Referência externa",
                 motivo="A comparação em homologação é complementar.", impede_parecer=False),
        ],
    }
    return dict(
        identidade=dict(data="2026-12-13T10:00:00-03:00", tipo="Revisão técnica por dimensão",
                        alvo="Módulo de demonstração", versao="1.0", commit="a" * 40,
                        base="Fotografia atual", alteracoes_locais="Sem alterações locais."),
        parecer=dict(resultado="✅ PASS", decisao="Apto com ajustes", motivo="Sem bloqueio local.",
                     resumo="O código repete uma condição de ordenação.",
                     riscos="Manutenção de duas expressões.", acoes="Concentrar a ordenação.",
                     ressalvas="Comparação complementar parcial."),
        escopo=dict(incluidos="1 arquivo PHP", excluidos="Demais módulos.",
                    metodologia="Leitura e segunda passada.", limitacoes="Somente o exemplo.",
                    glossario="Q1 identifica o controle de qualidade fictício.",
                    cobertura=[dict(dimensao="Qualidade", estado="WARN", evidencia="Uma repetição.")],
                    controles=[dict(gate="Q1", artefatos="1 arquivo PHP", estado="WARN",
                                    evidencia="Q1 confirmado na segunda passada.")]),
        fortes=[dict(titulo="Ordem explícita", texto="A lista fixa um critério.", prova="Exemplo.php:15")],
        fracos=[dict(titulo="Repetição", texto="A condição aparece duas vezes.", ids=[1])],
        achados=[dict(id=1, titulo="Condição repetida", dimensao="Qualidade", estado="WARN",
                      severidade="MEDIA", origem="preexistente", confirmacao="confirmado",
                      controle="Q1", causa="Comparação duplicada", arquivo="src/Exemplo.php",
                      linhas=[17, 19], rastro="`Exemplo.php:17` leitura -> `:19` repetição",
                      evidencia="A mesma expressão aparece duas vezes.", impacto="Manutenção em dois locais.",
                      ajuste="Extraia a condição.", acionavel=True)],
        plano=[dict(numero=1, titulo="Concentrar o critério de ordenação", etiquetas=["qualidade"],
                    ids=[1], prioridade="P3", justificativa="O comportamento permanece estável.",
                    dependencias=[], acao="Extraia a condição comum.",
                    criterios=["Compare a ordem antes e depois do ajuste."])],
        rastreabilidade=registro)


def vazio():
    d = exemplo()
    d.update(achados=[], plano=[], fortes=[], fracos=[],
             rastreabilidade=dict(execucoes={}, vinculos=[], decisoes=[]))
    d["escopo"]["controles"][0].update(estado="NOT_EXECUTED", evidencia="Sem ambiente de teste.")
    d["escopo"]["cobertura"][0].update(estado="NOT_EXECUTED", evidencia="Sem acesso.")
    d["parecer"].update(resultado="❌ BLOCKED", decisao="Análise humana", motivo="Sem cobertura.",
                        resumo="Verificação pendente.", acoes="Disponibilizar ambiente.",
                        riscos="Cobertura ausente.", ressalvas="Nenhum teste foi executado.")
    return d


def cobertura_piloto():
    d = exemplo()
    d["identidade"]["com_delta"] = False
    d["parecer"].update(resultado="❌ BLOCKED", decisao="Bloquear tecnicamente",
                         resumo="Desvio local confirmado.", motivo="Controle Q1 bloqueante.")
    d["achados"][0]["estado"] = d["escopo"]["controles"][0]["estado"] = "BLOCK"
    d["escopo"]["cobertura"] = [
        dict(dimensao=f"Área {n}" if n else "Qualidade", estado=estado, evidencia="Exemplo sintético.")
        for n, estado in enumerate(["BLOCK"] * 3 + ["PASS"] * 2 + ["NOT_EXECUTED"] * 7)]
    r = d["rastreabilidade"]
    r["execucoes"]["teste"] = dict(fonte="PHPUnit", modalidade="local", estado="concluída",
                                   evidencia="Seis casos.", total_alertas=0)
    r["execucoes"]["play"] = dict(fonte="OWASP", modalidade="manual", estado="selecionada",
                                  evidencia="Somente seleção.", total_alertas=0)
    r["execucoes"]["c"].update(total_alertas=0, alertas=[])
    r["decisoes"].pop()
    for n in range(106):
        chave = f"p{n}"
        r["execucoes"]["s"]["alertas"].append(dict(id=chave, regra="Q1", local=f"Outro.php:{n+10}"))
        r["execucoes"]["s"]["total_alertas"] += 1
        r["decisoes"].append(dict(alerta=chave, decisao="pendente", impede_parecer=False,
                                  prova_faltante="Índices instalados" if n < 104 else "Regra de nomenclatura",
                                  motivo="O escopo cobre apenas o arquivo de exemplo."))
    return d


def extensa():
    d = exemplo()
    d["escopo"]["controles"] *= 45
    d["plano"][0]["criterios"] = [f"Compare a sequência do caso {i}." for i in range(70)]
    d["achados"][0]["arquivo"] = "diretorio/" * 35 + "Exemplo.php"
    r = d["rastreabilidade"]
    for i in range(2, 9):
        arquivo = f"Exemplo{i}.php"
        local = arquivo + ":17"
        r["execucoes"]["r"]["locais"].append(local)
        r["vinculos"].append(dict(id=i, local=local, detectou=["r"]))
        d["achados"].append(dict(d["achados"][0], id=i, arquivo=arquivo, severidade="BAIXA",
                                  rastro=f"`{local}` leitura -> `:19` repetição"))
        d["plano"][0]["ids"].append(i)
    return d


class TestRelatorio(unittest.TestCase):
    def setUp(self):
        pasta = tempfile.TemporaryDirectory()
        self.addCleanup(pasta.cleanup)
        self.pasta = Path(pasta.name)

    def test_db02_refutada_preserva_inventario_e_outra_causa(self):
        dados = exemplo()
        registro = dados["rastreabilidade"]
        fonte = registro["execucoes"]["s"]
        for i, local in enumerate(["DTO.php:32", "release.php:374"] * 2):
            alerta = f"db{i}"
            fonte["alertas"].append(dict(id=alerta, regra="DB02", local=local))
            fonte["total_alertas"] += 1
            registro["decisoes"].append(dict(alerta=alerta, decisao="refutado",
                                              motivo="Conceito comprovado pelo contrato."))
        arquivos = relatorio.emitir(dados, self.pasta, formatos=["html"])
        p = relatorio.carregar(arquivos["json"], exigir_par=True)
        self.assertEqual([1], p["plano"][0]["ids"])
        self.assertEqual(5, next(x for x in p["triagem"] if x["execucao"] == "s")["refutado"])
        for formato in ("md", "html"):
            self.assertNotIn(b"DB02", arquivos[formato].read_bytes())

    def test_comparacao_independente_do_parecer(self):
        from consolidar import consolidar
        for estado in ("concluída", "parcial", "não executada", None):
            d = exemplo()
            e, r = d["escopo"], d["rastreabilidade"]
            e["cobertura"].append(dict(dimensao="Segurança", estado="PASS", evidencia="Controle local."))
            if estado in (None, "não executada"):
                r["decisoes"].pop()
                r["execucoes"]["c"].update(total_alertas=0, alertas=[])
            if estado is None:
                del r["execucoes"]["c"]
            else:
                r["execucoes"]["c"]["estado"] = estado
            if estado == "parcial":
                e["controles"].append(dict(gate="cloudflare-security-audit", artefatos="Exemplo",
                                           estado="NOT_EXECUTED", evidencia="Recorte da guia."))
            with self.subTest(estado=estado):
                p = consolidar(d)["apresentacao"]
                self.assertEqual("✅ PASS", p["parecer"]["resultado"])
                self.assertEqual(["Q1"], [x["gate"] for x in p["escopo"]["controles"]])
                if estado is None:
                    self.assertIn("Cloudflare", p["escopo"]["limitacoes"])
                elif estado == "parcial":
                    self.assertIn("Recorte da guia.", p["escopo"]["limitacoes"])
            e["controles"].append(dict(gate="cloudflare-security-audit-local", artefatos="Exemplo",
                                       estado="NOT_EXECUTED", evidencia="Sem prova local."))
            with self.assertRaises(ValueError):
                consolidar(d)
            d["parecer"].update(resultado="❌ BLOCKED", decisao="Análise humana")
            consolidar(d)

    def test_fundamento_do_parecer(self):
        from consolidar import consolidar
        d = vazio()
        for k in ("cobertura", "controles"):
            d["escopo"][k][0]["estado"] = "PASS"
        d["parecer"].update(resultado="✅ PASS", decisao="Apto tecnicamente")
        consolidar(d)
        for caso in (d, exemplo()):
            for decisao in ("Bloquear tecnicamente", "Análise humana"):
                caso["parecer"].update(resultado="❌ BLOCKED", decisao=decisao)
                with self.subTest(decisao=decisao), self.assertRaises(ValueError):
                    consolidar(caso)

    def test_bloqueio_com_lacuna_e_passivo(self):
        from consolidar import consolidar
        d = exemplo()
        d["parecer"].update(resultado="❌ BLOCKED", decisao="Análise humana")
        d["escopo"]["cobertura"][0]["estado"] = "NOT_EXECUTED"
        d["achados"][0]["estado"] = "BLOCK"
        d["identidade"]["com_delta"] = False
        with self.assertRaises(ValueError):
            consolidar(d)
        d["parecer"]["decisao"] = "Bloquear tecnicamente"
        consolidar(d)
        d["identidade"]["com_delta"] = True
        with self.assertRaises(ValueError):
            consolidar(d)
        d["achados"][0]["origem"] = "ampliado"
        consolidar(d)
        d["achados"][0].update(origem="preexistente", estado="WARN")
        d["escopo"]["cobertura"][0]["estado"] = "WARN"
        d["parecer"].update(resultado="✅ PASS", decisao="Apto com ajustes")
        consolidar(d)

    def test_estado_de_execucao_e_pendencia(self):
        from consolidar import consolidar
        for estado in ("inventado", "selecionada", "não executada"):
            d = exemplo()
            d["rastreabilidade"]["execucoes"]["c"]["estado"] = estado
            with self.subTest(estado=estado), self.assertRaisesRegex(ValueError, "execução c"):
                consolidar(d)
        d = exemplo()
        r = d["rastreabilidade"]
        r["decisoes"][-1]["impede_parecer"] = True
        d["parecer"].update(resultado="❌ BLOCKED", decisao="Análise humana")
        with self.assertRaisesRegex(ValueError, "homologação"):
            consolidar(d)
        r["execucoes"]["c"]["fonte"] = "Q2"
        d["parecer"].update(resultado="✅ PASS", decisao="Apto com ajustes")
        with self.assertRaises(ValueError):
            consolidar(d)
        d["parecer"].update(resultado="❌ BLOCKED", decisao="Análise humana")
        consolidar(d)
        del r["decisoes"][-1]["prova_faltante"]
        with self.assertRaises(ValueError):
            consolidar(d)

    def test_cobertura_e_pendencias_por_prova(self):
        arquivos = relatorio.emitir(cobertura_piloto(), self.pasta, ("html",))
        p = relatorio.carregar(arquivos["json"])
        self.assertIn("12 dimensões", p["parecer"]["resumo"])
        self.assertIn('<p class="tipo">Revisão Técnica Completa</p>', arquivos["html"].read_text(encoding="utf8"))
        for ext in ("md", "html"):
            texto = arquivos[ext].read_text(encoding="utf8")
            for trecho in ("PASS 2", "BLOCK 3", "execução insuficiente 7", "104 alertas", "2 alertas",
                           "Índices instalados", "Regra de nomenclatura", "teste · concluída",
                           "play · selecionada", "PHPUnit · concluída", "Cloudflare/guiada · parcial"):
                self.assertIn(trecho, texto)
        self.assertEqual(106, p["triagem"][0]["pendente"])
        self.assertEqual(1, p["totais"]["issues"])

    def test_lint_repetido_e_contribuicao_compartilhada(self):
        from consolidar import consolidar
        d = exemplo()
        r = d["rastreabilidade"]
        x = r["execucoes"]
        del x["c"]
        r["decisoes"].pop()
        x["inicio"] = dict(x["s"], estado="parcial", total_alertas=1, alertas=[x["s"]["alertas"].pop(1)])
        x["s"]["total_alertas"] = 2
        x["s"]["locais"].append("Outro.php:6")
        r["decisoes"][-1].update(decisao="confirmado", achado=2)
        d["achados"].append(dict(d["achados"][0], id=2, arquivo="Outro.php", linhas=[6],
                                  rastro="`Outro.php:6` leitura"))
        d["plano"][0]["ids"].append(2)
        r["vinculos"].append(dict(id=2, local="Outro.php:6", detectou=["s"]))
        x["manual"] = dict(x["r"], fonte="LLM", prova="independente")
        x["copia"] = dict(x["r"], fonte="CI")
        r["vinculos"][0].update(detectou=["s", "manual"], reutilizou=["copia"])
        p = consolidar(d)["apresentacao"]
        self.assertEqual((3, 2), (p["totais"]["alertas"], p["totais"]["achados"]))
        for fonte, papel in (("SEI", "compartilhados"), ("LLM", "compartilhados"),
                             ("revisor", "confirmou"), ("CI", "reutilizou")):
            self.assertEqual([1], p["fontes"][fonte][papel])
        self.assertEqual([2], p["fontes"]["SEI"]["exclusivos"])

    def test_par_e_uma_consolidacao(self):
        import consolidar
        import validar_relatorio
        with patch.object(consolidar, "consolidar", wraps=consolidar.consolidar) as revisar:
            arquivos = relatorio.emitir(exemplo(), self.pasta)
            self.assertEqual({"md", "json"}, arquivos.keys())
            self.assertEqual(0, validar_relatorio.main(["validar", arquivos["md"]]))
            html = relatorio.reemitir(arquivos["md"], formatos=("html",))
            self.assertTrue(html["html"].exists())
            revisar.assert_called_once()
        p = relatorio.carregar(arquivos["json"])
        self.assertEqual(dict(achados=1, ocorrencias=2, alertas=4, issues=1), p["totais"])
        self.assertEqual([1], p["fontes"]["SEI"]["exclusivos"])
        self.assertEqual([1], p["fontes"]["revisor"]["confirmou"])
        self.assertEqual("✅ PASS", p["parecer"]["resultado"])
        self.assertEqual(1, p["triagem"][2]["pendente"])
        self.assertNotIn("rastreabilidade", p)
        self.assertIn(p["plano"][0]["markdown"], arquivos["md"].read_text(encoding="utf8"))

    def test_hipotese_e_outras_fontes(self):
        d = extensa()
        r = d["rastreabilidade"]
        r["execucoes"]["x"] = dict(r["execucoes"]["r"], fonte="inspeção", prova="outra")
        r["execucoes"]["y"] = dict(r["execucoes"]["r"], fonte="reuso")
        r["vinculos"][1].update(detectou=["r", "x"], reutilizou=["y"])
        d["achados"][-1].update(confirmacao="hipótese", acionavel=False)
        d["plano"][0]["ids"].pop()
        p = relatorio.carregar(relatorio.emitir(d, self.pasta)["json"])
        self.assertEqual([2], p["fontes"]["revisor"]["compartilhados"])
        self.assertEqual([2], p["fontes"]["reuso"]["reutilizou"])
        self.assertEqual(8, p["totais"]["achados"])
        self.assertEqual(7, len(p["plano"][0]["ids"]))
        self.assertEqual({"MEDIA": 1, "BAIXA": 7}, p["series"]["dimensao"]["itens"][0]["segmentos"])

    def test_sem_achados(self):
        from apresentacao import VAZIO
        arquivos = relatorio.emitir(vazio(), self.pasta, ("html",))
        p = relatorio.carregar(arquivos["json"])
        self.assertEqual("❌ BLOCKED", p["parecer"]["resultado"])
        self.assertTrue(all("omissao" in s for s in p["series"].values()))
        for ext in ("md", "html"):
            self.assertIn(VAZIO, arquivos[ext].read_text(encoding="utf8"))

    def test_dados_incompativeis_antes_da_gravacao(self):
        for alterar in [
            lambda d: d["parecer"].update(decisao="Bloquear tecnicamente"),
            lambda d: d["identidade"].update(data="2026-12-13"),
            lambda d: d["escopo"]["controles"][0].update(estado="NOT_EXECUTED"),
            lambda d: d["plano"][0].update(prioridade="P5"),
            lambda d: d["plano"][0].update(dependencias=[1]),
            lambda d: d["plano"][0].update(ids=[1, 2]),
            lambda d: d["plano"].clear(),
            lambda d: d["plano"].append(dict(d["plano"][0], numero=2)),
            lambda d: d["achados"][0].update(linhas=[17]),
            lambda d: d["achados"][0].update(categoria="Inaplicável"),
            lambda d: d["rastreabilidade"]["decisoes"].pop(),
            lambda d: d["rastreabilidade"]["execucoes"]["s"].update(fonte="Cloudflare/guiada"),
            lambda d: (d["achados"][0].update(confirmacao="hipótese", acionavel=False), d.update(plano=[])),
        ]:
            d = exemplo()
            alterar(d)
            with self.subTest(linha=alterar.__code__.co_firstlineno), self.assertRaises(ValueError):
                relatorio.emitir(d, self.pasta)
        self.assertEqual([], list(self.pasta.iterdir()))

    def test_integridade_colisao_e_compatibilidade(self):
        a = relatorio.emitir(exemplo(), self.pasta, ("html",))
        b = relatorio.reemitir(a["json"], formatos=("html",))
        self.assertNotEqual(a["html"], b["html"])
        self.assertEqual(a["html"].read_bytes(), b["html"].read_bytes())
        with self.assertRaises(ValueError):
            relatorio.reemitir(a["json"])
        with self.assertRaises(FileNotFoundError):
            relatorio.carregar(self.pasta / "ausente.md")
        a["md"].write_text("## Revisao tecnica\n--- ISSUE 5 ---\nlegado\n--- FIM ISSUE 5 ---", encoding="utf8")
        for origem in (a["md"], a["json"]):
            with self.assertRaises(ValueError):
                relatorio.carregar(origem)
        a["json"].unlink()
        with self.assertWarns(UserWarning):
            parcial = relatorio.reemitir(a["md"], formatos=("html",))
        self.assertIn("--- FIM ISSUE 5 ---", parcial["html"].read_text(encoding="utf8"))
        for antigo in ({"versao": 3}, {"versao": 2}, exemplo()["rastreabilidade"]):
            a["json"].write_bytes(json.dumps(antigo).encode())
            with self.assertRaises(ValueError):
                relatorio.carregar(a["json"])
        a["json"].write_bytes(json.dumps({"issues": ["--- ISSUE 5 ---"]}).encode())
        with self.assertWarns(UserWarning):
            self.assertIn("ISSUE 5", relatorio.carregar(a["json"])["texto"])

    def test_falha_no_markdown_preserva_json(self):
        gravar = relatorio._gravar

        def falha(caminho, dados):
            if caminho.suffix == ".md":
                raise OSError("sem espaço")
            gravar(caminho, dados)

        with patch.object(relatorio, "_gravar", falha), self.assertRaisesRegex(OSError, "JSON preservado"):
            relatorio.emitir(exemplo(), self.pasta)
        origem, = self.pasta.iterdir()
        self.assertEqual("✅ PASS", relatorio.carregar(origem)["parecer"]["resultado"])

    def reemitir_isolado(self, origem, formatos, sem_pdf=False):
        for nome in ("relatorio.py", "apresentacao.py", "formatar_html.py", "formatar_pdf.py"):
            (self.pasta / nome).write_bytes(Path(__file__).with_name(nome).read_bytes())
        if "html" in formatos:
            recursos = Path(__file__).parent / "templates/html"
            shutil.copytree(recursos, self.pasta / "templates/html", dirs_exist_ok=True)
        codigo = """
import sys
from pathlib import Path
sys.path.insert(0, str(Path.cwd()))
origem = Path(sys.argv[1]).resolve()
raiz = Path(sys.argv[2])
par = {origem.with_suffix('.json'), origem.with_suffix('.md')}
lidos = set()
proibidas = []
def bloquear(evento, args):
    if evento == 'open' and isinstance(args[0], str):
        caminho = Path(args[0]).resolve()
        if caminho in par and args[1] == 'r':
            lidos.add(caminho)
            return
        if not caminho.is_relative_to(raiz) and caminho.suffix.lower() not in ('.php','.md','.json','.env'):
            return
    elif evento == 'import':
        if args[0] not in ('consolidar','validar_relatorio','selecao_revisao','audit','plays_aplicaveis'):
            return
    elif evento not in ('subprocess.Popen','os.system','os.exec','os.spawn','os.startfile') and not evento.startswith('socket.'):
        return
    proibidas.append((evento,args[0]))
    raise AssertionError(proibidas)
sys.addaudithook(bloquear)
import relatorio
formatos = sys.argv[3:]
arquivos = relatorio.reemitir(origem, 'saida', formatos)
assert not proibidas, proibidas
assert lidos == par
assert set(arquivos) == set(formatos)
assert 'pdf' in formatos or 'reportlab' not in sys.modules
for arquivo in arquivos.values():
    print(arquivo)
"""
        opcoes = ["-S"] if sem_pdf else []
        raiz = Path(__file__).resolve().parents[3]
        proc = subprocess.run([sys.executable, "-I", "-B", "-X", "utf8", *opcoes, "-c", codigo,
                               origem.name, raiz, *formatos], cwd=self.pasta, stdout=subprocess.PIPE,
                              env={**os.environ, "PATH": ""}, check=True, encoding="utf8")
        return {f.suffix[1:]: self.pasta / f for f in map(Path, proc.stdout.splitlines())}

    def test_html_interativo_preserva_texto_sem_dependencias_externas(self):
        from html import escape
        for entrada in (exemplo(), vazio()):
            entrada["identidade"]["alvo"] = "Módulo A & B"
            entrada["parecer"]["resumo"] += " <script>texto()</script>"
            arquivos = relatorio.emitir(entrada, self.pasta, ("html",))
            p = relatorio.carregar(arquivos["json"], exigir_par=True)
            pagina = arquivos["html"].read_text(encoding="utf8")
            for trecho in ('<dialog', 'Buscar no relatório', 'Marcadores', 'Todas as dimensões',
                           'Todas as severidades', 'font/woff2;base64,', 'Módulo A &amp; B',
                           escape(p["parecer"]["resumo"]), p["identidade"]["id"]):
                self.assertTrue(trecho in pagina, trecho)
            self.assertIn('<p class="tipo">Revisão Técnica Parcial por Dimensão</p>', pagina)
            self.assertNotIn('class="art"', pagina)
            self.assertIn('href="#ScanSearch"', pagina)
            self.assertEqual(7, pagina.count('<h2 id="cap-'))
            self.assertEqual(len(p["plano"]), pagina.count('<pre tabindex="0">'))
            self.assertFalse(any(x in pagina for x in ('<script src=', '<script>texto()', 'href="https:')))
            for grupo in p["plano"]:
                self.assertTrue(escape(grupo["markdown"]) in pagina)

    def test_isolamento_sem_bibliotecas_pdf(self):
        origem = relatorio.emitir(exemplo(), self.pasta)["json"]
        self.assertTrue(self.reemitir_isolado(origem, ("html",), sem_pdf=True)["html"].is_file())

    def test_reemissao_isolada_v2_anterior_e_atual(self):
        try:
            import pymupdf
            import formatar_pdf
        except ModuleNotFoundError as exc:
            self.skipTest(str(exc))

        def paginas(pdf):
            with pymupdf.open(pdf) as doc:
                return [pag.get_text() for pag in doc]

        antigo = self.pasta / "v2-anterior.json"
        for ext in (".json", ".md"):
            arquivo = antigo.with_suffix(ext)
            original = Path(__file__).parent / "evals/files" / arquivo.name
            arquivo.write_bytes(original.read_bytes().replace(b"\r\n", b"\n"))
        atual = relatorio.emitir(extensa(), self.pasta, ("html", "pdf"))
        for origem in (antigo, atual["json"]):
            md = origem.with_suffix(".md")
            p = relatorio.carregar(origem, exigir_par=True)
            self.assertEqual(md.read_bytes(), relatorio.markdown(p))
            hashes = {f: sha256(f.read_bytes()).digest() for f in (origem, md)}
            controle = atual if origem != antigo else relatorio.reemitir(origem, formatos=("html", "pdf"))
            for entrada, formatos in ((md, ("html",)), (md, ("pdf",)), (origem, ("pdf", "html"))):
                with self.subTest(par=origem.name, formatos=formatos):
                    saidas = self.reemitir_isolado(entrada, formatos)
                    if "pdf" in saidas:
                        self.assertEqual(paginas(controle["pdf"]), paginas(saidas["pdf"]))
                    if "html" in saidas:
                        self.assertEqual(controle["html"].read_bytes(), saidas["html"].read_bytes())
                    self.assertEqual(hashes, {f: sha256(f.read_bytes()).digest() for f in hashes})
                    self.assertEqual(p, relatorio.carregar(origem, exigir_par=True))

    def test_pdf_paridade_saneamento_e_paginas(self):
        try:
            import pymupdf
            import formatar_pdf
        except ModuleNotFoundError as exc:
            self.skipTest(str(exc))
        import html
        for dados in (vazio(), exemplo(), extensa(), cobertura_piloto()):
            dados["parecer"]["resumo"] += " teste@example.invalid 123.456.789-01 senha=Sintetica"
            dados["parecer"]["riscos"] += " <script>exemplo()</script>"
            arquivos = relatorio.emitir(dados, self.pasta, ("pdf", "html"))
            p = relatorio.carregar(arquivos["json"])
            pagina = arquivos["html"].read_text(encoding="utf8")
            self.assertNotIn("<script>exemplo()", pagina)
            with pymupdf.open(arquivos["pdf"]) as doc:
                self.assertEqual(7, len(doc.get_toc()))
                texto = "".join(pag.get_text() for pag in doc)
                self.assertTrue(all(pag.get_pixmap().width > 0 for pag in doc))
                self.assertIn(p["parecer"]["resultado"], texto)
                self.assertIn(p["identidade"]["id"], texto)
                normalizado = " ".join(texto.split())
                if len(dados["escopo"]["cobertura"]) == 12:
                    for trecho in ("Cobertura de 12 dimensões", "execução insuficiente 7", "104 alertas",
                                   "2 alertas", "play · selecionada", "teste · concluída",
                                   "comparação inconclusiva"):
                        self.assertIn(trecho, normalizado)
                for g in p["plano"]:
                    self.assertIn(html.escape(g["markdown"]), pagina)
                    for linha in g["markdown"].splitlines():
                        self.assertIn("".join(linha.split()), "".join(texto.split()))
                for saida in [texto, str(doc.metadata), pagina, arquivos["md"].read_text(encoding="utf8"),
                              arquivos["json"].read_text(encoding="utf8")]:
                    self.assertNotRegex(saida, "example.invalid|123.456.789|Sintetica")
        with patch.object(formatar_pdf, "fontes", side_effect=OSError("sem fonte")):
            with self.assertRaisesRegex(RuntimeError, "Revisão salva"):
                relatorio.emitir(exemplo(), self.pasta, ("pdf",))
