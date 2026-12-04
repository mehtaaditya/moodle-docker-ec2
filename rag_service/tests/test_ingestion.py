import hashlib
import io
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from ingestion import (
    FileMetadata,
    MaterialIngestionError,
    MaterialMetadata,
    _file_passages,
    build_material_chunks,
)


class Upload:
    def __init__(self, content: bytes):
        self.file = io.BytesIO(content)


def make_metadata(filename: str, content: bytes) -> MaterialMetadata:
    return MaterialMetadata(
        course_id=2,
        course_name="AI Foundations",
        cmid=10,
        activity_name="Course notes",
        module_type="resource",
        role="document",
        source_hash="a" * 64,
        files=[
            FileMetadata(
                field="file_0",
                filename=filename,
                sha1=hashlib.sha1(content).hexdigest(),
                mimetype="text/plain",
            )
        ],
    )


class MaterialIngestionTests(unittest.TestCase):
    def test_extracts_and_identifies_text_file_chunks(self):
        content = b"First course note.\nSecond note."
        metadata = make_metadata("notes.txt", content)

        chunks = build_material_chunks(metadata, {"file_0": Upload(content)})

        self.assertEqual(len(chunks), 1)
        self.assertEqual(chunks[0]["text"], "First course note.\nSecond note.")
        self.assertEqual(chunks[0]["filename"], "notes.txt")
        self.assertEqual(chunks[0]["cmid"], 10)
        self.assertEqual(chunks[0]["source_hash"], "a" * 64)

    def test_rejects_uploaded_file_that_does_not_match_manifest_hash(self):
        metadata = make_metadata("notes.txt", b"Expected bytes.")

        with self.assertRaisesRegex(MaterialIngestionError, "changed during transfer"):
            build_material_chunks(metadata, {"file_0": Upload(b"Different bytes.")})

    def test_reports_media_over_duration_limit_without_transcribing(self):
        content = b"media bytes"
        metadata = FileMetadata(
            field="file_0",
            filename="lecture.mp3",
            sha1=hashlib.sha1(content).hexdigest(),
            mimetype="audio/mpeg",
        )

        with tempfile.TemporaryDirectory() as tempdir:
            with (
                patch("ingestion._media_duration", return_value=7201),
                patch("ingestion._get_whisper_model") as get_model,
            ):
                with self.assertRaises(MaterialIngestionError) as error:
                    _file_passages(Upload(content), metadata, Path(tempdir))

        self.assertTrue(error.exception.unsupported)
        self.assertIn("7200-second", str(error.exception))
        get_model.assert_not_called()

    def test_matching_subtitles_prevent_duplicate_media_transcription(self):
        media = b"media bytes"
        captions = b"WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nWelcome to the course.\n"
        metadata = make_metadata("lesson.mp4", media)
        metadata.files.append(
            FileMetadata(
                field="file_1",
                filename="lesson.vtt",
                sha1=hashlib.sha1(captions).hexdigest(),
                mimetype="text/vtt",
            )
        )

        with patch("ingestion._get_whisper_model") as get_model:
            chunks = build_material_chunks(
                metadata,
                {"file_0": Upload(media), "file_1": Upload(captions)},
            )

        self.assertEqual(len(chunks), 1)
        self.assertEqual(chunks[0]["text"], "Welcome to the course.")
        get_model.assert_not_called()


if __name__ == "__main__":
    unittest.main()
