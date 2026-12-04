from pathlib import Path
import re
import textwrap

ROOT = Path(__file__).parent
HANDOUT_SOURCES = [ROOT / "lesson.md", ROOT / "activities.md"]
RAG_SOURCE = ROOT / "rag_lab_reference.md"
PAGE_HEIGHT = 792
LEFT = 48
TOP = 744
BOTTOM = 48


def clean(text):
    text = text.replace("**", "").replace("`", "")
    text = text.replace("—", "-").replace("–", "-").replace("’", "'")
    text = text.replace("“", '"').replace("”", '"').replace("‘", "'")
    return text.encode("cp1252", "replace").decode("cp1252")


def wrap(text, width):
    return textwrap.wrap(
        clean(text),
        width=width,
        break_long_words=True,
        break_on_hyphens=False,
    ) or [""]


def markdown_blocks(sources):
    blocks = []
    for source_index, source in enumerate(sources):
        in_front_matter = False
        front_matter_seen = False
        paragraph = []

        def flush_paragraph():
            if paragraph:
                blocks.append(("body", " ".join(paragraph)))
                paragraph.clear()

        for raw in source.read_text(encoding="utf-8-sig").splitlines():
            line = raw.strip()
            if line == "---" and not front_matter_seen:
                in_front_matter = True
                front_matter_seen = True
                continue
            if line == "---" and in_front_matter:
                in_front_matter = False
                continue
            if in_front_matter:
                continue
            if not line:
                flush_paragraph()
                continue
            if line.startswith("#"):
                flush_paragraph()
                level = len(line) - len(line.lstrip("#"))
                text = line[level:].strip()
                kind = "title" if level == 1 and source_index == 0 else "heading"
                blocks.append((kind, text))
                continue
            paragraph.append(line)
        flush_paragraph()
    return blocks


def layout_pages(blocks, title=None, subtitle=None):
    pages = [[]]
    y = TOP

    def new_page():
        nonlocal y
        pages.append([])
        y = TOP

    def add_line(font, size, leading, text):
        nonlocal y
        if y < BOTTOM + leading:
            new_page()
        pages[-1].append((font, size, LEFT, y, text))
        y -= leading

    if title:
        add_line("F2", 18, 24, title)
    if subtitle:
        add_line("F1", 10, 20, subtitle)
        y -= 4

    for index, (kind, text) in enumerate(blocks):
        if kind in ("title", "heading"):
            font, size, leading, before, after = (
                ("F2", 14, 18, 7, 3) if kind == "title"
                else ("F2", 11, 15, 5, 2)
            )
            wrapped = wrap(text, 76 if size == 14 else 96)
            next_line_height = 13 if index + 1 < len(blocks) else 0
            needed = before + len(wrapped) * leading + after + next_line_height
            if y - needed < BOTTOM:
                new_page()
            y -= before
            for line in wrapped:
                add_line(font, size, leading, line)
            y -= after
            continue

        for line in wrap(text, 96):
            add_line("F1", 9, 12, line)
        y -= 4

    return [page for page in pages if page]


def pdf_escape(text):
    return text.replace("\\", "\\\\").replace("(", "\\(").replace(")", "\\)")


def write_pdf(path, pages):
    objects = {
        1: b"<< /Type /Catalog /Pages 2 0 R >>",
        3: b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
        4: b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>",
    }
    page_ids = [5 + index * 2 for index in range(len(pages))]
    kids = " ".join(f"{page_id} 0 R" for page_id in page_ids)
    objects[2] = f"<< /Type /Pages /Kids [{kids}] /Count {len(pages)} >>".encode()

    for index, page in enumerate(pages):
        page_id = page_ids[index]
        content_id = page_id + 1
        commands = []
        for font, size, x, y, text in page:
            commands.append(
                f"BT /{font} {size} Tf 1 0 0 1 {x} {y} Tm "
                f"({pdf_escape(text)}) Tj ET"
            )
        data = "\n".join(commands).encode("cp1252", "replace")
        objects[page_id] = (
            f"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 {PAGE_HEIGHT}] "
            f"/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> "
            f"/Contents {content_id} 0 R >>"
        ).encode()
        objects[content_id] = (
            f"<< /Length {len(data)} >>\nstream\n".encode()
            + data
            + b"\nendstream"
        )

    output = bytearray(b"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n")
    offsets = [0] * (max(objects) + 1)
    for number in range(1, max(objects) + 1):
        offsets[number] = len(output)
        output.extend(f"{number} 0 obj\n".encode() + objects[number] + b"\nendobj\n")

    xref_offset = len(output)
    output.extend(f"xref\n0 {len(offsets)}\n0000000000 65535 f \n".encode())
    for offset in offsets[1:]:
        output.extend(f"{offset:010d} 00000 n \n".encode())
    output.extend(
        f"trailer\n<< /Size {len(offsets)} /Root 1 0 R >>\n"
        f"startxref\n{xref_offset}\n%%EOF\n".encode()
    )
    path.write_bytes(output)
    return len(output)


def main():
    handout_blocks = markdown_blocks(HANDOUT_SOURCES)
    handout = ROOT / "handout.pdf"
    handout_size = write_pdf(
        handout,
        layout_pages(
            handout_blocks,
            title="AI FOUNDATIONS",
            subtitle="Learner handout | Module 1 | Version 1.0",
        ),
    )

    rag_blocks = markdown_blocks([RAG_SOURCE])
    rag_title = rag_blocks.pop(0)[1]
    rag_reference = ROOT / "rag_lab_reference.pdf"
    rag_size = write_pdf(
        rag_reference,
        layout_pages(rag_blocks, title=rag_title, subtitle="AI Foundations | RAG retrieval test"),
    )

    print(f"Wrote {handout.name}: {handout_size} bytes")
    print(f"Wrote {rag_reference.name}: {rag_size} bytes")


if __name__ == "__main__":
    main()
