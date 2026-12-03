#!/usr/bin/env python3
"""Sestaví index.html: vloží styly, data (záloha) a textový seznam pro vyhledávače.
Použití:  python3 scripts/build.py
"""
import html, json, re
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
TACTICS = json.loads((ROOT / "data" / "tactics.json").read_text(encoding="utf-8"))["tactics"]
data = json.loads((ROOT / "data" / "cases.json").read_text(encoding="utf-8"))
T = {"video", "audio", "voice", "image", "avatar", "network"}
P = {"attack", "campaign", "suppression", "fraud", "parody"}
A = {"party", "individual", "unknown", "foreign"}
WAR = json.loads((ROOT / "data" / "war.json").read_text(encoding="utf-8"))
ids = set()
for c in data["cases"] + WAR["cases"]:
    war = c["id"].startswith("war-")
    for k in ("id", "date", "country", "type", "purpose", "actor", "certainty", "election", "name", "summary", "sources"):
        assert k in c, f"{c.get('id')}: chybí {k}"
    assert c["type"] in T and c["purpose"] in (P | {"propaganda"} if war else P) and c["actor"] in A and c["certainty"] in {"confirmed", "reported"}, c["id"]
    assert c["id"] not in ids, c["id"]; ids.add(c["id"])
    for k in ("election", "name", "summary"):
        assert c[k].get("cs") and c[k].get("en"), f"{c['id']}: {k} cs/en"
    if c["actor"] == "foreign":
        assert c.get("foreign"), f"{c['id']}: chybí foreign"
    assert isinstance(c.get("featured", False), bool), f"{c['id']}: featured musí být true/false"
    for cc in filter(None, (c["country"], c.get("foreign"))):
        if not (ROOT / "flags" / f"{cc}.svg").is_file():
            print(f"Upozornění: chybí vlajka flags/{cc}.svg (použije se záloha z flagcdn.com)")
    for tg in c.get("tags", []):
        assert tg in TACTICS, f"{c['id']}: neznámá taktika {tg} (doplňte ji do data/tactics.json)"
    for m in c.get("media", []):
        assert re.fullmatch(r"media/[\w.-]+", m.get("src", "")), f"{c['id']}: media.src musí být media/<soubor>"
        assert (ROOT / m["src"]).is_file(), f"{c['id']}: chybí soubor {m['src']}"
        assert m.get("credit"), f"{c['id']}: media bez zdroje (credit)"
        assert m.get("kind", "manipulated") in ("manipulated", "illustration"), f"{c['id']}: media.kind"
        if "caption" in m:
            assert m["caption"].get("cs") and m["caption"].get("en"), f"{c['id']}: media.caption cs/en"

e = html.escape
noscript = "<h1>AI a demokracie</h1><ul>" + "".join(
    f"<li><b>{e(c['name']['cs'])}</b> ({c['date']}, {e(c['election']['cs'])}): {e(c['summary']['cs'])}</li>"
    for c in sorted(data["cases"], key=lambda c: c["date"], reverse=True)) + "</ul>"
page = (ROOT / "src" / "template.html").read_text(encoding="utf-8")
rep = {
    "/*__CSS__*/": (ROOT / "src" / "base.css").read_text(encoding="utf-8"),
    "/*__ISO__*/": (ROOT / "src" / "iso.js").read_text(encoding="utf-8"),
    "/*__CASES__*/": json.dumps(data, ensure_ascii=False, separators=(",", ":")).replace("</", "<\\/"),
    "/*__WAR__*/": json.dumps(WAR, ensure_ascii=False, separators=(",", ":")).replace("</", "<\\/"),
    "/*__TACTICS__*/": json.dumps(TACTICS, ensure_ascii=False, separators=(",", ":")).replace("</", "<\\/"),
    "/*__NOSCRIPT__*/": noscript,
}
for k, v in rep.items():
    assert k in page, k
    page = page.replace(k, v)
(ROOT / "index.html").write_text(page, encoding="utf-8")
print(f"index.html: {len(data['cases'])} případů (+ {len(WAR['cases'])} ve válečné vrstvě), data k {data['updated']}")
