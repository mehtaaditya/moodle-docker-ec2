# Course RAG chat and source workflow

This document covers the AI Foundations chatbot, model/vector services, source ingestion, Moodle permission enforcement, and local verification. See the root [README](../README.md) for the overall product and Docker deployment.

## What is running

On an enabled course homepage or an activity view page, **Ask AI about this course** appears as a separate launcher in the lower-right corner when the learner is logged in, actively enrolled, has `local/courserag:ask`, and has at least one current, visible registered source. The chat uses the current page's course context. Its transcript and open/closed state are restored per Moodle user and course when navigating between that course's homepage and activities in the same browser tab. AI Foundations is the initial pilot.

In the chat composer, Enter sends the question and Shift+Enter inserts a new line. The browser keeps the transcript in tab-scoped `sessionStorage`; Moodle and the RAG service do not store chat history, and separate browser tabs do not share it. Closing the tab ends that tab's chat history.

The local stack uses:

- **Ollama** to run the configured `qwen3:1.7b` chat model and `nomic-embed-text` embedding model. Both are open-weight models with Apache 2.0 licenses.
- **Qdrant** to store vectors, source text, and citation metadata.
- **`rag_service/`**, a private FastAPI service, to call the configured Ollama-compatible endpoint for embeddings and answers, perform filtered vector search, and generate answers.
- **`local/courserag`**, a Moodle plugin, to authenticate the learner, check course/activity permissions and live source hashes, call the RAG API, and return source links.

Qdrant and the RAG API are attached only to Compose's internal backend network; their ports are not published to the host. In local development, Ollama is opt-in and its port is bound to loopback only. In the cloud, Ollama is not started; configure `OLLAMA_URL` to an authenticated HTTPS tunnel endpoint. Qdrant's anonymous usage telemetry is disabled. Moodle and the RAG API share a random bearer token from `.env`. Chat messages are retained only in the current browser tab's session storage, separated by user and course; they are not saved server-side.

Qwen3 1.7B is a small starting model, not a high-capacity production model. On CPU, first responses and model switching may be slow. The configured model host needs enough memory for Ollama; the EC2 app host does not run Ollama when using the cloud profile.

## How a question is answered

1. The browser sends the question, Moodle session, and CSRF sesskey to `local/courserag/ask.php`.
2. Moodle checks login, active enrollment, course capability, question length, and sesskey.
3. Moodle calls `get_fast_modinfo($course, $USER->id)`, checks activity visibility and `mod/resource:view` or `mod/page:view`, and hashes the current source content.
4. Moodle sends the question and only the permitted `course_id`, `cmid`, role, and current `source_hash` values to the private RAG API.
5. The RAG API first uses the configured model endpoint to classify the message. Conversation openers and small talk receive a brief reply without vector retrieval or citations; clearly out-of-scope requests receive a course-focused redirect without retrieval. Course, mixed, and ambiguous requests continue through the course-grounded flow: the API embeds the question, filters Qdrant by course, permitted activity IDs, and exact source hashes, then asks the model endpoint to answer only from retrieved passages with `[S1]`-style citations.
6. Moodle accepts citations only for its previously authorized activities, builds Moodle activity/page links, and rechecks source hashes before returning the answer.

If there are no matching passages, the assistant says the accessible course materials do not contain the answer. Changed or hidden activities are excluded; they must be re-exported and reimported before their new version can be searched.

The additional intent-classification model request adds latency. Messages that could be course questions are routed to RAG; only conversational openers/small talk and clearly unrelated requests bypass retrieval. Classifier service or format failures are returned as errors rather than silently bypassing course retrieval.

## Automated course-material indexing

The `local/courserag` plugin scans each enabled course every five minutes. Site administrators select courses in the plugin settings; the existing AI Foundations course remains selected after upgrade. It discovers visible course activities, extracts staff-published content, sends it to the private RAG API, and reconciles each activity's Qdrant vectors without deleting vectors belonging to other activities.

The discovery policy indexes:

- Resource and Folder files in PDF, DOCX, PPTX, TXT, Markdown, HTML, VTT, or SRT formats.
- Audio/video files in common MP3/WAV/M4A/AAC/FLAC/OGG/MP4/MOV/MKV/WebM formats. A same-basename VTT/SRT file is used instead of transcribing that media; otherwise faster-whisper transcribes locally, one ingestion at a time, with a two-hour per-file limit.
- Page content, Book chapters, Labels, and descriptions for selected core activities.

It does not index learner-generated forum posts, assignment submissions, quiz attempts, Wiki/Data content, or personal files. Unsupported and excluded activities are recorded in the dashboard. Hidden/deleted sources are removed from the plugin catalog and their activity-scoped Qdrant points are deleted.

### Configure and start

1. Rebuild Moodle and the RAG API and run Moodle's upgrade, which installs the run-history tables and task registration:

   ```sh
   docker compose build moodle rag-api
   docker compose up -d --no-deps moodle rag-api
   docker compose exec -T --user www-data moodle \
     php /var/www/html/admin/cli/upgrade.php --non-interactive
   docker compose exec -T --user www-data moodle \
     php /var/www/html/admin/cli/purge_caches.php
   ```

2. In **Site administration > Plugins > Local plugins > Course RAG**, select the courses to index. Course `2` (AI Foundations) is preserved as the initial selection when upgrading from the single-course setting.
3. After Moodle is installed, enable the Moodle cron container. It polls once a minute; Moodle runs the course scan every five minutes and also processes queued dashboard actions:

   ```sh
   docker compose --profile cron up -d cron
   docker compose logs -f cron
   ```

4. As an editing teacher or manager with `local/courserag:manageindex`, open an enabled course, select **More**, then choose **Course material indexing**. Use **Run indexing now** for an initial scan; subsequent runs detect changed content automatically. The dashboard shows recent run times, per-activity status, embedded chunks, and errors. Retry buttons are offered for failed activities. Under **Course source settings**, staff can exclude supported activities or include them again; excluded sources are blocked from chat immediately and deindexed on the next run. Learner-generated material and unsupported activity types cannot be enabled.

The Whisper worker reads `WHISPER_MODEL` (default `base`), `WHISPER_CPU_THREADS` (default `2`), and `MAX_MEDIA_DURATION_SECONDS` (default `7200`) from `.env`. Model files are stored in the `whispermodeldata` named volume; the first audio/video import downloads the model. Transcription can be CPU- and memory-intensive in the RAG API container. In cloud deployments, keep same-basename VTT/SRT captions with media or exclude uncaptioned media if EC2 resources are limited. Local development may also run Ollama on that machine.

### Validation and operations

After a manual run, check the dashboard's latest run and source rows. `Indexed` indicates that extraction, embedding, Qdrant upsert, and Moodle source catalog update all completed. `Unchanged` means the current source hash matched the catalog. `Unsupported` and `Excluded` identify activities that were intentionally not indexed. If a source fails, use its retry action and inspect `docker compose logs --tail=100 rag-api`.

The course scan is idempotent by Moodle activity ID and source hash. It reindexes changed activities, skips unchanged activities, and reconciles old points only within the activity being indexed. A failed/unsupported source is not registered as current; the learner permission/freshness checks continue to withhold it.

## Current local sources

The current local Moodle database uses:

| Item | ID | Activity type |
|---|---:|---|
| AI Foundations | `course_id = 2` | Course |
| AI Foundations - RAG Lab Reference PDF | `cmid = 10` | File resource (`resource`) |
| AI Foundations - Module 1 Video subtitles | `cmid = 9` | Page (`page`) |

These are local database IDs and may differ on another Moodle instance.

## Start the services and download models

Set a strong random `RAG_API_TOKEN` in `.env` before starting. On Ubuntu/EC2, generate one with `openssl rand -hex 32`; on Windows, use a password manager or a cryptographically secure random generator. Never use the placeholder in `.env.example` in a live deployment.

Build and start the Moodle, RAG, vector database, and model services:

Windows PowerShell (local development, including Ollama):

```powershell
docker compose --profile local-model -f docker-compose.yml -f docker-compose.local.yml up -d --build moodle qdrant ollama rag-api
```

Ubuntu/EC2 (Ollama runs separately and is not started in cloud Compose):

```sh
docker compose up -d --build moodle qdrant rag-api
```

For local development only, pull the models once. The weights persist in the `ollamadata` volume:

```sh
docker compose --profile local-model exec ollama ollama pull qwen3:1.7b
docker compose --profile local-model exec ollama ollama pull nomic-embed-text
```

For EC2, set `OLLAMA_URL` to the HTTPS hostname of the authenticated model tunnel and provide its auth headers in `OLLAMA_AUTH_HEADERS_JSON`; follow the root README's Cloudflare Tunnel steps. The Qdrant collection is created automatically on the first successful chunk import. Its data persists in the `qdrantdata` volume. Do not use `docker compose down -v` unless you intend to delete Moodle, Qdrant, and local Ollama data volumes.

## Export Moodle source content

The Moodle CLI exporter is installed at `/opt/moodle-exporter/moodle.exporter.php`. Export the current AI Foundations sources from the project directory:

```sh
docker compose exec -T --user www-data moodle \
  php /opt/moodle-exporter/moodle.exporter.php \
  /var/www/html/config.php 2 10 9 > ai-foundations-export.json
```

Replace the arguments with the target course ID, PDF cmid, and subtitles cmid. The exporter checks course membership, visibility, activity types, and PDF content. The JSON contains base64-encoded course content, is ignored by Git, and must remain private.

## Extract passages

Install the chunker requirements in the project virtual environment.

Windows PowerShell:

```powershell
py -3 -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements-rag.txt
$run = & .\.venv\Scripts\python.exe .\chunk.py
if ($LASTEXITCODE -ne 0) { throw "Chunk generation failed." }
$chunksPath = Join-Path (($run | Select-Object -Last 1).Trim()) "chunks.jsonl"
$chunksPath
```

Ubuntu/EC2:

```sh
python3 -m venv .venv
.venv/bin/python -m pip install -r requirements-rag.txt
RUN=$(.venv/bin/python chunk.py) || exit 1
printf 'Chunk file: %s/chunks.jsonl\n' "$RUN"
```

If Ubuntu reports that `venv` is unavailable, install `python3-venv` and repeat. The chunker writes one JSONL record per non-empty PDF page or subtitle cue, including:

- `chunk_id`: SHA-256 identity of the extracted passage.
- `source_hash`: SHA-256 of the original PDF bytes or Moodle Page content.
- Moodle course/activity metadata, page or cue/timestamps, and extracted `text`.

The output directory is under the operating system's temporary directory. Copy/preserve `chunks.jsonl` before that directory is cleaned up. The JSONL contains extracted course text; keep it private and do not commit it.

## Install/upgrade the Moodle plugin and import

Rebuild Moodle and install or upgrade the plugin:

```sh
docker compose up -d --build moodle
docker compose exec -T --user www-data moodle \
  php /var/www/html/admin/cli/upgrade.php --non-interactive
```

Copy the JSONL file into the Moodle container and run the importer. On Windows PowerShell:

```powershell
docker compose -f docker-compose.yml -f docker-compose.local.yml cp `
  $chunksPath moodle:/tmp/courserag-chunks.jsonl
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T --user www-data moodle `
  php /var/www/html/public/local/courserag/cli/import_chunks.php `
  /tmp/courserag-chunks.jsonl
```

On Ubuntu/EC2:

```sh
docker compose cp "$RUN/chunks.jsonl" moodle:/tmp/courserag-chunks.jsonl
docker compose exec -T --user www-data moodle \
  php /var/www/html/public/local/courserag/cli/import_chunks.php \
  /tmp/courserag-chunks.jsonl
```

The importer:

1. Parses and validates each JSONL record and confirms source hashes against current Moodle content.
2. Sends validated chunks to the RAG API using the Moodle-to-service token.
3. Embeds chunk text with the configured model endpoint and upserts vectors, text, hashes, and citation metadata into Qdrant.
4. Removes stale vector points for each course in the import.
5. Updates Moodle's `local_courserag_source` permission/freshness catalog.

If embedding or Qdrant indexing fails, the importer reports an error and does not update Moodle's source catalog. For each course in the file, the import replaces that course's source set; include the **complete intended source set** for every course represented. Re-export, rechunk, and reimport after editing a Page or replacing a file.

## Use and verify the chatbot

Sign in as an enrolled AI Foundations student and open the course homepage. Use the **Ask AI about this course** launcher in the lower-right corner to open the chat panel and ask a question. Navigate to an activity view in the same course and confirm the conversation is restored; then open another course and confirm its separate context/history is shown. The widget should not appear on unrelated pages. The current local test user is `ai-course-student`; it is not provisioned on fresh deployments, and its password is not stored in the repository.

Useful questions for the current RAG test material:

- “When is the AI Foundations course lab backup scheduled?” should retrieve the fictional lab fact and cite the RAG Lab Reference PDF.
- “When is the production Moodle database backup scheduled?” should say the accessible sources do not contain that information.

Check service health and Moodle's database schema:

```sh
docker compose ps
docker compose exec -T moodle php /var/www/html/admin/cli/check_database_schema.php
docker compose logs --tail=100 rag-api qdrant
```

For local model troubleshooting, add `ollama` to the log command and use `--profile local-model`. Do not expose Qdrant, Ollama, or the RAG API ports publicly. For a fresh deployment, create new tokens, use HTTPS for Moodle and the model tunnel, and keep the model host online. The tunnel provider may process requests at its edge; review its data-handling terms before sending course content.
