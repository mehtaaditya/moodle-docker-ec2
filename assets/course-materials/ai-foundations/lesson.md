---
content_id: AF101-LESSON
course: AI Foundations
module: 1
version: 1.0
language: en
content_type: lesson
chunking: one section per heading
---

# AI Foundations: From examples to useful answers

## AF101-01 Learning goals
After this lesson, learners can explain the difference between artificial intelligence, machine learning, and generative AI; trace a simple AI workflow; describe why an AI answer can be wrong; and explain how retrieval-augmented generation (RAG) grounds an answer in provided documents.

## AF101-02 What AI means
Artificial intelligence (AI) is a broad name for computer systems designed to perform tasks associated with human abilities, such as recognizing patterns, understanding language, making predictions, or generating content. AI is not a single technique and does not imply human-like understanding.

Machine learning (ML) is one way to build AI. A model learns statistical patterns from examples rather than following only hand-written rules. During training, an algorithm adjusts model parameters to reduce errors on training examples. The trained model can then estimate an output for new input. Its output is a prediction based on learned patterns, not a guarantee.

Generative AI refers to models that produce new content, such as text, images, audio, or code. A language model generates text by estimating likely next tokens from its input and previous tokens. Fluent wording can make an answer sound certain even when its facts are unsupported.

## AF101-03 A basic AI workflow
A practical workflow has five parts: (1) define the task and success measure; (2) collect and prepare suitable data; (3) choose or train a model; (4) evaluate it on examples it did not train on; and (5) deploy it with monitoring and a way for people to review failures. The task and data shape what the model can do. Poor, incomplete, or unrepresentative data can lead to poor results.

For a generative AI assistant, the workflow also includes instructions and context. A prompt tells the model what to do. Context supplies information it should use. The model produces a response, which may still need checking.

## AF101-04 Limits, errors, and responsible use
A model can make an incorrect prediction, miss important context, reflect biases in its data, or produce plausible but false text. These are reasons to evaluate outputs and keep a human involved when the consequences are important. Do not send personal, confidential, or sensitive information to a service unless its data handling has been approved for that information. Use only data you have permission to use.

A useful review asks: Is the answer supported by evidence? Does it answer the actual question? What happens if it is wrong? Is a person required to approve the result? Record uncertainty instead of presenting a guess as fact.

## AF101-05 What RAG does
Retrieval-augmented generation (RAG) combines document search with a generative model. First, an application splits approved documents into passages and stores searchable representations of those passages. When a user asks a question, the application retrieves passages that appear relevant. It then sends the question and selected passages to a language model, which drafts an answer using that context.

RAG can make an answer more grounded in a supplied knowledge collection, but it does not guarantee truth. Retrieval can miss the right passage, documents can be outdated or contradictory, and the model can misread the retrieved text. A useful RAG answer should identify its supporting source and say when the available material does not answer the question.

For RAG preparation, keep each passage focused on one idea. Preserve the heading, course/module name, content ID, version, and source. Avoid mixing unrelated topics into one chunk. Remove private learner data and content that the course team is not allowed to distribute.

## AF101-06 Key terms
Artificial intelligence: A broad field of systems performing tasks such as prediction, recognition, or content generation.
Machine learning: A way to build systems that learn statistical patterns from examples.
Model: A computational representation that maps input to an estimated output.
Training data: Examples used to fit a model.
Generative AI: AI that creates content in response to input.
Prompt: Instructions or input provided to a generative model.
RAG: A system that retrieves relevant document passages and supplies them as context for generation.
Evaluation: Checking model performance against defined criteria and examples.

## AF101-07 Knowledge check
1. Is machine learning the same thing as all AI? 2. Why can a fluent AI answer still be wrong? 3. Name the two core steps RAG combines. 4. Why should a RAG passage retain its heading and source metadata?

Suggested answers: 1. No; ML is one approach within AI. 2. Fluency is not evidence; the model may generate unsupported text. 3. Retrieval of relevant material and generation using that material as context. 4. Metadata helps people and retrieval systems interpret, filter, attribute, and update the passage.
