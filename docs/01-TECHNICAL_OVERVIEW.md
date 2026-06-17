# 1. Executive Summary

## Project Purpose

**Get Weather Updates** is a Laravel 13 API application that exposes an **Agentic AI Weather Assistant**. Users send natural-language questions about weather; an AI agent decides when to call external weather APIs via OpenAI function/tool calling, then returns human-readable answers.

## Business Problem Solved

Traditional weather APIs return structured JSON. End users want conversational answers such as:

- *"Will it rain tomorrow in Mumbai?"*
- *"Compare weather in London, Paris, and Berlin."*

This project bridges **natural language** and **structured weather data** using an LLM orchestration layer, without hard-coding intent parsers for every question type.

## Target Users

| User Type | Use Case |
|-----------|----------|
| Mobile/web app developers | Embed weather Q&A via REST API |
| Internal tools / chatbots | Backend for support or travel assistants |
| Developers learning agentic AI | Reference implementation of tool-calling in Laravel |

## Main Features

1. **Conversational weather Q&A** — Single endpoint accepts free-text questions.
2. **OpenAI tool calling** — Agent autonomously invokes `get_weather` when needed.
3. **Multi-city comparison** — Agent calls the tool per city and synthesizes comparison tables.
4. **Session-based conversation memory** — `session_id` persists chat history in MySQL.
5. **Production-oriented structure** — Service layer, repository pattern, DTOs, DI, custom exceptions.
6. **Resilient external API handling** — Retries, timeouts, mapped errors for OpenAI and OpenWeatherMap.

## High-Level Architecture Overview

```mermaid
flowchart TB
    Client[HTTP Client] --> API[POST /api/chat]
    API --> Controller[AgentController]
    Controller --> Agent[AgentService]
    Agent --> Repo[ConversationRepository]
    Agent --> OpenAI[OpenAIService]
    Agent --> Tools[WeatherTool]
    Tools --> Weather[WeatherService]
    Weather --> OWM[OpenWeatherMap API]
    OpenAI --> OAI[OpenAI Chat Completions API]
    Repo --> DB[(MySQL)]
```

**Request path:** Client → Controller → AgentService → (OpenAI ↔ Tools loop) → JSON response + `X-Session-Id` header.

---

# 2. Technology Stack

## Core Runtime

| Technology | Version | Why Chosen | Benefits | Alternatives |
|------------|---------|------------|----------|--------------|
| **PHP** | 8.3+ | Laravel 13 requirement; modern language features | `readonly` classes, enums, improved performance, strict typing | Node.js, Python (FastAPI), Go |
| **Laravel** | 13.8+ | Mature full-stack PHP framework | HTTP client, DI container, migrations, validation, logging out of the box | Symfony, Lumen (API-only), Slim |
| **MySQL** | 8.x (via XAMPP) | Default Laravel stack; relational chat history | ACID, familiar ops, indexed session lookups | PostgreSQL, SQLite (dev), Redis (ephemeral only) |

## Database & Persistence

| Technology | Role | Why | Benefits | Alternatives |
|------------|------|-----|----------|--------------|
| **MySQL** | Primary datastore | Configured in `.env` (`DB_DATABASE=weather_updates`) | Durable conversation history | PostgreSQL |
| **Eloquent ORM** | Data access | Laravel native | Migrations, models, query builder | Doctrine DBAL, raw PDO |
| **Database cache/jobs tables** | Laravel skeleton | `CACHE_STORE=database`, `QUEUE_CONNECTION=database` | Zero extra infra for dev | Redis, Memcached |

> **Note:** Business logic does not use cache or queues yet; tables exist from Laravel defaults.

## Frontend Technologies

| Technology | Role | Why | Benefits | Alternatives |
|------------|------|-----|----------|--------------|
| **Blade** | Default welcome page only | Laravel default | Simple landing | Inertia, Livewire |
| **Vite 8** | Asset bundler | Laravel 13 default | Fast HMR | Webpack Mix (legacy) |
| **Tailwind CSS 4** | Styling (welcome page) | Laravel 13 starter | Utility-first CSS | Bootstrap |

> **This project is API-first.** The weather assistant is consumed via `POST /api/chat`, not a SPA.

## External APIs

| API | Purpose | Auth | Why | Alternatives |
|-----|---------|------|-----|--------------|
| **OpenAI Chat Completions** | LLM reasoning + tool calling | Bearer token (`OPENAI_API_KEY`) | Industry-standard function calling | Anthropic Claude, Azure OpenAI, local Ollama |
| **OpenWeatherMap 2.5** | Current weather + 5-day forecast | Query param `appid` | Free tier, simple city search | WeatherAPI.com, AccuWeather, Open-Meteo |

## HTTP Client

| Technology | Why | Benefits | Alternatives |
|------------|-----|----------|--------------|
| **Laravel HTTP Client** (Guzzle) | Built-in, testable | Retries, timeouts, token helper | Raw Guzzle, Saloon PHP |

## Queues

| Config | Status |
|--------|--------|
| `QUEUE_CONNECTION=database` | Configured but **no custom jobs** |
| `jobs` table migration | Present (Laravel default) |

**Why not used yet:** Chat is synchronous; agent loop completes in one HTTP request.

**When to add:** Long-running agents, async logging, webhook notifications.

## Cache

| Config | Status |
|--------|--------|
| `CACHE_STORE=database` | Configured but **not used in app code** |

**Future use:** Cache OpenWeatherMap responses per city (TTL 5–15 min) to reduce API cost.

## Search Engines

**Not used.** No Elasticsearch, Meilisearch, or Algolia integration.

## Third-Party Integrations (Active)

1. **OpenAI** — `app/Services/AI/OpenAIService.php`
2. **OpenWeatherMap** — `app/Services/Weather/WeatherService.php`

## Infrastructure (Current)

| Component | Setup |
|-----------|-------|
| Web server | `php artisan serve` (dev) or Apache/Nginx → `public/` |
| Database | MySQL on localhost (XAMPP) |
| Process manager | None (single PHP process in dev) |
| CI/CD | Not configured in repo |
| Containerization | No Dockerfile present |

---

# 3. Complete Folder Structure Analysis

```
get-weather-updates/
├── app/                    # Application code
├── bootstrap/              # Framework bootstrap
├── config/                 # Configuration files
├── database/               # Migrations, seeders, factories
├── docs/                   # This documentation package
├── public/                 # Web root
├── resources/              # Views, raw assets
├── routes/                 # Route definitions
├── storage/                # Logs, cache, sessions (filesystem)
├── tests/                  # PHPUnit tests
├── vendor/                 # Composer dependencies
├── .env                    # Environment secrets (not committed)
├── artisan                 # CLI entry point
├── composer.json           # PHP dependencies
└── package.json            # Node dev dependencies
```

## `app/` — Application Layer

| Path | Purpose | Interactions |
|------|---------|--------------|
| `Contracts/AI/ToolInterface.php` | Contract for agent tools | Implemented by `WeatherTool`; injected into `AgentService` |
| `Contracts/Repositories/ConversationRepositoryInterface.php` | Persistence abstraction | Bound to `ConversationRepository` in `AIServiceProvider` |
| `DTOs/` | Immutable response/value objects | Used by services and controller responses |
| `Exceptions/AI/`, `Exceptions/Weather/` | Domain exceptions with JSON rendering | Thrown by services; rendered for `api/*` routes |
| `Http/Controllers/AgentController.php` | HTTP entry for chat | Delegates to `AgentService` |
| `Http/Requests/ChatRequest.php` | Input validation | Used by controller |
| `Models/Conversation.php` | Eloquent model for chat rows | Used by repository |
| `Models/User.php` | Laravel default user model | **Unused by weather API** |
| `Providers/AIServiceProvider.php` | DI bindings for AI/weather stack | Registered in `bootstrap/providers.php` |
| `Repositories/ConversationRepository.php` | DB access for conversations | Called by `AgentService` |
| `Services/AI/AgentService.php` | Agent orchestration loop | Core business logic |
| `Services/AI/OpenAIService.php` | OpenAI HTTP wrapper | Called by `AgentService` |
| `Services/AI/Tools/WeatherTool.php` | `get_weather` tool | Calls `WeatherService` |
| `Services/Weather/WeatherService.php` | OpenWeatherMap client | External API |

## `bootstrap/`

| File | Purpose |
|------|---------|
| `app.php` | Registers routes (web, api, console), middleware, exception JSON rendering for API |
| `providers.php` | Lists service providers (`AppServiceProvider`, `AIServiceProvider`) |
| `cache/` | Compiled config/routes (generated) |

## `config/`

| File | Relevance |
|------|-----------|
| `services.php` | **OpenAI + OpenWeatherMap** credentials and timeouts |
| `database.php` | MySQL connection |
| `auth.php` | Default Laravel auth (unused by `/api/chat`) |
| `queue.php`, `cache.php`, `session.php` | Framework defaults |

## `database/`

| Path | Purpose |
|------|---------|
| `migrations/2026_06_17_*_create_conversations_table.php` | **App-specific** chat history |
| `migrations/0001_*_create_users_table.php` | Laravel default (users, sessions, password resets) |
| `migrations/0001_*_create_cache_table.php` | Database cache driver |
| `migrations/0001_*_create_jobs_table.php` | Database queue driver |
| `seeders/DatabaseSeeder.php` | Default seeder (no app data) |
| `factories/UserFactory.php` | User factory (unused by API) |

## `public/`

| File | Purpose |
|------|---------|
| `index.php` | Front controller; all HTTP requests enter here |

## `resources/`

| Path | Purpose |
|------|---------|
| `views/welcome.blade.php` | Default Laravel landing page (`GET /`) |
| `css/`, `js/` | Vite-compiled assets (if built) |

## `routes/`

| File | Routes |
|------|--------|
| `api.php` | `POST /api/chat` |
| `web.php` | `GET /` (welcome) |
| `console.php` | Artisan commands (none custom) |

## `storage/`

| Path | Purpose |
|------|---------|
| `logs/laravel.log` | Application and API error logs |
| `framework/` | Cache, sessions, views (filesystem) |

## `tests/`

| File | Status |
|------|--------|
| `Feature/ExampleTest.php` | Laravel placeholder |
| `Unit/ExampleTest.php` | Laravel placeholder |

> **Gap:** No feature tests for `AgentController` or services yet.

---

# 4. Application Architecture

## Patterns Identified

| Pattern | Present? | Where |
|---------|----------|-------|
| **MVC** | Partial | Controller + (no direct Model in controller; repository instead) |
| **Service Layer** | Yes | `AgentService`, `OpenAIService`, `WeatherService` |
| **Repository Pattern** | Yes | `ConversationRepository` + interface |
| **DTO Pattern** | Yes | `ChatResponseDTO`, weather DTOs |
| **Strategy / Plugin (Tools)** | Yes | `ToolInterface` + tagged tools in container |
| **DDD** | Light | Bounded contexts: AI vs Weather; no aggregates/domain events |
| **Event-Driven** | No | No custom events/listeners |

## Why This Architecture

1. **Thin controllers** — HTTP concerns only; testable services hold logic.
2. **Repository for conversations** — Swappable persistence (e.g. Redis later) without touching `AgentService`.
3. **Tool interface** — New capabilities (air quality, geocoding) without modifying agent loop.
4. **DTOs** — Stable API contracts decoupled from OpenAI/OpenWeatherMap response shapes.

## Benefits

- Clear separation of concerns
- Easy to mock `OpenAIService` / `WeatherService` in tests
- Horizontal extension via new tools

## Trade-offs

| Trade-off | Impact |
|-----------|--------|
| Synchronous agent loop | Simple but slow (2+ OpenAI calls per request); blocks HTTP worker |
| No auth on API | Fast to build; **must add before public production** |
| Conversation history as flat rows | Simple schema; no message metadata (tokens, tool calls) stored |
| OpenAI vendor lock-in | Tool calling format is OpenAI-specific |

## Architecture Diagrams

### Layered Architecture

```mermaid
flowchart TB
    subgraph Presentation
        Routes[routes/api.php]
        Controller[AgentController]
        Request[ChatRequest]
    end

    subgraph Application
        Agent[AgentService]
        Tool[WeatherTool]
    end

    subgraph Domain_Services
        OpenAI[OpenAIService]
        Weather[WeatherService]
    end

    subgraph Infrastructure
        Repo[ConversationRepository]
        HTTP[Laravel HTTP Client]
        DB[(MySQL)]
    end

    Routes --> Controller
    Controller --> Request
    Controller --> Agent
    Agent --> OpenAI
    Agent --> Tool
    Agent --> Repo
    Tool --> Weather
    OpenAI --> HTTP
    Weather --> HTTP
    Repo --> DB
```

### Agent Tool-Calling Loop

```mermaid
sequenceDiagram
    participant C as Client
    participant AC as AgentController
    participant AS as AgentService
    participant CR as ConversationRepository
    participant OAI as OpenAIService
    participant WT as WeatherTool
    participant WS as WeatherService

    C->>AC: POST /api/chat {message}
    AC->>AS: chat(sessionId, message)
    AS->>CR: store(user, message)
    AS->>OAI: chat(messages, tools)
    OAI-->>AS: tool_calls [get_weather]
    AS->>WT: execute({location})
    WT->>WS: getWeatherSummary(location)
    WS-->>WT: JSON weather data
    WT-->>AS: tool result string
    AS->>OAI: chat(messages + tool results)
    OAI-->>AS: final content
    AS->>CR: store(assistant, answer)
    AS-->>AC: ChatResponseDTO
    AC-->>C: {answer} + X-Session-Id
```

---

# 5. Database Documentation

## Tables Overview

| Table | App-Critical? | Purpose |
|-------|---------------|---------|
| `conversations` | **Yes** | Chat message history per session |
| `users` | No (skeleton) | Future auth |
| `sessions` | No (skeleton) | Laravel session driver |
| `password_reset_tokens` | No (skeleton) | Password reset |
| `cache` | No (skeleton) | Database cache |
| `jobs` | No (skeleton) | Queue jobs |
| `migrations` | Framework | Migration tracking |

## `conversations` (Application Table)

| Column | Type | Nullable | Purpose |
|--------|------|----------|---------|
| `id` | BIGINT UNSIGNED | No | Primary key, auto-increment |
| `session_id` | UUID (CHAR 36) | No | Groups messages in one chat session |
| `role` | VARCHAR(20) | No | `user` or `assistant` |
| `content` | TEXT | No | Message body |
| `created_at` | TIMESTAMP | Yes | Laravel timestamp |
| `updated_at` | TIMESTAMP | Yes | Laravel timestamp |

**Indexes:** `session_id` (index) — optimizes history lookup.

**Constraints:** No foreign keys; sessions are logical UUIDs, not FK to a `sessions` table.

**Relationships:** None at DB level. Logically: one `session_id` → many conversation rows (1:N).

## `users` (Laravel Default)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT | PK |
| `name`, `email`, `password` | VARCHAR | Standard user fields |
| `email` | UNIQUE | |
| `email_verified_at` | TIMESTAMP | Nullable |

**Relationships (schema only, unused):** `sessions.user_id` → `users.id` (nullable FK index).

## ER Diagram

```mermaid
erDiagram
    CONVERSATIONS {
        bigint id PK
        uuid session_id
        string role
        text content
        timestamp created_at
        timestamp updated_at
    }

    USERS {
        bigint id PK
        string name
        string email UK
        string password
    }

    SESSIONS {
        string id PK
        bigint user_id FK
        text payload
    }

    JOBS {
        bigint id PK
        string queue
        longtext payload
    }

    CACHE {
        string key PK
        mediumtext value
    }
```

## Relationship Summary

| Type | Exists? | Example |
|------|---------|---------|
| One-to-One | No (app tables) | — |
| One-to-Many | Logical only | `session_id` → many `conversations` rows |
| Many-to-Many | No | — |

---

# 6. Authentication & Authorization

## Current State: **Not Implemented for Weather API**

`POST /api/chat` is **public** — no middleware, Sanctum, or JWT.

### What Exists (Laravel Skeleton Only)

| Component | File | Status |
|-----------|------|--------|
| Auth config | `config/auth.php` | Default `web` guard |
| User model | `app/Models/User.php` | Unused |
| Session table | `users` migration | For future web auth |
| CSRF | Web middleware | Applies to `web` routes only, not `api` |

### Recommended Production Auth (Not Built)

```mermaid
flowchart LR
    Client -->|Bearer Token| Sanctum[Laravel Sanctum]
    Sanctum --> Middleware[auth:sanctum]
    Middleware --> AgentController
```

**To add:** `laravel/sanctum`, `auth:sanctum` middleware on `api.php`, API tokens per client.

### Flows Not Applicable

- Login / Registration / Password reset — not implemented
- Roles & Permissions — no Spatie Permission or policies
- Guards — default only
- Policies — none

---

# 7. API Documentation

## Base URL

- Development: `http://127.0.0.1:8000`
- API prefix: `/api`

## Endpoints Summary

| Method | Route | Controller | Auth |
|--------|-------|------------|------|
| GET | `/` | Closure | No |
| GET | `/up` | Health check | No |
| POST | `/api/chat` | `AgentController@chat` | No |

---

## `POST /api/chat`

### Purpose

Send a natural-language weather question; receive an AI-generated answer. Optionally continue a session via `session_id`.

### Controller

`App\Http\Controllers\AgentController::chat`

### Request Headers

| Header | Required | Description |
|--------|----------|-------------|
| `Content-Type` | Yes | `application/json` |
| `Accept` | Recommended | `application/json` |

### Request Body

| Parameter | Type | Required | Validation | Description |
|-----------|------|----------|------------|-------------|
| `message` | string | Yes | `required`, `string`, `min:1`, `max:2000` | User question |
| `session_id` | string (UUID) | No | `nullable`, `uuid` | Continue prior conversation |

### Validation Class

`App\Http\Requests\ChatRequest`

### Business Logic Flow

1. Validate input via `ChatRequest`.
2. Resolve `session_id` from body or generate new UUID.
3. `AgentService::chat()`:
   - Persist user message.
   - Build OpenAI messages (system prompt + history + current message).
   - Loop: call OpenAI with tools → execute tool calls → call OpenAI again until no tools.
   - Persist assistant answer.
4. Return JSON `{ "answer": "..." }` and header `X-Session-Id`.

### Success Response

**Status:** `200 OK`

**Headers:**
```
X-Session-Id: 550e8400-e29b-41d4-a716-446655440000
```

**Body:**
```json
{
  "answer": "Currently in London it is 14°C with light rain. Humidity is 78%."
}
```

### Error Responses

| Status | Cause | Example Body |
|--------|-------|--------------|
| 422 | Validation failed | Laravel validation JSON |
| 401 | Invalid OpenAI key | `{"message": "Invalid OpenAI API key..."}` |
| 402 | OpenAI quota exceeded | `{"message": "OpenAI quota exceeded..."}` |
| 404 | City not found (if propagated) | `{"message": "Location not found: Foo"}` |
| 429 | Rate limit (OpenAI/OpenWeather) | `{"message": "..."}` |
| 500 | Agent/config errors | `{"message": "..."}` |
| 502 | Upstream API failure | `{"message": "..."}` |
| 504 | Timeout | `{"message": "AI service timed out..."}` |

> Weather errors inside tool execution are returned **to the LLM** as JSON errors, not always as HTTP errors — the agent may explain the failure in natural language.

### Sample Requests

**Current weather:**
```bash
curl -X POST http://127.0.0.1:8000/api/chat \
  -H "Content-Type: application/json" \
  -d '{"message": "What is the weather in London?"}'
```

**Forecast:**
```bash
curl -X POST http://127.0.0.1:8000/api/chat \
  -H "Content-Type: application/json" \
  -d '{"message": "Will it rain tomorrow in Paris?"}'
```

**Multi-city comparison:**
```bash
curl -X POST http://127.0.0.1:8000/api/chat \
  -H "Content-Type: application/json" \
  -d '{"message": "Compare weather in London, Paris and Berlin"}'
```

**Continue session:**
```bash
curl -X POST http://127.0.0.1:8000/api/chat \
  -H "Content-Type: application/json" \
  -d '{"message": "What about tomorrow?", "session_id": "550e8400-e29b-41d4-a716-446655440000"}'
```

### Sample Success Response (Comparison)

```json
{
  "answer": "| City | Temperature | Conditions | Humidity | Forecast highlight |\n|------|-------------|------------|----------|--------------------|\n| London | 14°C | Light rain | 78% | Rain likely tomorrow |\n| Paris | 18°C | Partly cloudy | 65% | Dry, mild |"
}
```

---

## `GET /`

Returns Laravel welcome Blade view. Not part of weather API.

## `GET /up`

Laravel health check endpoint for load balancers.
