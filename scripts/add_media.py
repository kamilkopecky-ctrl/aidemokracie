#!/usr/bin/env python3
"""Přidá k případu obrázek (screenshot deepfaku, fact-checku apod.).

Obrázek zmenší (max. 1400 px), odstraní metadata, převede na WebP, vloží štítek
„AI · MANIPULACE“ a zapíše položku do pole "media" v data/cases.json.

Použití:
  python3 scripts/add_media.py obrazek.png --case sk-2023-audio --credit "AFP Fact Check" \
      --cs "Snímek z šířeného videa" --en "Still from the circulated video" [--label "AI · DEEPFAKE"]
Potom:  python3 scripts/build.py
"""
import argparse, json, re
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageOps

ROOT = Path(__file__).resolve().parent.parent
CASES = ROOT / "data" / "cases.json"
FONTS = ["/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf", "/usr/share/fonts/opentype/inter/Inter-Bold.otf",
         "DejaVuSans-Bold.ttf", "Arial Bold.ttf"]


def font(size):
    for f in FONTS:
        try:
            return ImageFont.truetype(f, size)
        except OSError:
            pass
    return ImageFont.load_default()


def process(src: Path, dst: Path, label: str, max_w=1400):
    im = ImageOps.exif_transpose(Image.open(src)).convert("RGB")  # nová kopie pixelů = bez metadat
    if im.width > max_w:
        im = im.resize((max_w, round(im.height * max_w / im.width)), Image.LANCZOS)
    if label:
        d = ImageDraw.Draw(im)
        f = font(max(14, im.width // 45))
        x0, y0, x1, y1 = d.textbbox((0, 0), label, font=f)
        pad = max(6, im.width // 120)
        d.rectangle([0, 0, x1 - x0 + 2 * pad, y1 - y0 + 2 * pad], fill=(192, 38, 211))
        d.text((pad - x0, pad - y0), label, font=f, fill="white")
    im.save(dst, "WEBP", quality=80, method=6)


def insert_media(text: str, case_id: str, item: dict) -> str:
    """Vloží položku do pole media u případu a zachová ruční formátování cases.json."""
    m = re.search(r'\{\s*"id"\s*:\s*"' + re.escape(case_id) + '"', text)
    if not m:
        raise SystemExit(f"Případ {case_id} v data/cases.json není")
    start = m.start()
    case, end = json.JSONDecoder().raw_decode(text, start)
    block = text[start:end]
    j = lambda v: json.dumps(v, ensure_ascii=False, separators=(",", ":"))
    if "media" in case:
        mm = re.search(r'"media"\s*:\s*', block)
        arr, aend = json.JSONDecoder().raw_decode(block, mm.end())
        block = block[:mm.start()] + '"media":' + j(arr + [item]) + block[aend:]
    else:
        sm = re.search(r'"sources"\s*:', block)
        block = block[:sm.start()] + '"media":' + j([item]) + ',\n     ' + block[sm.start():]
    return text[:start] + block + text[end:]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("image", type=Path, nargs="?", help="obrázek (u --reuse se nezadává)")
    ap.add_argument("--case", required=True)
    ap.add_argument("--credit", required=True, help="odkud obrázek pochází, např. „AFP Fact Check“")
    ap.add_argument("--cs", help="popisek česky")
    ap.add_argument("--en", help="popisek anglicky")
    ap.add_argument("--kind", choices=["manipulated", "illustration"], default="manipulated",
                    help="manipulated = ukázka podvrhu (štítek AI), illustration = skutečná ilustrační fotografie (bez štítku)")
    ap.add_argument("--label", default=None, help="štítek v rohu ('' = bez štítku)")
    ap.add_argument("--reuse", help="místo zpracování použít existující soubor media/…webp")
    a = ap.parse_args()
    if a.label is None:
        a.label = "" if a.kind == "illustration" else "AI · MANIPULACE / MANIPULATED"
    if bool(a.cs) != bool(a.en):
        raise SystemExit("Popisek zadejte česky i anglicky (--cs i --en), nebo vůbec")

    text = CASES.read_text(encoding="utf-8")
    data = json.loads(text)
    case = next((c for c in data["cases"] if c["id"] == a.case), None)
    if not case:
        raise SystemExit(f"Případ {a.case} neexistuje")
    (ROOT / "media").mkdir(exist_ok=True)
    if a.reuse:
        name = Path(a.reuse).name
        if not (ROOT / "media" / name).is_file():
            raise SystemExit(f"media/{name} neexistuje")
    else:
        n = len(case.get("media", [])) + 1
        name = f"{a.case}-{n}.webp"
        while (ROOT / "media" / name).exists():
            n += 1; name = f"{a.case}-{n}.webp"
        process(a.image, ROOT / "media" / name, a.label)

    item = {"src": f"media/{name}", "credit": a.credit}
    if a.kind == "illustration":
        item["kind"] = "illustration"
    if a.cs:
        item["caption"] = {"cs": a.cs, "en": a.en}
    new = insert_media(text, a.case, item)
    json.loads(new)  # kontrola
    CASES.write_text(new, encoding="utf-8")
    kb = (ROOT / "media" / name).stat().st_size // 1024
    print(f"media/{name} ({kb} kB) → {a.case}")


if __name__ == "__main__":
    main()
