import argparse
import base64
import hashlib
import html
import io
import json
import sys
import tempfile
from pathlib import Path

import webvtt
from bs4 import BeautifulSoup
from pypdf import PdfReader


ROOT = Path(__file__).resolve().parent
DEFAULT_EXPORT = ROOT / "ai-foundations-export.json"


def decode_source(source):
    encoded = source.get("data_b64")
    if not isinstance(encoded, str) or not encoded:
        raise ValueError(f"Source {source.get('role', '<unknown>')} has no base64 content.")
    try:
        return base64.b64decode(encoded, validate=True)
    except ValueError as exc:
        raise ValueError(
            f"Source {source.get('role', '<unknown>')} contains invalid base64."
        ) from exc


def clean_text(text):
    return "\n".join(line.strip() for line in text.splitlines() if line.strip())


def extract_subtitles(source, raw):
    text = raw.decode("utf-8-sig").strip()

    if source.get("module_type") == "page" and source.get("content_format") == 1:
        soup = BeautifulSoup(text, "html.parser")
        for tag in soup(["script", "style"]):
            tag.decompose()
        for tag in soup.find_all("br"):
            tag.replace_with("\n")
        for tag in soup.find_all(["p", "div", "li"]):
            tag.append("\n")
        text = soup.get_text()

    text = html.unescape(text).strip()
    lines = text.splitlines()
    if lines and lines[0].strip().lstrip("\ufeff") == "WEBVTT":
        cues = list(webvtt.from_buffer(io.StringIO(text)))
        if not cues:
            raise ValueError("The subtitles source contains no WebVTT cues.")
        for number, cue in enumerate(cues, start=1):
            cue_text = clean_text(cue.text)
            if cue_text:
                yield {
                    "cue": number,
                    "start": cue.start,
                    "end": cue.end,
                    "text": cue_text,
                }
        return

    plain_text = clean_text(text)
    if plain_text:
        yield {"text": plain_text}


def extract_passages(source, raw):
    if source.get("role") == "pdf":
        if source.get("module_type") != "resource":
            raise ValueError("PDF source must be a Moodle File resource.")
        if not raw.startswith(b"%PDF-"):
            raise ValueError("The exported PDF payload does not have a PDF signature.")

        reader = PdfReader(io.BytesIO(raw))
        if reader.is_encrypted:
            raise ValueError(f"PDF {source.get('filename', '')} is encrypted.")
        for number, page in enumerate(reader.pages, start=1):
            text = clean_text(page.extract_text() or "")
            if text:
                yield {"page": number, "text": text}
        return

    if source.get("role") == "subtitles":
        if source.get("module_type") not in {"page", "resource"}:
            raise ValueError("Subtitles source must be a Moodle Page or File resource.")
        yield from extract_subtitles(source, raw)
        return

    raise ValueError(f"Unsupported source role: {source.get('role')!r}.")


def build_chunks(sources):
    if not isinstance(sources, list) or not sources:
        raise ValueError("The export file must contain a non-empty JSON array.")

    chunks = []
    for source in sources:
        if not isinstance(source, dict):
            raise ValueError("Each exported source must be a JSON object.")

        raw = decode_source(source)
        source_hash = hashlib.sha256(raw).hexdigest()
        for passage in extract_passages(source, raw):
            text = passage.pop("text")
            identity = "|".join(
                [
                    str(source.get("role", "")),
                    str(source.get("course_id", "")),
                    str(source.get("cmid", "")),
                    str(passage),
                    text,
                ]
            )
            chunks.append(
                {
                    "chunk_id": hashlib.sha256(identity.encode("utf-8")).hexdigest(),
                    "course_id": source.get("course_id"),
                    "course_name": source.get("course_name"),
                    "cmid": source.get("cmid"),
                    "activity_name": source.get("activity_name"),
                    "module_type": source.get("module_type"),
                    "role": source.get("role"),
                    "filename": source.get("filename"),
                    "source_hash": source_hash,
                    **passage,
                    "text": text,
                }
            )

    if not chunks:
        raise ValueError("No readable passages were extracted from the export.")
    return chunks


def main():
    parser = argparse.ArgumentParser(
        description="Extract page and subtitle chunks from a Moodle exporter JSON file."
    )
    parser.add_argument(
        "export_file",
        nargs="?",
        type=Path,
        default=DEFAULT_EXPORT,
        help=f"Exporter JSON path (default: {DEFAULT_EXPORT})",
    )
    args = parser.parse_args()

    if not args.export_file.is_file():
        parser.error(f"Export file not found: {args.export_file}")

    sources = json.loads(args.export_file.read_text(encoding="utf-8"))
    chunks = build_chunks(sources)

    output_dir = Path(tempfile.mkdtemp(prefix="moodle-rag-chunks-"))
    output_file = output_dir / "chunks.jsonl"
    with output_file.open("x", encoding="utf-8", newline="\n") as stream:
        for chunk in chunks:
            stream.write(json.dumps(chunk, ensure_ascii=False) + "\n")

    print(output_dir)
    print(f"Wrote {len(chunks)} chunks to {output_file}", file=sys.stderr)


if __name__ == "__main__":
    main()
