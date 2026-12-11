# GraphMind – AI Knowledge Graph

Map what you are learning as a graph of connected topics. GraphMind tells you **what to learn first** (prerequisite order), **what to learn next**, tracks your progress, and has an AI assistant that knows your graph.

**Stack:** Vue 3 · Ant Design Vue · force-graph · PHP 8.2 (no framework) · Neo4j (Cypher) · Groq LLM API · PHPUnit

### 🌐 [Live demo → graphmind-rouge.vercel.app](https://graphmind-rouge.vercel.app)

<sub>Hosted on free plans: the first visit after a quiet spell can take about a minute while the server wakes up. AI requests are limited per visitor.</sub>

<p align="center">
  <img src="docs/screenshots/demo.gif" alt="Typing &quot;Machine Learning&quot; into Notes → Graph: the AI builds a connected learning roadmap" width="860">
  <br><em>Type a subject (or paste notes) → the AI builds a connected learning roadmap → review it → add it to your graph.</em>
</p>

## Screenshots

| Your knowledge graph | Notes → Graph (AI) |
| --- | --- |
| ![Knowledge graph with 69 connected topics, colour-coded by progress and connection type](docs/screenshots/main.png) | ![Reviewing an AI-generated Machine Learning roadmap before adding it](docs/screenshots/notes-to-graph.png) |
| **Learning path** – prerequisites in the right order | **AI assistant** – answers using your graph |
| ![Learning path for Async/Await: HTML → JavaScript → ES6+ → Promises → Async/Await, highlighted in the graph](docs/screenshots/learning-path.png) | ![AI assistant explaining what to learn after Async/Await](docs/screenshots/ai-chat.png) |

---

## Features

- **✨ Notes → Graph** – type just a subject ("JavaScript") to get a full beginner-to-advanced roadmap, or paste a syllabus, roadmap or study notes; the AI extracts the topics (with category and difficulty) and the typed connections between them. You review a live preview — new topics glow, topics you already have are reused, not duplicated (even when the AI says "JavaScript Basics" for your "JavaScript") — tick what to keep, and import it in one click. Connections that would break the rules (e.g. a prerequisite loop) are skipped and reported, never half-saved.
- **Typed connections** – topics are linked with a meaning, not just "related":
  | Type | Reads as |
  | --- | --- |
  | `PREREQUISITE_OF` | JavaScript *must be learned before* React |
  | `PART_OF` | Cypher *is part of* Neo4j |
  | `USES` | Laravel *uses* Composer |
  | `ALTERNATIVE_TO` | Vue *is an alternative to* React |
  | `RELATED_TO` | general link |
- **Learning path** – for any topic, every prerequisite (any depth, found with a variable-length Cypher match) in a valid order, computed with **Kahn's topological sort**. Easier topics come first; loops are prevented when connecting.
- **Progress tracking** – mark topics *Not started / Learning / Mastered*; saved in Neo4j. The path shows which steps are ready.
- **What next** – recommendations from the graph: topics this one unlocks first, then related ones, skipping what you have mastered.
- **AI assistant (GraphRAG)** – the chat receives the selected topic's typed connections and your progress as context.
- **AI ideas** – suggests related topics; you choose which to add.
- **Notes, category, difficulty** per topic.

---

## Folder structure

```
GraphMind/
├── backend/
│   ├── public/index.php        ← entry point (CORS + front controller)
│   ├── src/
│   │   ├── App.php             ← wiring + routes
│   │   ├── Domain/             ← RelationType, TopicStatus enums
│   │   ├── Config/             ← .env loader, Neo4j HTTP client
│   │   ├── Http/               ← Request, Response, Router
│   │   ├── Controllers/        ← TopicController, AiController
│   │   ├── Services/           ← TopicService, LearningPathService, AiService, GroqClient
│   │   └── Repositories/       ← GraphRepository interface + Neo4j implementation
│   ├── bin/                    ← setup-neo4j, import-mysql, seed-demo scripts
│   ├── tests/                  ← PHPUnit tests (in-memory graph + fake LLM, no DB needed)
│   └── .env.example            ← copy to .env
├── frontend/src/
│   ├── App.vue                 ← layout and state
│   ├── components/             ← GraphCanvas, TopicPanel, AddTopicCard, ConnectTopicsCard, KnowledgeGraphChat
│   ├── constants.js            ← colours/labels for statuses and connection types
│   └── services/api.js
├── database/schema.sql         ← legacy MySQL schema (v1), used only by the import script
└── start-backend.bat / start-frontend.bat
```

### Design notes
- **Repository pattern** – services depend on the `GraphRepository` interface. The app uses `Neo4jGraphRepository`; tests use an in-memory implementation, so the whole API is tested without a database.
- **Algorithms in plain PHP** – the learning-path order (topological sort) lives in `LearningPathService`, separate from storage, and is unit-tested.
- **AI output is never trusted** – the notes-to-graph reply is validated item by item (names, lengths, relation types, unknown topics, duplicates) and saved only after the user reviews it, through the same rules as manual edits.
- **LLM behind an interface** – `LlmClient` is implemented by `GroqClient`; tests use a fake.
- **Safe errors** – expected errors return JSON with the right status (400/404/409/422/502/503); unexpected errors are logged and return a generic 500.

### Graph model (Neo4j)
```
(:Topic {id, name, nameKey, category, difficulty, status, description, notes})
(:Topic)-[:PREREQUISITE_OF | PART_OF | USES | ALTERNATIVE_TO | RELATED_TO]->(:Topic)
```
Constraints: `Topic.id` unique, `Topic.nameKey` (lower-case name) unique.

---

## Setup (Windows)

1. **Neo4j** – install [Neo4j Desktop](https://neo4j.com/download/), create a database and start it.
2. **Backend settings**
   ```
   cd backend
   copy .env.example .env
   ```
   Edit `backend/.env`: Neo4j password and your Groq API key (https://console.groq.com/keys). `.env` is git-ignored.
3. **Install and prepare the database**
   ```
   composer install
   php bin/setup-neo4j.php   # constraints (safe to re-run)
   php bin/seed-demo.php     # optional: ~40 full-stack + AI topics with real prerequisites
   ```
4. **Start** – double-click `start-backend.bat` (http://localhost:8000) and `start-frontend.bat` (http://localhost:5173).
5. **Tests** – `cd backend && php vendor/bin/phpunit`

Upgrading from the MySQL version? Start MySQL and run `php bin/import-mysql.php` (reads MySQL only; old links become `RELATED_TO`).

---

## Deployment (free tier)

| Part | Service | Settings |
| --- | --- | --- |
| Database | [Neo4j AuraDB Free](https://console.neo4j.io) | — |
| Backend | [Render](https://render.com) Web Service, **Docker**, root directory `backend` | `NEO4J_URL` (`https://<id>.databases.neo4j.io`), `NEO4J_USER`, `NEO4J_PASS`, `NEO4J_DATABASE`, `GROQ_API_KEY`, `GROQ_MODEL`, `ALLOWED_ORIGIN` (the frontend URL), `RATE_LIMIT_AI=20/600`, `RATE_LIMIT_WRITE=60/600`, `TRUST_PROXY=1`; health check `/api/health` |
| Frontend | [Vercel](https://vercel.com), root directory `frontend`, preset Vite | `VITE_API_BASE_URL=https://<render-service>.onrender.com/api` |

Fill the cloud database from your laptop with the credentials file Aura lets you download (keep it outside the repo):

```bash
cd backend
php bin/setup-neo4j.php --aura="path/to/Neo4j-xxxx-Created.txt"
php bin/seed-demo.php   --aura="path/to/Neo4j-xxxx-Created.txt"          # add the demo graph
php bin/seed-demo.php   --aura="path/to/Neo4j-xxxx-Created.txt" --reset  # wipe and re-seed the public demo
```

Test the backend container locally: `docker build -t graphmind-backend backend` then `docker run -p 8000:8000 --env-file backend/.env -e NEO4J_URL=http://host.docker.internal:7474 graphmind-backend`.

---

## API

| Method | URL | Description |
| --- | --- | --- |
| GET | `/api/health` | Health check |
| GET | `/api/graph` | `{topics: [...], relations: [{from, to, type}]}` |
| GET | `/api/relation-types` | Available connection types |
| POST | `/api/topics` | Add — `{"name", "category"?, "difficulty"?, "description"?}` |
| GET | `/api/topics/{id}` | Topic with its connections |
| PATCH | `/api/topics/{id}` | Update — `{"status": "mastered", "notes": "..."}` etc. |
| DELETE | `/api/topics/{id}` | Delete topic and its connections |
| GET | `/api/topics/{id}/learning-path` | Ordered prerequisites with progress |
| GET | `/api/topics/{id}/recommendations` | What to learn next, with reasons |
| POST | `/api/relations` | Connect — `{"from", "to", "type"}` |
| DELETE | `/api/relations?from=&to=&type=` | Remove a connection |
| GET | `/api/ai/suggestion?topic=` | AI 3-step learning suggestion |
| GET | `/api/ai/related?topic=` | 5 AI-suggested related topics |
| POST | `/api/ai/chat` | Chat with the AI, using the selected topic's graph context |
| POST | `/api/ai/notes-to-graph` | Draft topics + connections from notes — `{"notes"}` (nothing saved) |
| POST | `/api/graph/import` | Import a reviewed draft — `{"topics": [{name, ...}], "relations": [{from, to, type}]}` (names, not ids) |

Errors are returned as `{"error": "message"}`.
