# Moodle on Docker for EC2

A Dockerized Moodle learning platform and an early-stage, course-scoped RAG (retrieval-augmented generation) implementation. The deployment uses Moodle 5.3.1, PHP 8.3, MariaDB 11.4, and Caddy for HTTPS. The image includes the Steadyframe Academy child theme, based on Moodle Boost. Moodle's code is baked into the image; Moodle data and database files use persistent Docker volumes.

## Product overview and current state

The Moodle site contains AI Foundations, IT Security, and Finance courses. AI Foundations is the first course with a source-grounded chatbot. On an enabled course homepage or activity view with current registered RAG sources, an enrolled learner with the required capability sees a separate **Ask AI about this course** launcher in the lower-right corner. The same browser tab restores a separate conversation for each Moodle user and course as they move between that course's homepage and activities.

The chat path is:

1. Moodle authenticates the learner, checks active enrollment and `local/courserag:ask`, and determines which registered activities the learner can currently view.
2. Moodle checks activity visibility and hashes the live PDF/Page content to exclude stale sources.
3. Moodle sends the question and only those allowed source IDs and hashes to the private RAG API over the Docker backend network.
4. The RAG API first asks the configured Ollama-compatible model endpoint to classify the message. Conversation openers and small talk receive a brief reply without retrieval or citations; clearly out-of-scope requests get a course-focused redirect. Course, mixed, and uncertain messages continue through the RAG flow.
5. For course messages, the RAG API embeds the question, searches Qdrant using course, activity, and source-hash filters, and asks Ollama to answer from retrieved passages.
6. Moodle returns the answer with links to the permitted source activities and PDF page/subtitle cue locations.

The local model IDs configured by this project are Qwen3 1.7B (`qwen3:1.7b`, Apache-2.0) for chat and `nomic-embed-text` (Apache-2.0) for embeddings. Local development can run them in the optional Ollama Compose profile. The EC2 Compose default does not start Ollama; it uses `OLLAMA_URL` to reach the same model IDs through a protected HTTPS endpoint. The models remain on the separate model host, so that host must stay online for chat and indexing.

## Project layout

| Path | Purpose |
|---|---|
| `Dockerfile`, `docker-compose.yml`, `docker-compose.local.yml`, `Caddyfile` | Moodle, database, HTTPS proxy, and local Compose configuration |
| `theme/steadyframe/` | Moodle child theme |
| `assets/course-covers/` | Original cover artwork for the included courses |
| `assets/course-materials/ai-foundations/` | Canonical lesson materials, activities, handouts, and RAG test fixture |
| `tools/moodle.exporter.php` | Moodle CLI exporter for the selected PDF and subtitles Page |
| `chunk.py`, `requirements-rag.txt` | Local PDF/subtitle extraction and chunk dependencies |
| `local/courserag/` | Moodle local plugin for source registration and learner access checks |
| `rag_service/` | Private FastAPI service for Ollama embeddings/chat and Qdrant indexing/search |
| `tools/README.md` | Export, chunk, plugin installation, and source import instructions |
| [`ISSUES_AND_SOLUTIONS.md`](./ISSUES_AND_SOLUTIONS.md) | Project troubleshooting history, mitigations, and unresolved issues |

## Current RAG data flow

```text
Moodle course activities
    -> 5-minute Moodle scheduled task / staff dashboard run
    -> activity discovery, change detection, and supported file/text extraction
    -> optional local Whisper transcription
    -> Ollama embeddings -> activity-scoped Qdrant vectors and source text
    -> Moodle run history, per-activity statuses, and source catalog
    -> course permission checks -> local intent classification
       -> social-only reply (no retrieval/citations)
       -> course/mixed/uncertain -> filtered retrieval -> Ollama answer + Moodle citations
```

The CLI exporter and importer remain available as a manual fallback for initial loading and troubleshooting.

Each chunk has:

- `chunk_id`: a SHA-256 identifier for that extracted passage; it is not an embedding or vector.
- `course_id` and `cmid`: Moodle course and course-module IDs used to identify the source activity.
- `page`, or `cue` plus timestamps: the location of the passage within a PDF or subtitles.
- `source_hash`: a SHA-256 hash of the original PDF bytes or Moodle Page content. Chunks from the same source share this hash.
- `text`: extracted passage text.

The Moodle plugin stores activity identifiers and source hashes, not chat history on the server. The current browser tab retains chat messages in `sessionStorage`, separated by Moodle user and course; other courses have separate histories, and tabs do not share them. Qdrant stores each chunk's text, vector, source hash, and citation metadata. On every question, Moodle compares stored hashes with the current activities and sends the allowed source IDs/hashes to the private API; Qdrant filters on those exact values. A changed or replaced source is withheld until reindexed.

## Automated course-material indexing

The `local/courserag` plugin indexes one or more configured Moodle courses. Site administrators select courses under **Site administration > Plugins > Local plugins > Course RAG**; the existing AI Foundations course remains selected after upgrade. A Moodle scheduled task scans enabled courses every five minutes; Moodle cron must be running for scheduled scans and dashboard-triggered work to execute.

Editing teachers and managers with `local/courserag:manageindex` see **Course material indexing** in each enabled course's **More** menu. The dashboard can queue a full run, retry an individual failed activity, and include or exclude supported activities from indexing. Exclusions immediately prevent chat retrieval and are removed from Qdrant on the next indexing run. It also shows the 30 most recent runs, per-source status, embedded/removed chunk counts, and extraction errors. A completed `indexed` status means extraction, embedding, Qdrant upsert, and source-catalog update succeeded. Visible activities that are removed or hidden are deleted from Qdrant and Moodle's current source catalog. Unsupported and fixed-exclusion activities cannot be enabled through source controls.

The scan indexes staff-published material only: resource/folder files, Pages, Books, Labels, and selected activity descriptions. Learner posts, submissions, attempts, Wiki/Data content, and personal files are excluded. Supported files include PDF, DOCX, PPTX, text/Markdown, HTML, VTT/SRT captions, and common audio/video formats. Audio/video without a matching same-basename VTT/SRT caption is transcribed locally by faster-whisper; only one ingestion runs at a time, and each media file is limited to two hours. The first transcription downloads the configured Whisper model from Hugging Face; set `WHISPER_MODEL`, `WHISPER_CPU_THREADS`, and (optionally) a lower `MAX_MEDIA_DURATION_SECONDS` in `.env`. Model files persist in the `whispermodeldata` Docker volume.

After Moodle's first-run setup, rebuild/upgrade the Moodle plugin and enable the cron profile:

```sh
docker compose build moodle rag-api
docker compose up -d --no-deps moodle rag-api
docker compose exec -T --user www-data moodle php /var/www/html/admin/cli/upgrade.php --non-interactive
docker compose --profile cron up -d cron
```

These commands update the Moodle and RAG API services without starting Ollama. The database, Qdrant, and configured model endpoint must be available. Select courses in Moodle's Course RAG settings and open an enabled course as an editing teacher or manager to use its dashboard. The RAG API, Whisper model cache, Qdrant, and Moodle data all remain inside Docker services and persistent volumes.

Qdrant and the RAG API have no published host ports; the RAG API uses a separate egress network for the configured model endpoint and Whisper downloads. Qdrant's anonymous usage telemetry is disabled. The Moodle-to-RAG API token is stored in the ignored `.env` file and shared only between the Moodle and RAG API containers. In the recommended cloud setup, questions and retrieved passages travel from EC2 through an authenticated Cloudflare Tunnel to the local model host; Cloudflare terminates the public HTTPS connection, so review its data-handling terms before sending course content.

## Local development

The local Compose override uses `https://localhost`. Its Ollama service is opt-in and binds only to the local machine:

```powershell
docker compose --profile local-model -f docker-compose.yml -f docker-compose.local.yml up -d --build
docker compose --profile local-model -f docker-compose.yml -f docker-compose.local.yml ps
```

Add a strong random `RAG_API_TOKEN` to `.env` before starting. The `.env.example` value is only a placeholder. Pull the configured local models once:

```powershell
docker compose --profile local-model -f docker-compose.yml -f docker-compose.local.yml exec ollama ollama pull qwen3:1.7b
docker compose --profile local-model -f docker-compose.yml -f docker-compose.local.yml exec ollama ollama pull nomic-embed-text
```

Then follow [automated indexing setup and operations](tools/README.md) to enable the indexing pipeline. The manual exporter/importer remains available for initial imports and troubleshooting.

Open `https://localhost` and sign in to Moodle. The local Moodle IDs currently used by the RAG prototype are:

| Item | Local ID | Type |
|---|---:|---|
| AI Foundations course | `course_id = 2` | Course |
| AI Foundations - RAG Lab Reference PDF | `cmid = 10` | File resource |
| AI Foundations - Module 1 Video subtitles | `cmid = 9` | Page |

These are database-specific IDs; re-check them on a fresh install or restored site. The chatbot launcher appears on the AI Foundations course homepage and activity view pages for logged-in, actively enrolled users with the plugin capability and access to at least one current indexed activity. A local test learner named `ai-course-student` has been created in the current Moodle database and enrolled in AI Foundations. That account is not created by the Docker build or by this repository, and its password is intentionally not stored in Git.

Follow [automated indexing setup and operations](tools/README.md) to install/upgrade the plugin, select courses, and enable scheduled runs. The manual source workflow remains documented there as a fallback.

## Requirements

- An Ubuntu 24.04 EC2 instance with a public IPv4 address and Docker Engine plus the Docker Compose plugin.
- A DNS name with an `A` record pointing to the instance. Do not start the public deployment until DNS resolves to it.
- An EC2 security group allowing inbound TCP 80 and 443. Restrict SSH (TCP 22) to your own IP. Do not open the database port.
- Enough disk space for the Moodle image, database, and uploaded course files.
- A separate, always-on machine running the configured models if cloud chat and indexing are needed. A Cloudflare Tunnel can connect it to EC2 without exposing the model host's changing IP or opening inbound ports.

## Configure and launch

On the instance, clone this repository and enter its directory:

```sh
git clone https://github.com/mehtaaditya/moodle-docker-ec2.git
cd moodle-docker-ec2
cp .env.example .env
```

Edit `.env`: set `SITE_DOMAIN` to the DNS name, replace both database passwords with different, long random values, set a random `RAG_API_TOKEN` (for example, `openssl rand -hex 32`), and configure `OLLAMA_URL` plus `OLLAMA_AUTH_HEADERS_JSON` as described below. Keep `.env` private; it is ignored by Git.

Build and start Moodle and Caddy:

```sh
docker compose up -d --build
docker compose ps
docker compose logs -f caddy moodle
```

Visit `https://<your-domain>` and complete Moodle's first-run setup. On the first admin page load, Moodle will detect and install the included Steadyframe Academy theme. Then select **Site administration > Appearance > Themes > Theme selector** and apply **Steadyframe Academy**. Caddy is included in the Compose stack and obtains and renews the TLS certificate automatically. The DNS record must resolve publicly, and ports 80 and 443 must be reachable for certificate issuance. Caddy's certificates and configuration are stored in named volumes.

The cloud default starts Moodle, MariaDB, Caddy, Qdrant, and the private RAG API. It does not start or download Ollama. Before enabling the chatbot, configure the authenticated model tunnel described in the next section, then export/chunk/import the course sources as described in [RAG source preparation and permissions](tools/README.md):

The current local Moodle database is not copied by `git clone`. For a fresh cloud Moodle, back up AI Foundations from Moodle and restore it in the cloud, then enable the course and run indexing there. Moodle course/activity IDs and Qdrant vectors are deployment-specific; reindex the restored course rather than assuming the local Qdrant collection is present.

After completing setup, start Moodle's scheduled task runner:

```sh
docker compose --profile cron up -d cron
```

### Connect EC2 to the existing model host

The project currently configures `qwen3:1.7b` for chat and `nomic-embed-text` for embeddings. The RAG API speaks the Ollama HTTP API; it does not switch to a different model provider. A changing home IP is not a problem when the model host initiates an outbound tunnel connection.

Recommended Cloudflare Tunnel setup:

1. On the machine that runs the local Ollama service, start the `local-model` profile and confirm the model tags with `ollama list`; inspect exact metadata with `ollama show qwen3:1.7b` and `ollama show nomic-embed-text`. The service publishes port `11434` to `127.0.0.1` only; do not change this to `0.0.0.0` or forward that port on your router. The repository records these configured IDs, but not a verified local model digest.
2. Create a named [Cloudflare Tunnel](https://developers.cloudflare.com/tunnel/) and configure its public hostname (for example, `ollama.example.com`) to route to `http://localhost:11434` on the model host. Run `cloudflared` on that host; the tunnel uses outbound connections, so it reconnects after IP changes and needs no inbound router rule.
3. Protect that hostname with a Cloudflare Access application and a Service Auth policy. Create a [service token](https://developers.cloudflare.com/cloudflare-one/access-controls/service-credentials/service-tokens/) for the EC2 RAG API. Do not rely on the hostname or an obscure URL as authentication; Ollama itself does not authenticate incoming requests.
4. On EC2, set these values in the private `.env` file:

   ```dotenv
   OLLAMA_URL=https://ollama.example.com
   OLLAMA_AUTH_HEADERS_JSON='{"CF-Access-Client-Id":"<client-id>","CF-Access-Client-Secret":"<client-secret>"}'
   OLLAMA_CHAT_MODEL=qwen3:1.7b
   OLLAMA_EMBED_MODEL=nomic-embed-text
   ```

   The API forwards these headers only to the configured model endpoint. Keep the service-token values separate from `RAG_API_TOKEN`, rotate them if exposed, and never commit `.env`.
5. On EC2, run `docker compose up -d --build rag-api`; verify the tunnel and Access policy before indexing the restored course. The service health endpoint checks process liveness, not model availability; a model request will return an explicit error if the tunnel or token is invalid.

Cloudflare Tunnel avoids publishing the model machine's public IP and requires no inbound port. Cloudflare terminates the public HTTPS connection; requests are then forwarded through its tunnel to the model host. If you use ngrok or another tunnel instead, configure equivalent HTTPS and request authentication that accepts the headers set in `OLLAMA_AUTH_HEADERS_JSON`. Never expose port `11434` directly to the internet.

MariaDB remains on EC2, reachable only by the Moodle and RAG containers on Compose's private backend network. Do not route it through a public Cloudflare hostname or open TCP 3306; the model tunnel is the only service connection that leaves the EC2 stack.

Audio/video files without matching VTT/SRT captions are transcribed by faster-whisper in the EC2 RAG API container. For a resource-constrained instance, prefer providing captions with the media or exclude uncaptioned media so first-run indexing does not need to download and run the Whisper model on EC2.

To install the included theme on an already configured instance, rebuild the Moodle image and run Moodle's upgrade step before selecting the theme:

```sh
docker compose up -d --build moodle
docker compose exec --user www-data moodle php admin/cli/upgrade.php --non-interactive
docker compose exec --user www-data moodle php admin/cli/purge_caches.php
```

## Operations

```sh
docker compose logs -f moodle
docker compose pull db caddy
docker compose up -d --build
```

The database, Moodle uploads, and Caddy certificates survive container replacement in named volumes. Back up `dbdata` and `moodledata` together before upgrades or other maintenance. Store backups outside this instance; a Docker volume is not a backup.

For an update, first take and verify a backup, then update the Moodle version in both build-argument entries in `docker-compose.yml`, rebuild the image, and follow Moodle's supported upgrade path. Do not remove the named volumes when replacing containers.

## Course cover artwork

Original cover images for AI Foundations, IT Security, and Finance are in `assets/course-covers/`. The matching covers have been uploaded to the local Moodle courses. Course records and uploaded images are stored in Moodle's persistent data, not baked into the Docker image; upload the matching PNG under each course's **Settings > Course image** on a fresh instance.

## Security notes

- The database is not published to the host or internet; only Caddy publishes ports 80 and 443.
- Use HTTPS for the Moodle site URL. Caddy redirects HTTP to HTTPS and Moodle is configured to trust the TLS-terminating reverse proxy and use secure, HttpOnly, SameSite=Lax session cookies.
- Never commit `.env`, private keys, or backups. The supplied `.env.example` contains placeholders only.
- Pin and review image versions before upgrading. Keep the operating system, Docker, Moodle, and database patched.

Moodle is distributed under the GNU GPL. Review the official Moodle installation and upgrade documentation before production use.
