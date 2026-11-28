---
content_id: AF101-VIDEO
course: AI Foundations
module: 1
version: 1.0
language: en
content_type: video_script
runtime_target: 4 minutes
chunking: one scene per heading
---

# Video lesson script: How an AI answer is made

## Scene 1 (0:00-0:35) - A useful question
**Visual:** Title card, then a learner asking a course assistant a question. Highlight “Where did that answer come from?”
**Narration:** “AI can recognize patterns, make predictions, and generate content. But a confident answer is not automatically a correct answer. In this short lesson, we will trace how a generative AI answer is made and how retrieval can ground it in course material.”

## Scene 2 (0:35-1:15) - Patterns and models
**Visual:** Examples flow into a model; a new question flows in and an estimated answer flows out. Label the output “prediction, not guarantee.”
**Narration:** “A machine-learning model learns statistical patterns from examples. A generative language model uses patterns in its input to produce a sequence of words. This can be useful for drafting and explaining. It can also produce plausible details that were never supported by evidence.”

## Scene 3 (1:15-2:05) - Retrieval before generation
**Visual:** Documents split into labeled passages. A question retrieves two passages. The passages and question enter the model; an answer points back to its source.
**Narration:** “Retrieval-augmented generation adds a search step. Approved documents are divided into focused passages and indexed. A question retrieves passages that may help. The model receives those passages with the question and drafts a response grounded in that context.”

## Scene 4 (2:05-2:55) - A small example
**Visual:** Show the Northstar workshop note: two sessions; no dates, venue, price, or certificate information. Beside it, show a response that says these details are not in the note.
**Narration:** “Suppose the course note says a workshop covers spreadsheet skills over two sessions, but gives no date, venue, price, or certificate details. A responsible answer gives the supported facts and says the missing details are unavailable. It does not fill the gaps with a guess.”

## Scene 5 (2:55-3:35) - What can still go wrong?
**Visual:** Retrieval misses a passage; an outdated passage appears; a model misreads a sentence. Put “check source and date” on screen.
**Narration:** “RAG reduces some unsupported answers, but it cannot guarantee truth. Search may miss the right passage, documents may conflict or be outdated, and the model may misread what it found. Keep source titles and dates visible, and check important claims against the original material.”

## Scene 6 (3:35-4:00) - Try it
**Visual:** Three prompts appear: What is supported? What is missing? What would you verify?
**Narration:** “When you review an AI answer, ask: What is supported? What is missing? What would I verify before acting? Clear sources, focused passages, and human judgment make AI-assisted learning more dependable.”

## AF101-VIDEO-CHECK
**On-screen check:** What two steps does RAG combine? **Answer:** retrieval of relevant passages and generation using those passages as context.
