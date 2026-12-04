# Project Problems and Solutions

This is the project’s troubleshooting history, separate from the product README. It records confirmed symptoms, causes, fixes or workarounds, and remaining work. Add new entries when significant issues are encountered; keep unresolved items marked as such.

## Moodle and local development

### Local HTTPS certificate is not trusted by the integrated browser

- **Symptom:** The browser reports `ERR_CERT_AUTHORITY_INVALID` for `https://localhost`.
- **Cause:** The local Caddy certificate authority is not trusted by the integrated browser.
- **Action taken:** Verified service health and chatbot requests through local command-line/API checks.
- **Status:** Open. Browser-based visual testing remains blocked until the local certificate is trusted or the local HTTPS setup is changed.

### Moodle returned HTTP 500 after CLI commands ran as root

- **Symptom:** Moodle web requests failed after cache files were created with root ownership.
- **Cause:** Root-run Moodle CLI commands left files in `moodledata/cache`, `moodledata/localcache`, and `moodledata/filedir` that the web process could not use.
- **Solution:** Reassigned only entries not owned by `www-data`, purged caches as `www-data`, and run Moodle CLI commands as `www-data`.
- **Status:** Resolved.

### Moodle theme files were initially copied to the wrong path

- **Symptom:** The installed theme was not found or served by Moodle.
- **Cause:** The Docker image uses `/var/www/html/public` as the Moodle web root.
- **Solution:** Copy the theme to `/var/www/html/public/theme/steadyframe` and validate it from Moodle.
- **Status:** Resolved.

### Course handout pagination needed correction

- **Symptom:** The generated PDF did not paginate/read as intended.
- **Solution:** Rebuilt the handout with improved pagination and verified the Moodle-stored PDF.
- **Status:** Resolved.

### Local dependencies did not build under host Python 3.15

- **Symptom:** The pinned Pydantic Core dependency attempted a source build during a local test setup.
- **Cause:** The host Python version did not have a compatible prebuilt wheel for that dependency.
- **Solution:** Run RAG API tests in the service container’s Python 3.12 environment instead of installing those API dependencies into host Python.
- **Status:** Workaround verified.

### Moodle cron logs non-blocking outbound-service and email warnings

- **Symptom:** After enabling cron, Moodle logged a blocked request to the H5P content-types portal and invalid `noreply@localhost` sender-address messages.
- **Cause:** The local site's outbound URL access and email sender are not configured for those Moodle core features. The exact H5P URL restriction has not been investigated.
- **Action taken:** Left the unrelated core configuration unchanged; the Course RAG scheduled indexing task completed successfully in the same cron service.
- **Status:** Open and non-blocking for course indexing. Configure outbound access and a valid email sender if these Moodle features are needed.

## Deployment

### EC2 deployment could not be completed

- **Symptom:** The project could not be deployed to the requested EC2 host.
- **Cause:** AWS CLI/credentials and SSM access were unavailable, and the requested hostname did not resolve.
- **Action taken:** Kept the project running locally; no cloud deployment was claimed.
- **Status:** Blocked. Requires working AWS access and a valid DNS hostname.

## RAG chatbot and Ollama

### Ollama image download stalled during earlier attempts

- **Symptom:** An earlier image pull stalled or ended with `unexpected EOF` while downloading a large layer.
- **Solution:** The official image pull was later completed with the user’s `docker run` command. The container was then recreated with the same persistent volume and a localhost-only port binding.
- **Status:** Resolved locally.

### Standalone Ollama was unreachable from the RAG API

- **Symptom:** The RAG API uses `http://ollama:11434`, but a standalone `docker run` container initially used Docker’s default `bridge` network.
- **Solution:** Connected the container to `moodle-docker-ec2_backend` and verified that the RAG API could reach Ollama.
- **Status:** Resolved for the current local setup.

### Ollama was initially published on all host interfaces

- **Symptom:** `-p 11434:11434` made the unauthenticated Ollama API available beyond localhost.
- **Solution:** Recreated the container with `-p 127.0.0.1:11434:11434`, retained the `ollama_data` volume, and set a restart policy. The RAG API continues to access it over the private Docker network.
- **Status:** Resolved locally. Do not publish Ollama publicly in an EC2 deployment.

### Standalone Ollama and Compose-managed Ollama use different containers and volumes

- **Symptom:** The running standalone container is not the Compose `ollama` service and uses `ollama_data`, while Compose defines its own Ollama service and volume.
- **Workaround:** Use the currently running standalone container and do not start the Compose-managed Ollama service at the same time; both would advertise the `ollama` network name.
- **Status:** Workaround. A future Compose migration should preserve the existing model volume and avoid duplicate service aliases.

### Embedding requests failed before the embedding model was installed

- **Symptom:** Ollama returned `404` for `/api/embed`, and the RAG API returned `502`.
- **Cause:** `nomic-embed-text` had not yet been pulled into the Ollama model volume.
- **Solution:** Pulled `nomic-embed-text`, then re-imported the chunks and verified embedding, Qdrant indexing, and chat requests.
- **Status:** Resolved.

### Greetings were answered with unrelated course content and citations

- **Symptom:** Sending “hi” retrieved course passages and returned an answer about the lab backup.
- **Cause:** Every message was embedded and searched as if it were a course question.
- **Solution:** Added a local Ollama intent-classification step before retrieval. Social-only messages return a short reply with no sources; mixed or uncertain messages continue through course-grounded RAG. Live checks verified “hi” and “how are you?” return without citations, while a mixed greeting/course question still retrieves and cites the PDF.
- **Status:** Resolved and verified through the RAG API.

### Conversation openers were still treated as course questions

- **Symptom:** “Can I ask you a question?” and “I have a question” were classified as course questions and triggered retrieval, adding unrelated course facts and citations.
- **Cause:** The initial classifier only distinguished social messages from course messages and conservatively routed all other inputs to course retrieval.
- **Solution:** Expanded the local Ollama classifier to distinguish conversation, course, and clearly out-of-scope requests. Added explicit examples for permission-seeking/opening phrases; only actual course questions (including mixed greetings plus a course question) continue to retrieval. Clearly out-of-scope requests get a course-focused redirect without retrieval.
- **Status:** Resolved and verified live: both conversation openers and an unrelated weather question returned no sources, while a mixed greeting/course question still retrieved and cited course materials.

## Automated course-material indexing

### Moodle plugin upgrade migration used invalid XMLDB arguments

- **Symptom:** The plugin upgrade failed while creating or modifying the indexing history tables.
- **Cause:** Moodle's XMLDB migration APIs require `xmldb_field`, `xmldb_key`, and `xmldb_index` objects, not raw strings or abbreviated arguments.
- **Solution:** Updated the migration to construct the required XMLDB objects and verified the upgrade against the local database.
- **Status:** Resolved.

### Index-run migration used a reserved database column name

- **Symptom:** The run-history table migration failed when creating the `trigger` column.
- **Cause:** `trigger` is reserved by the database.
- **Solution:** Renamed the column to `runtrigger` in the install schema, upgrade migration, and plugin code.
- **Status:** Resolved; Moodle reports that its database structure is valid.

### Index-run counters and PHP runtime compatibility needed follow-up fixes

- **Symptom:** Initial run records did not include the `excluded` count, and some plugin paths failed during runtime.
- **Cause:** The initial history schema omitted a counter used by the manager; the transcription service also lacked its explicit `requests` dependency, and Moodle's `get_record()` uses `false` for missing rows while `core_text` is namespaced.
- **Solution:** Added the counter migration and dependency, used `\core_text`, normalized missing records to `null`, and added recovery for stale `running` rows after interrupted tasks.
- **Status:** Resolved and covered by the final database-schema check.

### Multipart upload of a Moodle resource disconnected before indexing

- **Symptom:** A small HTML resource repeatedly failed to ingest. Moodle reported HTTP status 100, while the RAG API logged `ClientDisconnect` during form parsing.
- **Cause:** The failure was consistent with Moodle cURL's `Expect: 100-continue` handshake not completing reliably for the multipart request.
- **Solution:** Added an empty `Expect:` header to Moodle's multipart requests to disable that handshake. The next live six-source run completed with one newly indexed source, five unchanged sources, and zero failures; the HTML resource produced one chunk.
- **Status:** Resolved and verified locally. EC2 deployment has not been performed.
