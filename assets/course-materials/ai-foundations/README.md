# AI Foundations course pack

A starter lesson for the Moodle **AI Foundations** course, authored as version 1.0. The content introduces AI/ML, generative models, evaluation, and retrieval-augmented generation (RAG). It is educational material, not a certification or legal/compliance guide.

## Contents
- `lesson.md`: canonical reading with stable section IDs and YAML metadata.
- `activities.md`: learner activities with facilitator notes and answer guidance.
- `video_script.md`: approximately four-minute voiceover script and storyboard.
- `video_lesson.html`: standalone, timed slide-style lesson that can be opened in a browser. It is a video-ready source, not an MP4 or narrated recording.
- `rag_chunks.jsonl`: one curated, metadata-bearing record per lesson/activity/video scene for ingestion experiments.
- `handout.pdf`: printable lesson and activity handout.
- `rag_lab_reference.md` and `rag_lab_reference.pdf`: compact AI/RAG reference with a clearly labeled fictional fact for retrieval testing.
- `build_handout.py`: standard-library PDF builder for regenerating both PDFs from the Markdown sources.

## RAG notes
The Markdown is canonical. Section IDs are stable identifiers; version the content when editing it. JSONL records preserve content ID, section ID, course/module, type, language, version, and text. Index the source Markdown or JSONL, not both, unless duplicate retrieval is intended. Rebuild both PDFs after changing their Markdown sources. The lab schedule and marker in `rag_lab_reference.md` are fictional evaluation fixtures, not real operational details. Review every chunk and remove restricted or learner-identifying data before production ingestion.

## Activity sequence
1. Sort example systems by rules, prediction, or generation.
2. Inspect an answer against an intentionally incomplete source note.
3. Create and peer-test a focused, traceable RAG passage.
4. Complete a short reflection and exit ticket.

## Local Moodle IDs

These IDs are from the current local Moodle database. A fresh install or restored course may assign different IDs. In `/course/view.php?id=2`, the course ID is `2`; for module links, the `id` query parameter is the course-module ID (`cmid`).

| Item | Type | Link | cmid | Module instance ID | Visibility |
|---|---|---|---:|---:|---|
| Announcements | Forum | `/mod/forum/view.php?id=1` | 1 | 1 | Visible |
| Module 1 Reading: From examples to useful answers | Page | `/mod/page/view.php?id=4` | 4 | 1 | Visible |
| Module 1 Activities | Page | `/mod/page/view.php?id=5` | 5 | 2 | Visible |
| Module 1 Video-style lesson (`AI-Foundations-Module-1-Lesson.html`) | Resource | `/mod/resource/view.php?id=6` | 6 | 1 | Visible |
| Module 1 Printable handout (`AI-Foundations-Module-1-Handout.pdf`) | Resource | `/mod/resource/view.php?id=7` | 7 | 2 | Hidden from learners |
| Module 1 Video subtitles | Page | `/mod/page/view.php?id=9` | 9 | 3 | Visible |
| RAG Lab Reference PDF (`AI-Foundations-RAG-Lab-Reference.pdf`) | Resource | `/mod/resource/view.php?id=10` | 10 | 4 | Visible |
