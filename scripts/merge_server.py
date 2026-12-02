#!/usr/bin/env python3
"""Před nasazením převezme případy, které redaktor schválil v administraci přímo na serveru.

Administrace zapisuje nové případy do data/cases.json na serveru. Aby je nasazení z GitHubu
nepřepsalo, stáhne workflow serverovou verzi a tento skript doplní do repozitáře všechny
případy, jejichž id v repozitáři ještě není. Případy z repozitáře mají přednost (úpravy z GitHubu vyhrávají).

Použití:  python3 scripts/merge_server.py /cesta/k/serverovemu/cases.json
Výstup: počet převzatých případů (0 = beze změny).
"""
import json, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CASES = ROOT / "data" / "cases.json"


def main():
    try:
        server = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
        server_cases = server["cases"]
    except Exception as e:  # soubor na serveru chybí nebo je poškozený – nic nepřebíráme
        print(f"Serverová data nejsou k dispozici ({e}); pokračuji s daty z repozitáře", file=sys.stderr)
        print(0)
        return
    text = CASES.read_text(encoding="utf-8")
    data = json.loads(text)
    have = {c["id"] for c in data["cases"]}
    new = [c for c in server_cases if c.get("id") and c["id"] not in have]
    if not new:
        print(0)
        return
    j = lambda v: json.dumps(v, ensure_ascii=False, separators=(",", ":"))
    rows = "".join(",\n    " + j(c) for c in new)
    end = text.rstrip().rfind("]")  # konec pole "cases"
    head = text[:end].rstrip()
    text = head + rows + "\n  " + text[end:]
    if server.get("updated", "") > json.loads(text).get("updated", ""):
        text = text.replace(f'"updated": "{json.loads(text)["updated"]}"', f'"updated": "{server["updated"]}"', 1)
    json.loads(text)
    CASES.write_text(text, encoding="utf-8")
    print(len(new))


if __name__ == "__main__":
    main()
