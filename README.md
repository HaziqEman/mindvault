# MindVault — Developer Guide

## 1. Project Overview

MindVault is an AI-powered personal knowledge management system.

Users can upload documents such as:
- PDF
- DOCX
- TXT

MindVault processes these documents, extracts their text, divides the text into smaller chunks, generates embeddings and stores them.

Users can then ask questions and retrieve relevant information using semantic search.

### Technology Stack

| Technology | Responsibility |
|---|---|
| React | Frontend / User Interface |
| Tailwind CSS | UI Styling |
| Laravel (PHP) | Backend / API |
| Python (FastAPI) | AI Processing Service |
| Sentence Transformers | Generate Embeddings |
| NumPy (planned) | Numerical operations |
| Database | Store documents, chunks and embeddings |
| PostgreSQL + pgvector (planned) | Efficient vector search |

---

## 2. Project Architecture

```text
MindVault
│
├── resources/
│   ├── js/
│   │   └── app.jsx
│   └── views/
│       └── app.blade.php
│
├── app/
│   ├── Http/
│   │   └── Controllers/
│   │       ├── DocumentController.php
│   │       └── SearchController.php
│   │
│   ├── Models/
│   │   ├── Document.php
│   │   └── DocumentChunk.php
│   │
│   └── Services/
│       ├── DocumentTextExtractor.php
│       ├── TextChunker.php
│       └── EmbeddingService.php
│
├── routes/
│   └── web.php
│
├── database/
│   └── migrations/
│
└── ai-service/
    ├── venv/
    └── main.py
```

---

## 3. What Each File Does

### Frontend

**resources/js/app.jsx**

Responsible for:
- Displaying the MindVault dashboard.
- Allowing users to upload documents.
- Displaying uploaded documents.
- Sending search questions to Laravel.
- Displaying search results.

**resources/views/app.blade.php**

The main HTML page that loads the React application through Laravel Vite.

### Backend Controllers

**app/Http/Controllers/DocumentController.php**

Responsible for document management:
- Validate uploaded files.
- Store original files.
- Call the text extraction service.
- Call the text chunking service.
- Call the embedding service.
- Save document and chunk records.

**app/Http/Controllers/SearchController.php**

Responsible for semantic search:
- Receive the user's question.
- Request an embedding for the question.
- Retrieve stored document chunks.
- Calculate cosine similarity.
- Sort results by similarity.
- Return the top five results.

### Models

**app/Models/Document.php**

Represents an uploaded document in the database.

**app/Models/DocumentChunk.php**

Represents a smaller piece of extracted document text.

Each chunk contains:
- Document ID
- Chunk index
- Text content
- Character count
- Embedding vector

### Services

**app/Services/DocumentTextExtractor.php**

Extracts readable text from:
- PDF
- DOCX
- TXT

**app/Services/TextChunker.php**

Splits extracted text into smaller pieces.

Current settings:
- Chunk size: 1,000 characters
- Overlap: 150 characters

**app/Services/EmbeddingService.php**

Connects Laravel to the Python AI service.

It sends text to Python and receives generated embeddings.

### Python AI Service

**ai-service/main.py**

Responsible for:
- Running the FastAPI application.
- Loading the Sentence Transformers model.
- Receiving text from Laravel.
- Generating embeddings.
- Returning embedding vectors.

Current model: `all-MiniLM-L6-v2`

Embedding dimensions: 384.

---

## 4. Document Upload Process

When a user uploads a PDF, this is what happens:

```text
USER UPLOADS PDF
       |
       v
React: app.jsx
       |
       | POST /documents
       v
DocumentController.php
       |
       v
Validate uploaded file
       |
       v
Store original PDF
       |
       v
DocumentTextExtractor.php
       |
       v
Extract PDF text
       |
       v
TextChunker.php
       |
       v
Split text into chunks
       |
       v
EmbeddingService.php
       |
       | HTTP request
       v
Python: main.py
       |
       v
Sentence Transformers
       |
       v
Generate 384-dimensional embeddings
       |
       v
Return embeddings to Laravel
       |
       v
Save chunks and embeddings
       |
       v
DATABASE
```

**Important:** Laravel coordinates the entire upload process. Python is responsible for generating embeddings.

---

## 5. Semantic Search Process

When a user asks a question:

```text
USER TYPES QUESTION
       |
       v
React: app.jsx
       |
       | POST /search
       v
SearchController.php
       |
       v
EmbeddingService.php
       |
       | Send question to Python
       v
Python: main.py
       |
       v
Generate question embedding
       |
       v
Return 384-dimensional vector
       |
       v
SearchController.php
       |
       v
Retrieve stored document chunks
       |
       v
Calculate cosine similarity
       |
       v
Sort by similarity score
       |
       v
Return top 5 matching chunks
       |
       v
React displays search results
```

**Important distinction:**

- Embedding generation happens in Python.
- Current cosine similarity calculation happens in Laravel/PHP.
- Current search retrieves chunks from the database and compares their embeddings in PHP.

---

## 6. Database Structure

### documents

Stores information about uploaded documents.

| Column | Purpose |
|---|---|
| id | Document ID |
| original_name | Original filename |
| file_path | Stored file location |
| mime_type | File type |
| file_size | File size |
| extracted_text | Extracted document text |
| created_at | Upload date |

### document_chunks

Stores the smaller text pieces.

| Column | Purpose |
|---|---|
| id | Chunk ID |
| document_id | Parent document |
| chunk_index | Position in document |
| content | Chunk text |
| character_count | Number of characters |
| embedding | Vector representation |
| created_at | Creation date |

Relationship:

One document can have many chunks.

One chunk belongs to one document.

---

## 7. API Endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /documents | Retrieve uploaded documents |
| POST | /documents | Upload a document |
| DELETE | /documents/{id} | Delete a document |
| POST | /search | Perform semantic search |
| GET | / | Python service health check |
| POST | /embed | Generate embeddings |

Note: Laravel endpoints and Python endpoints run on different ports.

---

## 8. Running MindVault Locally

Open three VS Code terminals.

### Terminal 1 — Laravel

From the main project folder:

```bash
php artisan serve --port=8001
```

Address: http://127.0.0.1:8001

### Terminal 2 — React / Vite

From the main project folder:

```bash
npm run dev
```

Vite normally runs on port 5173.

### Terminal 3 — Python

From the ai-service folder:

```powershell
 cd C:\Users\haziq\mindvault\ai-service
.\venv\Scripts\Activate.ps1

uvicorn main:app --reload --port 8002
```

Python API: http://127.0.0.1:8002

Swagger documentation: http://127.0.0.1:8002/docs

---

## 9. Current Development Progress

| Feature | Status |
|---|---|
| Laravel project setup | Completed |
| React integration | Completed |
| Dashboard interface | Completed |
| Document upload | Implemented |
| Document database storage | Implemented |
| PDF/DOCX/TXT extraction | Implemented |
| Text chunking | Implemented |
| Python AI service | Implemented |
| Embedding generation | Implemented |
| Store embeddings | Implemented |
| Cosine similarity | Implemented |
| Semantic search endpoint | Tested successfully |
| React semantic search interface | Upcoming |
| RAG / AI Chat | Upcoming |
| PostgreSQL + pgvector | Future improvement |

---

## 10. Important Development Rule

Keep responsibilities separated.

- React handles the user interface.
- Laravel handles application logic and database operations.
- Python handles AI processing.
- NumPy can be introduced for numerical operations when needed.
- Pandas can be introduced for future data analysis features.
- pgvector can eventually handle efficient vector retrieval.

Avoid introducing unnecessary libraries or changing the existing architecture unless a feature genuinely requires it.

What happens when a user uploads a PDF? Section 4.
Where are embeddings generated? Section 3, main.py.
Where does text extraction happen? DocumentTextExtractor.php.
Where does chunking happen? TextChunker.php.
Where does semantic search happen? SearchController.php.
Where is the Laravel–Python connection? EmbeddingService.php.

When the user clicks Search:
1. React reads the question from search.
2. React sends it to Laravel's /search.
3. Laravel calls Python to generate the question embedding.
4. Laravel compares it with stored embeddings.
5. Laravel returns five matching chunks.
6. React saves those results in searchResults.

Pressing Enter now triggers semantic search.
Clicking Search triggers semantic search.
The button displays Searching... while waiting for Python and Laravel.
The button is disabled if the input is empty or a search is already running.

### Completed: Semantic Search

- Connected React search interface to Laravel.
- Created semantic search API using SearchController.
- Generated query embeddings using Sentence Transformers.
- Implemented cosine similarity in PHP.
- Retrieved and ranked the top 5 matching document chunks.
- Displayed search results in the React dashboard.

Status: Working and tested.

### Completed: Search Improvements

- Added cosine similarity threshold (0.30).
- Filtered out irrelevant document chunks.
- Added search loading state.
- Added search error handling.
- Added no-results message.
- Tested relevant and unrelated search queries.

Status: Implemented and tested.

File	Changes
SearchController.php	Added similarity threshold and result filtering
resources/js/app.jsx	Added no-results state and UI
README.md	Updated development progress

**Update this guide whenever a new major feature, service, or database component is introduced.**


---

## Deploying the Portfolio Demo on Render (Free Tier)

MindVault ships with a read-only **Portfolio Demo Mode** (`APP_DEMO_MODE=true`), an idempotent zero-PII `DemoDataSeeder`, and a single-container `Dockerfile` + `render.yaml` Blueprint designed for Render's free tier (no GPU or Python container required).

### 1. Deploy 24/7 Demo Mode
1. Push this repository to GitHub.
2. In Render, choose **New → Blueprint** and select the repo (`render.yaml` configures all environment variables automatically).
3. On boot, `docker/entrypoint.sh` creates the SQLite database, runs migrations, seeds the sample documents, Knowledge Graph entities/relationships, and example chats via `DemoDataSeeder`, and starts the app.
4. While `OLLAMA_URL` is empty:
   - Header badge shows **Demo Mode · Local AI Offline**.
   - Hybrid Search, Knowledge Graph (filters, BFS Path Finder, hop exploration), and pre-saved conversations all work 24/7.
   - AI Chat falls back cleanly to **Retrieval + Knowledge Graph demo mode** (returning matched entities and cited document excerpts instead of timing out).
   - Document uploads, document deletes, and conversation deletes are hidden in the UI and return HTTP `403` on the backend.

### 2. Connect Your Local Ollama for a Live Demo
When presenting MindVault live (e.g., during an interview):
1. Start Ollama locally (`ollama serve`) with `qwen3.5:4b`.
2. Expose port `11434` temporarily with Cloudflare Tunnel:
   ```sh
   cloudflared tunnel --url http://127.0.0.1:11434
   ```
3. Copy the generated `https://*.trycloudflare.com` URL into the `OLLAMA_URL` environment variable in Render and let the service redeploy.
4. The header badge switches to **Local AI: Online (qwen3.5:4b)** and AI Chat generates full live answers using Hybrid GraphRAG + Conversation History.
5. Clear `OLLAMA_URL` after the demo to return to 24/7 offline demo mode.
