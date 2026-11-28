# AI Foundations course pack

A starter lesson for the Moodle **AI Foundations** course, authored as version 1.0. The content introduces AI/ML, generative models, evaluation, and retrieval-augmented generation (RAG). It is educational material, not a certification or legal/compliance guide.

## Contents
- `lesson.md`: canonical reading with stable section IDs and YAML metadata.
- `activities.md`: learner activities with facilitator notes and answer guidance.
- `video_script.md`: approximately four-minute voiceover script and storyboard.
- `video_lesson.html`: standalone, timed slide-style lesson that can be opened in a browser. It is a video-ready source, not an MP4 or narrated recording.
- `rag_chunks.jsonl`: one curated, metadata-bearing record per lesson/activity/video scene for ingestion experiments.
- `handout.pdf`: printable lesson and activity handout.
- `build_handout.py`: standard-library PDF builder for regenerating the handout from Markdown sources.

## RAG notes
The Markdown is canonical. Section IDs are stable identifiers; version the content when editing it. JSONL records preserve content ID, section ID, course/module, type, language, version, and text. Index the source Markdown or JSONL, not both, unless duplicate retrieval is intended. Rebuild the handout after changing lesson or activity text. Review every chunk and remove restricted or learner-identifying data before production ingestion.

## Activity sequence
1. Sort example systems by rules, prediction, or generation.
2. Inspect an answer against an intentionally incomplete source note.
3. Create and peer-test a focused, traceable RAG passage.
4. Complete a short reflection and exit ticket.
