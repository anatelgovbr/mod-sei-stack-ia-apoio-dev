"use strict";
const one = s => document.querySelector(s);
const all = s => Array.from(document.querySelectorAll(s));
const clone = s => one(s).content.firstElementChild.cloneNode(true);
const text = e => e.textContent.trim();
const norm = s => s.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
const html = document.documentElement;
const chapters = all("h2"), links = all("nav a");
const dialog = one("dialog"), input = one(".query input"), list = one(".list");
const [area, level] = all(".filters select");
let active = 0, tab = "0", timer;

function notify(message) {
  one(".notice").textContent = message;
  clearTimeout(timer);
  timer = setTimeout(() => one(".notice").textContent = "", 2300);
}

// Persistir somente preferências e âncoras desta revisão.
const key = "sei-leitor-" + one("main").dataset.revisao;
let saved = new Set(), zoom = 0;
try {
  const prefs = JSON.parse(localStorage.getItem(key));
  if (prefs) {
    saved = new Set(prefs.saved);
    zoom = prefs.zoom;
    html.classList.toggle("dark", prefs.dark);
  }
} catch {}
function preferences() {
  html.style.setProperty("--reading", (18 + zoom * 2) + "px");
  const dark = html.classList.contains("dark");
  one("#tema").title = dark ? "Usar tema claro" : "Usar tema escuro";
  one("#shortcuts b").textContent = saved.size;
  try {
    localStorage.setItem(key, JSON.stringify({saved: [...saved], zoom, dark}));
  } catch {}
}
preferences();
one("#tema").onclick = () => { html.classList.toggle("dark"); preferences(); };
all("[data-zoom]").forEach(b => b.onclick = () => {
  zoom = Math.max(-1, Math.min(3, zoom + Number(b.dataset.zoom)));
  preferences();
});
all("[data-print]").forEach(b => b.onclick = () => window.print());
function details(open) {
  one("#info").classList.toggle("full", open);
  one("#details button").setAttribute("aria-expanded", open);
  one("#details span").textContent = open ? "Ocultar detalhes" : "Detalhes da execução";
}
one("#details button").onclick = () => details(!one("#info").classList.contains("full"));

function menu(open) {
  one("#rail").classList.toggle("on", open);
  one("#menu").setAttribute("aria-expanded", open);
  one(".shade").hidden = !open;
  if (open) links[active].focus();
}
one("#menu").onclick = () => menu(one(".shade").hidden);
one(".shade").onclick = () => menu(false);
one("#rail").onclick = e => { if (e.target.closest("a")) menu(false); };
one("#lateral").onclick = () => {
  one("#lateral").setAttribute("aria-expanded", !document.body.classList.toggle("wide"));
};
function track() {
  active = Math.max(0, chapters.findLastIndex(h => h.getBoundingClientRect().top < 145));
  links.forEach((a, i) => {
    if (i === active) a.setAttribute("aria-current", "location");
    else a.removeAttribute("aria-current");
  });
  const progress = Math.round(scrollY * 100 / Math.max(1, html.scrollHeight - innerHeight)) + "%";
  one("#progress b").textContent = progress;
  one(".meter i").style.width = progress;
  one(".float").hidden = scrollY < 320;
  one(".float span").textContent = (active + 1) + " / " + chapters.length;
  one("#anterior").hidden = active === 0;
  one("#proximo").hidden = active === chapters.length - 1;
}
function jump(el) {
  dialog.close();
  if (el.matches("header")) details(true);
  location.hash = el.id;
  el.tabIndex = -1;
  el.focus({preventScroll: true});
  el.scrollIntoView();
  if (!matchMedia("(prefers-reduced-motion: reduce)").matches)
    el.animate([{backgroundColor: "#ffc31e66"}, {backgroundColor: "transparent"}], 1200);
}
one("#anterior").onclick = () => jump(chapters[active - 1]);
one("#proximo").onclick = () => jump(chapters[active + 1]);
one("#topo").onclick = () => scrollTo(0, 0);

// Os filtros usam valores literais do quadro de achados, inclusive as ressalvas.
const facets = new Map();
for (const cell of all('td[data-campo="ID"]')) {
  const target = document.getElementById("achado-" + text(cell).slice(1));
  if (!target) continue;
  const row = cell.closest("tr");
  const dimension = text(cell.closest("article").querySelector("h3"));
  const severity = text(row.querySelector('[data-campo="Severidade"]'));
  facets.set(target, {dimension, severity, row});
  const link = document.createElement("a");
  link.href = "#" + target.id;
  link.append(cell.firstElementChild);
  cell.append(link);
}
for (const value of new Set([...facets.values()].map(f => f.dimension))) area.add(new Option(value));
for (const value of new Set([...facets.values()].map(f => f.severity))) level.add(new Option(value));

const index = all("header,h2,h3,h4,section p,tbody tr").map((el, i) => {
  if (!el.id) el.id = "trecho-" + i;
  const section = text(el.closest("section")?.querySelector("h2") || one("h1"));
  const article = el.closest("article"), facet = facets.get(el);
  let title = article ? text(article.firstElementChild) : section;
  let body = el.matches("tr") ? Array.from(el.cells, text).join(" · ") : text(el);
  const issue = el.id.startsWith("issue-");
  if (issue) {
    body = text(article.querySelector("pre"));
    const heading = body.match(/^# (.+)$/m);
    if (heading) title = title.split(" · ")[0] + " · " + heading[1];
  } else if (el.matches("tr")) title = facet ? body.slice(0, 94) : title + " · " + text(el.cells[0]);
  const words = facet ? norm([facet.dimension, text(facet.row), text(article || el)].join(" ")) : "";
  return {el, title, body, section, facet, issue, words, key: norm(body), name: norm(title)};
});
for (const el of all("h2,h3,h4")) {
  const button = clone("#marcador");
  function update() {
    const marked = saved.has(el.id);
    button.title = marked ? "Remover marcador" : "Marcar para ler depois";
    button.setAttribute("aria-label", button.title + " · " + text(el).slice(0, 70));
    button.setAttribute("aria-pressed", marked);
  }
  button.onclick = () => {
    if (!saved.delete(el.id)) saved.add(el.id);
    preferences();
    update();
    notify(saved.has(el.id) ? "Salvo em Marcadores" : "Marcador removido");
  };
  el.after(button);
  update();
}

function search() {
  const term = norm(input.value.trim());
  const results = index.filter(x => {
    if (tab === "1") return x.facet && (!area.value || area.value === x.facet.dimension)
      && (!level.value || level.value === x.facet.severity) && x.words.includes(term);
    if (tab === "2" && !x.issue || tab === "3" && !saved.has(x.el.id)) return false;
    if (!term) return tab !== "0" || x.el.matches("h2");
    return x.key.includes(term) || (x.issue && x.name.includes(term));
  });
  if (term) results.sort((a,b) => Number(b.name.startsWith(term)) - Number(a.name.startsWith(term)));
  one(".filters b").textContent = results.length;
  list.replaceChildren();
  list.scrollTop = 0;
  if (!results.length) {
    const p = document.createElement("p");
    p.textContent = tab === "3" && !saved.size ? "Use o ícone de marcador ao lado de um título para salvá-lo aqui." : "Nenhum resultado. Tente outro termo.";
    list.append(p);
  }
  for (const x of results) {
    const b = clone("#item");
    b.querySelector("small").textContent = x.facet ? x.facet.dimension + " · " + x.facet.severity : x.section;
    b.querySelector("b").textContent = x.title;
    if (term && x.body !== x.title) {
      const start = Math.max(0, x.key.indexOf(term) - 45);
      b.querySelector("span").textContent = x.body.slice(start, start + 165);
    }
    b.onclick = () => jump(x.el);
    list.append(b);
  }
}
function find(next) {
  if (!dialog.open) {
    menu(false);
    input.value = area.value = level.value = "";
    dialog.showModal();
  }
  tab = next;
  all(".tabs button").forEach(b => b.setAttribute("aria-pressed", b.dataset.tab === tab));
  one(".filters").hidden = tab !== "1";
  input.focus();
  search();
}
all("[data-tab]").forEach(b => b.onclick = () => find(b.dataset.tab));
input.oninput = area.onchange = level.onchange = search;
one(".query button").onclick = () => dialog.close();
dialog.onclick = e => { if (e.target === dialog) dialog.close(); };
input.onkeydown = e => {
  if (e.key === "Enter") one(".list button")?.click();
  if (e.key === "ArrowDown") { e.preventDefault(); one(".list button")?.focus(); }
};
list.onkeydown = e => {
  if (!["ArrowDown", "ArrowUp"].includes(e.key)) return;
  e.preventDefault();
  const next = e.key === "ArrowDown" ? e.target.nextElementSibling : e.target.previousElementSibling;
  (next || input).focus();
};
document.addEventListener("keydown", e => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") { e.preventDefault(); find("0"); }
  if (e.key === "Escape" && !one(".shade").hidden) { menu(false); one("#menu").focus(); }
});
for (const b of all("article>button:not(.save)")) {
  b.hidden = false;
  b.onclick = async () => {
    const block = b.nextElementSibling;
    try {
      await navigator.clipboard.writeText(block.textContent);
      notify("Markdown copiado");
    } catch {
      const range = document.createRange();
      range.selectNodeContents(block);
      getSelection().removeAllRanges();
      getSelection().addRange(range);
      notify("Texto selecionado. Use Ctrl+C ou Cmd+C");
    }
  };
}
html.classList.add("js");
addEventListener("scroll", track, {passive: true});
addEventListener("resize", track);
track();
