import hashlib
import io
import json
import os
import re
import subprocess
import tempfile
import threading
from pathlib import Path
from typing import Literal
from zipfile import BadZipFile

import webvtt
from bs4 import BeautifulSoup
from docx import Document
from faster_whisper import WhisperModel
from pydantic import BaseModel, ConfigDict, Field
from pptx import Presentation
from pypdf import PdfReader


MAX_MEDIA_DURATION_SECONDS = int(os.environ.get("MAX_MEDIA_DURATION_SECONDS", "7200"))
if not 0 < MAX_MEDIA_DURATION_SECONDS <= 7200:
    raise ValueError("MAX_MEDIA_DURATION_SECONDS must be between 1 and 7200.")
WHISPER_MODEL_NAME = os.environ.get("WHISPER_MODEL", "base")
WHISPER_CPU_THREADS = int(os.environ.get("WHISPER_CPU_THREADS", "2"))
if WHISPER_CPU_THREADS < 1:
    raise ValueError("WHISPER_CPU_THREADS must be at least 1.")
MAX_CHUNK_CHARS = 6000
INGEST_LOCK = threading.Lock()
_whisper_model: WhisperModel | None = None
_whisper_lock = threading.Lock()

MODULE_TYPES = Literal[
    "assign",
    "book",
    "choice",
    "feedback",
    "folder",
    "forum",
    "glossary",
    "label",
    "lesson",
    "page",
    "quiz",
    "resource",
    "url",
    "workshop",
]
ROLES = Literal["document", "pdf", "subtitles"]


class FileMetadata(BaseModel):
    model_config = ConfigDict(extra="forbid")

    field: str = Field(pattern=r"^file_[0-9]+$")
    filename: str = Field(min_length=1, max_length=255)
    sha1: str = Field(pattern=r"^[a-f0-9]{40}$")
    mimetype: str = Field(max_length=100)


class TextSection(BaseModel):
    model_config = ConfigDict(extra="forbid")

    name: str = Field(min_length=1, max_length=255)
    content: str = Field(min_length=1, max_length=2_000_000)
    format: int = Field(ge=0, le=5)


class MaterialMetadata(BaseModel):
    model_config = ConfigDict(extra="forbid")

    course_id: int = Field(gt=0)
    course_name: str = Field(min_length=1, max_length=255)
    cmid: int = Field(gt=0)
    activity_name: str = Field(min_length=1, max_length=255)
    module_type: MODULE_TYPES
    role: ROLES
    source_hash: str = Field(pattern=r"^[a-f0-9]{64}$")
    files: list[FileMetadata] = Field(default_factory=list, max_length=100)
    text_sections: list[TextSection] = Field(default_factory=list, max_length=500)


class MaterialIngestionError(ValueError):
    def __init__(self, message: str, *, unsupported: bool = False):
        super().__init__(message)
        self.unsupported = unsupported


def _clean_text(text: str) -> str:
    return "\n".join(line.strip() for line in text.splitlines() if line.strip())


def _split_text(text: str) -> list[str]:
    cleaned = _clean_text(text)
    if len(cleaned) <= MAX_CHUNK_CHARS:
        return [cleaned] if cleaned else []
    chunks = []
    while cleaned:
        end = min(len(cleaned), MAX_CHUNK_CHARS)
        if end < len(cleaned):
            boundary = cleaned.rfind(" ", 0, end)
            if boundary > MAX_CHUNK_CHARS // 2:
                end = boundary
        chunks.append(cleaned[:end].strip())
        cleaned = cleaned[end:].strip()
    return [chunk for chunk in chunks if chunk]


def _html_to_text(source: str) -> str:
    soup = BeautifulSoup(source, "html.parser")
    for tag in soup(["script", "style"]):
        tag.decompose()
    for tag in soup.find_all(["br", "p", "div", "li", "h1", "h2", "h3"]):
        tag.append("\n")
    return html_unescape(soup.get_text())


def html_unescape(text: str) -> str:
    from html import unescape

    return unescape(text)


def _parse_srt(text: str) -> list[dict]:
    blocks = re.split(r"\r?\n\s*\r?\n", text.strip())
    cues = []
    for index, block in enumerate(blocks, start=1):
        lines = [line.strip() for line in block.splitlines() if line.strip()]
        timing_index = next(
            (i for i, line in enumerate(lines) if "-->" in line),
            None,
        )
        if timing_index is None:
            continue
        start, end = [part.strip().replace(",", ".") for part in lines[timing_index].split("-->", 1)]
        cue_text = _clean_text(" ".join(lines[timing_index + 1 :]))
        if cue_text:
            cues.append(
                {
                    "cue": index,
                    "start": start.split()[0],
                    "end": end.split()[0],
                    "text": cue_text,
                    "location_type": "cue",
                }
            )
    return cues


def _subtitle_passages(text: str, extension: str) -> list[dict]:
    if extension == ".srt":
        return _parse_srt(text)
    try:
        cues = list(webvtt.from_buffer(io.StringIO(text)))
    except Exception as error:
        raise MaterialIngestionError(
            "The subtitle file could not be parsed.",
            unsupported=True,
        ) from error
    return [
        {
            "cue": number,
            "start": cue.start,
            "end": cue.end,
            "text": _clean_text(cue.text),
            "location_type": "cue",
        }
        for number, cue in enumerate(cues, start=1)
        if _clean_text(cue.text)
    ]


def _get_whisper_model() -> WhisperModel:
    global _whisper_model
    with _whisper_lock:
        if _whisper_model is None:
            _whisper_model = WhisperModel(
                WHISPER_MODEL_NAME,
                device="cpu",
                compute_type="int8",
                cpu_threads=WHISPER_CPU_THREADS,
            )
        return _whisper_model


def _media_duration(path: Path) -> float:
    try:
        result = subprocess.run(
            [
                "ffprobe",
                "-v",
                "error",
                "-show_entries",
                "format=duration",
                "-of",
                "default=noprint_wrappers=1:nokey=1",
                str(path),
            ],
            check=True,
            capture_output=True,
            text=True,
            timeout=60,
        )
        return float(result.stdout.strip())
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        raise MaterialIngestionError(
            "Media duration could not be determined; confirm the file is a supported audio/video format.",
            unsupported=True,
        ) from error


def _copy_upload_to_path(upload, destination: Path) -> str:
    digest = hashlib.sha1()
    upload.file.seek(0)
    with destination.open("wb") as target:
        while True:
            block = upload.file.read(1024 * 1024)
            if not block:
                break
            digest.update(block)
            target.write(block)
    upload.file.seek(0)
    return digest.hexdigest()


def _file_passages(upload, metadata: FileMetadata, tempdir: Path) -> list[dict]:
    extension = Path(metadata.filename).suffix.lower()
    upload.file.seek(0)
    if extension == ".pdf":
        try:
            reader = PdfReader(upload.file)
        except Exception as error:
            raise MaterialIngestionError("The PDF could not be read.") from error
        if reader.is_encrypted:
            raise MaterialIngestionError("Encrypted PDFs are not supported.", unsupported=True)
        passages = []
        for number, page in enumerate(reader.pages, start=1):
            passages.extend(
                {
                    "text": part,
                    "page": number,
                    "location_type": "page",
                }
                for part in _split_text(page.extract_text() or "")
            )
        return passages

    if extension == ".docx":
        try:
            document = Document(upload.file)
            text = "\n".join(paragraph.text for paragraph in document.paragraphs)
            for table in document.tables:
                text += "\n" + "\n".join(
                    " | ".join(cell.text for cell in row.cells)
                    for row in table.rows
                )
        except (BadZipFile, ValueError, OSError) as error:
            raise MaterialIngestionError("The Word document could not be read.") from error
        return [{"text": part, "location_type": "document"} for part in _split_text(text)]

    if extension == ".pptx":
        try:
            presentation = Presentation(upload.file)
        except (BadZipFile, ValueError, OSError) as error:
            raise MaterialIngestionError("The PowerPoint file could not be read.") from error
        passages = []
        for number, slide in enumerate(presentation.slides, start=1):
            text = "\n".join(
                shape.text for shape in slide.shapes if getattr(shape, "has_text_frame", False)
            )
            passages.extend(
                {
                    "text": part,
                    "page": number,
                    "location_type": "slide",
                }
                for part in _split_text(text)
            )
        return passages

    if extension in {".vtt", ".srt"}:
        try:
            text = upload.file.read().decode("utf-8-sig")
        except UnicodeDecodeError as error:
            raise MaterialIngestionError("The subtitle file must use UTF-8 encoding.") from error
        return _subtitle_passages(text, extension)

    if extension in {".txt", ".md", ".markdown", ".html", ".htm"}:
        try:
            text = upload.file.read().decode("utf-8-sig")
        except UnicodeDecodeError as error:
            raise MaterialIngestionError("Text files must use UTF-8 encoding.", unsupported=True) from error
        if extension in {".html", ".htm"}:
            text = _html_to_text(text)
        return [{"text": part, "location_type": "document"} for part in _split_text(text)]

    if extension in {".mp3", ".wav", ".m4a", ".aac", ".flac", ".ogg", ".mp4", ".mov", ".mkv", ".webm"}:
        path = tempdir / f"media-{hashlib.sha256(metadata.filename.encode()).hexdigest()}{extension}"
        if _copy_upload_to_path(upload, path) != metadata.sha1:
            raise MaterialIngestionError("The media file changed during upload; retry indexing.")
        duration = _media_duration(path)
        if duration > MAX_MEDIA_DURATION_SECONDS:
            raise MaterialIngestionError(
                f"Media exceeds the {MAX_MEDIA_DURATION_SECONDS}-second transcription limit.",
                unsupported=True,
            )
        try:
            segments, _ = _get_whisper_model().transcribe(
                str(path),
                beam_size=1,
                vad_filter=True,
            )
            return [
                {
                    "text": _clean_text(segment.text),
                    "cue": number,
                    "start": f"{segment.start:.3f}",
                    "end": f"{segment.end:.3f}",
                    "location_type": "cue",
                }
                for number, segment in enumerate(segments, start=1)
                if _clean_text(segment.text)
            ]
        except Exception as error:
            raise MaterialIngestionError("Local media transcription failed.") from error
        finally:
            path.unlink(missing_ok=True)

    raise MaterialIngestionError(
        f"Unsupported file type: {extension or 'no extension'}.",
        unsupported=True,
    )


def _text_passages(section: TextSection) -> list[dict]:
    text = _html_to_text(section.content)
    if "WEBVTT" in text.splitlines()[:2]:
        passages = _subtitle_passages(text, ".vtt")
        if passages:
            return passages
    return [{"text": part, "location_type": "document"} for part in _split_text(text)]


def build_material_chunks(metadata: MaterialMetadata, uploads: dict[str, object]) -> list[dict]:
    expected_fields = {file.field for file in metadata.files}
    if set(uploads) != expected_fields:
        raise MaterialIngestionError("The uploaded files did not match the source manifest.")

    chunks = []
    caption_stems = {
        Path(file.filename).stem.casefold()
        for file in metadata.files
        if Path(file.filename).suffix.lower() in {".vtt", ".srt"}
    }
    with tempfile.TemporaryDirectory(prefix="courserag-ingest-") as tempname:
        tempdir = Path(tempname)
        for filemeta in metadata.files:
            upload = uploads[filemeta.field]
            upload.file.seek(0)
            digest = hashlib.sha1()
            while True:
                block = upload.file.read(1024 * 1024)
                if not block:
                    break
                digest.update(block)
            if digest.hexdigest() != filemeta.sha1:
                raise MaterialIngestionError("The source file changed during transfer; retry indexing.")
            upload.file.seek(0)
            extension = Path(filemeta.filename).suffix.lower()
            if extension in {
                ".mp3",
                ".wav",
                ".m4a",
                ".aac",
                ".flac",
                ".ogg",
                ".mp4",
                ".mov",
                ".mkv",
                ".webm",
            } and Path(filemeta.filename).stem.casefold() in caption_stems:
                continue
            for passage in _file_passages(upload, filemeta, tempdir):
                chunks.append(
                    _chunk_record(metadata, filemeta.filename, passage)
                )
        for section in metadata.text_sections:
            for passage in _text_passages(section):
                chunks.append(_chunk_record(metadata, section.name, passage))

    if not chunks:
        raise MaterialIngestionError(
            "No readable text was extracted from this activity.",
            unsupported=True,
        )
    return chunks


def _chunk_record(metadata: MaterialMetadata, filename: str, passage: dict) -> dict:
    text = passage["text"]
    location = {
        key: passage.get(key)
        for key in ("page", "cue", "start", "end", "location_type")
    }
    identity = json.dumps(
        [
            metadata.course_id,
            metadata.cmid,
            metadata.source_hash,
            filename,
            location,
            text,
        ],
        ensure_ascii=False,
        sort_keys=True,
    )
    return {
        "chunk_id": hashlib.sha256(identity.encode("utf-8")).hexdigest(),
        "course_id": metadata.course_id,
        "course_name": metadata.course_name,
        "cmid": metadata.cmid,
        "activity_name": metadata.activity_name,
        "module_type": metadata.module_type,
        "role": metadata.role,
        "filename": filename,
        "source_hash": metadata.source_hash,
        "page": passage.get("page"),
        "cue": passage.get("cue"),
        "start": passage.get("start"),
        "end": passage.get("end"),
        "location_type": passage.get("location_type", "document"),
        "text": text,
    }
