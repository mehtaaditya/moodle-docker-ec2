import json
import hashlib
import unittest
from unittest.mock import patch

from fastapi import HTTPException
from fastapi.testclient import TestClient

import main


class FakeResponse:
    status_code = 200

    def __init__(self, payload):
        self.payload = payload

    def raise_for_status(self):
        return None

    def json(self):
        return self.payload


class FakeHttpClient:
    def __enter__(self):
        return self

    def __exit__(self, exc_type, exc_value, traceback):
        return False

    def get(self, url):
        return FakeResponse({"result": {"status": "green"}})

    def request(self, method, url, json=None):
        if url.endswith("/points/query"):
            self.query_payload = json
            return FakeResponse(
                {
                    "result": {
                        "points": [
                            {
                                "score": 0.8,
                                "payload": {
                                    "chunk_id": "a" * 64,
                                    "course_id": 2,
                                    "cmid": 10,
                                    "activity_name": "RAG Lab Reference PDF",
                                    "module_type": "resource",
                                    "role": "pdf",
                                    "filename": "rag-reference.pdf",
                                    "source_hash": "b" * 64,
                                    "page": 1,
                                    "text": "The fictional lab backup is Friday at 18:00 UTC.",
                                },
                            }
                        ]
                    }
                }
            )
        return FakeResponse(
            {"message": {"content": "The lab backup is Friday at 18:00 UTC [S1]."}}
        )


class CourseRagApiTests(unittest.TestCase):
    def setUp(self):
        self.original_token = main.API_TOKEN
        main.API_TOKEN = "test-token"
        self.client = TestClient(main.app)

    def tearDown(self):
        main.API_TOKEN = self.original_token

    def test_chat_requires_service_token(self):
        response = self.client.post(
            "/chat",
            json={
                "course_id": 2,
                "question": "When is the lab backup?",
                "allowed_sources": [
                    {"cmid": 10, "source_hash": "b" * 64, "role": "pdf"}
                ],
            },
        )
        self.assertEqual(response.status_code, 401)

    def test_chat_filters_by_exact_course_activity_and_version(self):
        fake_client = FakeHttpClient()
        question = "Hi, when is the lab backup?"
        with (
            patch.object(main, "classify_message", return_value=("course", "")) as classify,
            patch.object(main, "embed_texts", return_value=[[0.1, 0.2]]),
            patch.object(main.httpx, "Client", return_value=fake_client),
        ):
            response = self.client.post(
                "/chat",
                headers={"Authorization": "Bearer test-token"},
                json={
                    "course_id": 2,
                    "question": question,
                    "allowed_sources": [
                        {"cmid": 10, "source_hash": "b" * 64, "role": "pdf"}
                    ],
                },
            )

        self.assertEqual(response.status_code, 200)
        classify.assert_called_once_with(question)
        self.assertEqual(
            fake_client.query_payload["filter"],
            main.allowed_source_filter(
                2,
                [main.SourcePermission(cmid=10, source_hash="b" * 64, role="pdf")],
            ),
        )
        self.assertEqual(
            response.json()["sources"][0]["cmid"],
            10,
        )
        self.assertIn("Friday at 18:00 UTC", response.json()["answer"])

    def test_course_answers_only_return_verified_citations(self):
        client = FakeHttpClient()
        request = client.request

        def two_passages(method, url, json=None):
            response = request(method, url, json=json)
            points = response.payload["result"]["points"]
            points.append({**points[0], "payload": {**points[0]["payload"], "page": 2}})
            return response

        with (
            patch.object(main, "classify_message", return_value=("course", "")),
            patch.object(main, "embed_texts", return_value=[[0.1, 0.2]]),
            patch.object(main.httpx, "Client", return_value=client),
            patch.object(client, "request", side_effect=two_passages),
            patch.object(main, "ollama_request_json") as generate,
        ):
            for answer, valid in [
                ("See [S2] and again [S2].", True),
                ("Unsupported [S1] and [S3].", False),
                ("No reference.", False),
                ("Wrong format [s1] and [S2].", False),
            ]:
                with self.subTest(answer=answer):
                    generate.return_value = {"message": {"content": answer}}
                    response = self.client.post(
                        "/chat",
                        headers={"Authorization": "Bearer test-token"},
                        json={
                            "course_id": 2,
                            "question": "What is the backup schedule?",
                            "allowed_sources": [
                                {"cmid": 10, "source_hash": "b" * 64, "role": "pdf"}
                            ],
                        },
                    )
                    self.assertEqual(response.status_code, 200)
                    result = response.json()
                    if valid:
                        self.assertEqual(result["answer"], answer)
                        self.assertEqual([s["reference"] for s in result["sources"]], ["S2"])
                    else:
                        self.assertNotEqual(result["answer"], answer)
                        self.assertEqual(result["sources"], [])
                    prompt = generate.call_args.kwargs["payload"]["messages"][0]["content"]
                    self.assertNotIn("AI Foundations", prompt)

    def test_chat_returns_conversation_reply_without_retrieval_or_sources(self):
        with (
            patch.object(
                main,
                "classify_message",
                return_value=("conversation", "Hi! What would you like to know?"),
            ) as classify,
            patch.object(main, "embed_texts") as embed_texts,
            patch.object(main.httpx, "Client") as http_client,
        ):
            response = self.client.post(
                "/chat",
                headers={"Authorization": "Bearer test-token"},
                json={
                    "course_id": 2,
                    "question": "hi",
                    "allowed_sources": [
                        {"cmid": 10, "source_hash": "b" * 64, "role": "pdf"}
                    ],
                },
            )

        self.assertEqual(response.status_code, 200)
        self.assertEqual(
            response.json(),
            {"answer": "Hi! What would you like to know?", "sources": []},
        )
        classify.assert_called_once_with("hi")
        embed_texts.assert_not_called()
        http_client.assert_not_called()

    def test_classifier_parses_local_model_json(self):
        content = json.dumps({"intent": "conversation", "reply": "Hello!"})
        with patch.object(
            main,
            "request_json",
            return_value={"message": {"content": content}},
        ) as request:
            result = main.classify_message("hello")

        self.assertEqual(result, ("conversation", "Hello!"))
        payload = request.call_args.kwargs["payload"]
        self.assertEqual(payload["format"], "json")
        self.assertEqual(payload["messages"][-1]["content"], "hello")

    def test_classifier_sends_configured_auth_headers_to_model_endpoint(self):
        content = json.dumps({"intent": "conversation", "reply": "Hello!"})
        auth_headers = {
            "cf-access-client-id": "client-id",
            "cf-access-client-secret": "client-secret",
        }
        with (
            patch.object(main, "OLLAMA_AUTH_HEADERS", auth_headers),
            patch.object(main.httpx, "Client") as http_client,
            patch.object(main, "request_json", return_value={"message": {"content": content}}) as request,
        ):
            main.classify_message("hello")

        http_client.assert_called_once_with(timeout=60, headers=auth_headers)
        request.assert_called_once()

    def test_model_auth_headers_must_be_a_json_object_of_strings(self):
        self.assertEqual(main.parse_ollama_auth_headers(""), {})
        with self.assertRaises(RuntimeError):
            main.parse_ollama_auth_headers('["not", "an object"]')
        with self.assertRaises(RuntimeError):
            main.parse_ollama_auth_headers('{"X-Test": 123}')
        with self.assertRaises(RuntimeError):
            main.parse_ollama_auth_headers("{invalid")

    def test_auth_headers_require_https_model_endpoint(self):
        with self.assertRaises(RuntimeError):
            main.validate_ollama_auth_transport("http://model.example.com", {"x-api-key": "secret"})

    def test_chat_redirects_out_of_scope_without_retrieval_or_sources(self):
        with (
            patch.object(
                main,
                "classify_message",
                return_value=("out_of_scope", ""),
            ) as classify,
            patch.object(main, "embed_texts") as embed_texts,
            patch.object(main.httpx, "Client") as http_client,
        ):
            response = self.client.post(
                "/chat",
                headers={"Authorization": "Bearer test-token"},
                json={
                    "course_id": 2,
                    "question": "What is the weather today?",
                    "allowed_sources": [
                        {"cmid": 10, "source_hash": "b" * 64, "role": "pdf"}
                    ],
                },
            )

        self.assertEqual(response.status_code, 200)
        self.assertEqual(
            response.json(),
            {"answer": main.OUT_OF_SCOPE_REPLY, "sources": []},
        )
        classify.assert_called_once_with("What is the weather today?")
        embed_texts.assert_not_called()
        http_client.assert_not_called()

    def test_classifier_parses_out_of_scope_json(self):
        content = json.dumps({"intent": "out_of_scope", "reply": ""})
        with patch.object(
            main,
            "request_json",
            return_value={"message": {"content": content}},
        ):
            result = main.classify_message("What is the weather?")

        self.assertEqual(result, ("out_of_scope", ""))

    def test_classifier_rejects_invalid_json(self):
        with patch.object(
            main,
            "request_json",
            return_value={"message": {"content": "not json"}},
        ):
            with self.assertRaises(HTTPException) as error:
                main.classify_message("hello")

        self.assertEqual(error.exception.status_code, 502)

    def test_classifier_rejects_invalid_intent_type(self):
        content = json.dumps({"intent": [], "reply": ""})
        with patch.object(
            main,
            "request_json",
            return_value={"message": {"content": content}},
        ):
            with self.assertRaises(HTTPException) as error:
                main.classify_message("hello")

        self.assertEqual(error.exception.status_code, 502)

    def test_classifier_failure_does_not_skip_retrieval_silently(self):
        with patch.object(
            main,
            "classify_message",
            side_effect=HTTPException(status_code=502, detail="Classifier unavailable"),
        ), patch.object(main, "embed_texts") as embed_texts:
            response = self.client.post(
                "/chat",
                headers={"Authorization": "Bearer test-token"},
                json={
                    "course_id": 2,
                    "question": "hi",
                    "allowed_sources": [
                        {"cmid": 10, "source_hash": "b" * 64, "role": "pdf"}
                    ],
                },
            )

        self.assertEqual(response.status_code, 502)
        embed_texts.assert_not_called()

    def test_ingest_rejects_role_module_mismatch(self):
        response = self.client.post(
            "/ingest",
            headers={"Authorization": "Bearer test-token"},
            json={
                "chunks": [
                    {
                        "chunk_id": "a" * 64,
                        "course_id": 2,
                        "cmid": 10,
                        "module_type": "page",
                        "role": "pdf",
                        "filename": "rag-reference.pdf",
                        "source_hash": "b" * 64,
                        "page": 1,
                        "text": "This must not be indexed.",
                    }
                ]
            },
        )
        self.assertEqual(response.status_code, 422)

    def test_ingest_source_requires_service_token(self):
        response = self.client.post("/ingest-source")
        self.assertEqual(response.status_code, 401)

    def test_ingest_source_parses_manifest_and_indexes_with_activity_scope(self):
        content = b"First course note."
        metadata = {
            "course_id": 2,
            "course_name": "AI Foundations",
            "cmid": 10,
            "activity_name": "Course notes",
            "module_type": "resource",
            "role": "document",
            "source_hash": "b" * 64,
            "files": [
                {
                    "field": "file_0",
                    "filename": "notes.txt",
                    "sha1": hashlib.sha1(content).hexdigest(),
                    "mimetype": "text/plain",
                }
            ],
            "text_sections": [],
        }
        chunks = [{"chunk_id": "c" * 64, "text": "First course note."}]
        uploaded_files = {}

        def build_chunks(metadata, uploads):
            uploaded_files.update(uploads)
            return chunks

        with (
            patch.object(main, "build_material_chunks", side_effect=build_chunks) as build_material_chunks,
            patch.object(
                main,
                "index_source_chunks",
                return_value={"indexed_chunks": 1, "removed_stale_chunks": 0},
            ) as index_chunks,
        ):
            response = self.client.post(
                "/ingest-source",
                headers={"Authorization": "Bearer test-token"},
                files={
                    "metadata": (None, json.dumps(metadata)),
                    "file_0": ("notes.txt", content, "text/plain"),
                },
            )

        self.assertEqual(
            response.json(),
            {"status": "indexed", "indexed_chunks": 1, "removed_stale_chunks": 0},
        )
        build_material_chunks.assert_called_once()
        index_chunks.assert_called_once_with(chunks, 2, 10)
        self.assertTrue(uploaded_files["file_0"].file.closed)

    def test_source_reconciliation_is_limited_to_one_activity(self):
        chunk = {
            "chunk_id": "c" * 64,
            "course_id": 2,
            "course_name": "AI Foundations",
            "cmid": 10,
            "activity_name": "Course notes",
            "module_type": "resource",
            "role": "document",
            "filename": "notes.txt",
            "source_hash": "b" * 64,
            "text": "Course note text.",
        }
        with (
            patch.object(main, "embed_texts", return_value=[[0.1, 0.2]]),
            patch.object(main, "ensure_collection"),
            patch.object(main, "qdrant_request"),
            patch.object(main, "remove_stale_source_points", return_value=2) as remove_source,
            patch.object(main, "remove_stale_course_points") as remove_course,
        ):
            result = main.index_source_chunks([chunk], 2, 10)

        self.assertEqual(result, {"indexed_chunks": 1, "removed_stale_chunks": 2})
        self.assertEqual(remove_source.call_args.args[:2], (2, 10))
        remove_course.assert_not_called()


if __name__ == "__main__":
    unittest.main()
