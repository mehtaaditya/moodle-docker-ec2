from pathlib import Path
import re

ROOT = Path(__file__).parent
SOURCES = [ROOT / "lesson.md", ROOT / "activities.md"]
OUT = ROOT / "handout.pdf"

def wrap_line(text, limit=92):
    words = text.split()
    lines, line = [], ""
    for word in words:
        candidate = word if not line else line + " " + word
        if len(candidate) > limit and line:
            lines.append(line)
            line = word
        else:
            line = candidate
    if line:
        lines.append(line)
    return lines or [""]

def clean(text):
    text = text.replace("**", "").replace("`", "")
    text = text.replace("—", "-").replace("–", "-").replace("’", "'").replace("“", '"').replace("”", '"')
    return text.encode("cp1252", "replace").decode("cp1252")

def collect():
    result = ["AI FOUNDATIONS", "Learner handout | Module 1 | Version 1.0", ""]
    for source in SOURCES:
        for raw in source.read_text(encoding="utf-8-sig").splitlines():
            line = raw.strip()
            if not line or line == "---" or re.match(r"^(content_id|course|module|version|language|content_type|chunking):", line):
                continue
            if line.startswith("#"):
                result += ["", line.lstrip("# ").upper(), ""]
            elif line.startswith("**"):
                result += [line.replace("**", "")]
            elif re.match(r"^[A-D]\. ", line) or re.match(r"^\d+\. ", line):
                result += [line]
            else:
                result += [line]
    return result

def pdf_escape(s):
    return s.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")

def main():
    pages, lines = [], []
    for paragraph in collect():
        lines.extend(wrap_line(clean(paragraph)))
        lines.append("")
    for start in range(0, len(lines), 48):
        pages.append(lines[start:start + 48])
    objects = {}
    page_ids = [4 + i * 2 for i in range(len(pages))]
    objects[1] = b"<< /Type /Catalog /Pages 2 0 R >>"
    kids = " ".join(f"{n} 0 R" for n in page_ids)
    objects[2] = f"<< /Type /Pages /Kids [{kids}] /Count {len(pages)} >>".encode()
    objects[3] = b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>"
    for index, page in enumerate(pages):
        page_id = page_ids[index]
        content_id = page_id + 1
        stream = ["BT", "/F1 10 Tf", "48 750 Td", "14 TL"]
        for line_no, line in enumerate(page):
            if line_no == 0 and index == 0:
                stream.extend(["/F1 18 Tf", f"({pdf_escape(line)}) Tj", "0 -24 Td", "/F1 10 Tf"])
                continue
            if line.isupper() and 0 < len(line) < 90:
                stream.extend(["0 -5 Td", "/F1 12 Tf", f"({pdf_escape(line)}) Tj", "0 -18 Td", "/F1 10 Tf"])
            else:
                stream.extend([f"({pdf_escape(line)}) Tj", "T*"])
        stream.append("ET")
        data = "\n".join(stream).encode("cp1252", "replace")
        objects[page_id] = f"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents {content_id} 0 R >>".encode()
        objects[content_id] = f"<< /Length {len(data)} >>\nstream\n".encode() + data + b"\nendstream"
    output = bytearray(b"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n")
    offsets = [0] * (max(objects) + 1)
    for number in range(1, max(objects) + 1):
        offsets[number] = len(output)
        output.extend(f"{number} 0 obj\n".encode() + objects[number] + b"\nendobj\n")
    xref = len(output)
    output.extend(f"xref\n0 {len(offsets)}\n0000000000 65535 f \n".encode())
    for offset in offsets[1:]:
        output.extend(f"{offset:010d} 00000 n \n".encode())
    output.extend(f"trailer\n<< /Size {len(offsets)} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode())
    OUT.write_bytes(output)
    print(f"Wrote {OUT.name}: {len(pages)} page(s), {OUT.stat().st_size} bytes")

if __name__ == "__main__":
    main()
