#!/usr/bin/env python3
"""Vloží nebo nahradí případy v data/cases.json a zachová ruční formátování (jeden případ = 5 řádků).

Použití: python3 scripts/upsert_cases.py nove_pripady.json
Soubor obsahuje seznam případů (stejná pole jako v cases.json). Existující id se nahradí,
nová se vloží podle data. Potom spusťte scripts/build.py.
"""
import json, re, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CASES = ROOT / "data" / "cases.json"
HEAD = ("id", "featured", "date", "country", "lat", "lng", "type", "purpose", "actor", "foreign", "certainty")
j = lambda v: json.dumps(v, ensure_ascii=False, separators=(",", ":"))


def row(c):
    head = {k: c[k] for k in HEAD if k in c}
    out = "    " + j(head)[:-1]
    for k in ("election", "name", "summary", "media", "sources"):
        if k in c:
            out += f',\n     "{k}":' + j(c[k])
    extra = {k: v for k, v in c.items() if k not in HEAD and k not in ("election", "name", "summary", "media", "sources")}
    for k, v in extra.items():
        out += f',\n     "{k}":' + j(v)
    return out + "}"


def find(text, cid):
    m = re.search(r'\{\s*"id"\s*:\s*"' + re.escape(cid) + '"', text)
    if not m:
        return None
    _, end = json.JSONDecoder().raw_decode(text, m.start())
    return m.start(), end


def main():
    new = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
    text = CASES.read_text(encoding="utf-8")
    for c in new:
        pos = find(text, c["id"])
        if pos:
            s, e = pos
            text = text[:s] + row(c).lstrip() + text[e:]
            print("nahrazeno", c["id"])
            continue
        cases = json.loads(text)["cases"]
        later = sorted((x for x in cases if x["date"] > c["date"]), key=lambda x: x["date"])
        if later:
            s, _ = find(text, later[0]["id"])
            line = text.rfind("\n", 0, s) + 1
            text = text[:line] + row(c) + ",\n" + text[line:]
        else:
            end = text.rstrip().rfind("]")
            text = text[:end].rstrip() + ",\n" + row(c) + "\n  " + text[end:]
        print("přidáno", c["id"])
    json.loads(text)
    CASES.write_text(text, encoding="utf-8")


if __name__ == "__main__":
    main()
