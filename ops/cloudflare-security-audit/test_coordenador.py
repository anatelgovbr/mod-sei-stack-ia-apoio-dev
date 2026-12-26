"""Provas de integridade, privacidade e controle de cobertura, sem delegação."""
import hashlib
import json
import shutil
import tempfile
import unittest
from pathlib import Path

from coordenador import ARQUIVOS, IDENTIDADE, conferir_plano, conferir_rodada
from verificar import ORIGEM, RAIZ, SHA, verificar


class TestCoordenador(unittest.TestCase):
    def test_integridade_e_substituicao_isolada(self):
        self.assertEqual(77, verificar())
        with tempfile.TemporaryDirectory() as d:
            pasta = Path(d) / "cloudflare"
            local = Path(d) / "adaptador"
            local.write_bytes(b"original")
            shutil.copytree(ORIGEM, pasta)
            caminho = pasta / "upstream/LICENSE"
            caminho.write_bytes(caminho.read_bytes() + b"\r\n")
            with self.assertRaises(ValueError):
                verificar(pasta)
            shutil.copytree(ORIGEM, pasta, dirs_exist_ok=True)
            self.assertEqual(77, verificar(pasta))
            self.assertEqual(b"original", local.read_bytes())
            manifesto = pasta / "manifesto.json"
            original = manifesto.read_bytes()
            alterado = json.loads(original)
            alterado["arquivos"]["LICENSE"]["mode"] = "100755"
            manifesto.write_text(json.dumps(alterado), encoding="utf-8")
            with self.assertRaises(ValueError):
                verificar(pasta)
            manifesto.write_bytes(original)
            (pasta / "upstream/extra").touch()
            with self.assertRaises(ValueError):
                verificar(pasta)

    def test_entrada_local_unica(self):
        skills = RAIZ / ".agents/skills"
        entradas = [p for p in skills.rglob("SKILL.md")
                    if p.parent.name in ("cloudflare-security-audit", "security-audit")]
        self.assertEqual([skills / "cloudflare-security-audit/SKILL.md"], entradas)

    def test_sem_consentimento_ou_verificador(self):
        for modo in ARQUIVOS:
            self.assertIn("consentimento", conferir_plano(modo, {}))
            self.assertIn("isolamento", conferir_plano(modo, {}))
        self.assertIn("reserva_critica", conferir_plano("seis-fases", {}))
        self.assertIn("verificacao_independente", conferir_plano("unidades", {}))

    def test_recibo_nao_substitui_evidencias(self):
        identidade = {k: "teste" for k in IDENTIDADE}
        identidade.update(origem=SHA, arquivos={"a": "teste"})
        recibo = dict(identidade=identidade, modo="unidades", unidades=["u1"], respostas=["u1"],
                      provas=dict.fromkeys(conferir_plano("unidades", {}), True),
                      status="complete", pendencias=[], subconjunto=True, hashes={}, consolidacao=True)
        with tempfile.TemporaryDirectory() as d:
            for arquivo in ARQUIVOS["unidades"]:
                p = Path(d) / arquivo
                p.parent.mkdir(exist_ok=True)
                p.write_text(json.dumps({"findings": [], "runs": [{}]}), encoding="utf-8")
                recibo["hashes"][arquivo] = hashlib.sha256(p.read_bytes()).hexdigest()
            self.assertEqual("parcial", conferir_rodada(d, "unidades", identidade, recibo))
            for mudanca in (dict(respostas=[]), dict(status="incomplete"), dict(consolidacao=False),
                            dict(unidades=[]), dict(pendencias=["verificador"]),
                            dict(identidade=dict(identidade, modelo="outro"))):
                with self.subTest(mudanca=mudanca), self.assertRaises(ValueError):
                    conferir_rodada(d, "unidades", identidade, dict(recibo, **mudanca))
            (Path(d) / "final.json").write_bytes(b"{}")
            with self.assertRaises(ValueError):
                conferir_rodada(d, "unidades", identidade, recibo)
