# 8. Business Logic Documentation

## Business Modules

This application has **two primary business modules** and one supporting module. It does **not** include payment, wallet, merchant, or CRM modules.

---

## Module 1: AI Agent Orchestration

### Purpose

Orchestrate multi-turn LLM interactions with tool execution to answer weather questions conversationally.

### Workflow

```mermaid
flowchart TD
    A[Receive user message] --> B[Store in conversations]
    B --> C[Build message array]
    C --> D[Call OpenAI with tools]
    D --> E{tool_calls?}
    E -->|Yes| F[Execute each tool]
    F --> G[Append tool results]
    G --> D
    E -->|No| H[Extract answer text]
    H --> I[Store assistant message]
    I --> J[Return ChatResponseDTO]
```

### Database Interactions

- **Write:** `conversations` — user message at start, assistant message at end.
- **Read:** Last 20 messages for `session_id` (configurable in repository).

### External Integrations

- OpenAI Chat Completions API (`/v1/chat/completions`)

### Validation Logic

- Message length 1–2000 characters.
- Optional UUID `session_id`.

### Business Rules

| Rule | Implementation |
|------|----------------|
| Always use tools for factual weather | System prompt in `AgentService` |
| Max tool loop iterations | `MAX_TOOL_ITERATIONS = 10` |
| Celsius units | System prompt + OpenWeather `units=metric` |
| Multi-city comparison | Multiple `get_weather` calls; markdown table in response |
| History limit | 20 messages per session in repository |

---

## Module 2: Weather Data Acquisition

### Purpose

Fetch and normalize current weather and 5-day forecast from OpenWeatherMap.

### Workflow

1. Receive location string.
2. Call `/weather` for current conditions → `CurrentWeatherDTO`.
3. Call `/forecast` for forecast list → aggregate by day → `ForecastWeatherDTO`.
4. Combine in `getWeatherSummary()` for tool consumption.

### Database Interactions

None — stateless external API calls.

### External Integrations

- `GET https://api.openweathermap.org/data/2.5/weather`
- `GET https://api.openweathermap.org/data/2.5/forecast`

### Validation Logic

- Location must be non-empty (enforced in `WeatherTool`).
- OpenWeatherMap validates city existence (404 → `LocationNotFoundException`).

### Business Rules

| Rule | Implementation |
|------|----------------|
| Metric units | `units=metric` query param |
| Forecast horizon | Up to 5 days (`array_slice` after aggregation) |
| Daily aggregation | Min/max temp, max precipitation probability per day |
| Retry on transient failure | HTTP retry 2 times, 200ms delay |

---

## Module 3: Conversation Persistence

### Purpose

Enable multi-turn chat by storing prior user/assistant messages per session.

### Workflow

1. On each chat request, load history ordered by `id`.
2. Exclude duplicate current user message when building OpenAI context.
3. Append system prompt + history + current user message.

### Database Interactions

- `INSERT` into `conversations`
- `SELECT` WHERE `session_id` ORDER BY `id` LIMIT 20

### Limitations

- Tool messages and raw OpenAI responses are **not** stored.
- Only `user` and `assistant` roles persisted.

---

# 9. Service Layer Documentation

## Service Interaction Diagram

```mermaid
flowchart LR
    AgentService --> OpenAIService
    AgentService --> ConversationRepository
    AgentService --> WeatherTool
    WeatherTool --> WeatherService
    ConversationRepository --> Conversation Model
```

---

## `AgentService`

**Path:** `app/Services/AI/AgentService.php`

| Aspect | Detail |
|--------|--------|
| **Responsibilities** | Agent loop, message assembly, tool dispatch, conversation persistence |
| **Inputs** | `string $sessionId`, `string $userMessage` |
| **Outputs** | `ChatResponseDTO` (`answer`, `sessionId`) |
| **Dependencies** | `OpenAIService`, `ConversationRepositoryInterface`, `iterable<ToolInterface>` |
| **Business rules** | System prompt, max 10 tool iterations, skip duplicate user msg in history |

### Key Methods

| Method | Visibility | Description |
|--------|------------|-------------|
| `chat()` | public | Main entry point |
| `buildMessages()` | private | Assembles OpenAI message array |
| `executeTool()` | private | JSON-decode args, invoke tool, handle errors |
| `getToolDefinitions()` | private | Collects OpenAI tool schemas |
| `getToolMap()` | private | Name → tool instance map |

---

## `OpenAIService`

**Path:** `app/Services/AI/OpenAIService.php`

| Aspect | Detail |
|--------|--------|
| **Responsibilities** | HTTP communication with OpenAI Chat Completions |
| **Inputs** | `array $messages`, optional `array $tools` |
| **Outputs** | Assistant message array (`content`, optional `tool_calls`) |
| **Dependencies** | Laravel `Http` facade, `config('services.openai.*')` |
| **Business rules** | Maps `insufficient_quota`, `rate_limit_exceeded`, `invalid_api_key` to user-friendly errors |

### Error Mapping

| OpenAI Code | HTTP Status Returned | User Message Theme |
|-------------|---------------------|-------------------|
| `insufficient_quota` | 402 | Billing/credits needed |
| `rate_limit_exceeded` | 429 | Wait and retry |
| `invalid_api_key` | 401 | Check `.env` |

---

## `WeatherService`

**Path:** `app/Services/Weather/WeatherService.php`

| Aspect | Detail |
|--------|--------|
| **Responsibilities** | OpenWeatherMap API client, DTO mapping, forecast aggregation |
| **Inputs** | `string $location` |
| **Outputs** | `CurrentWeatherDTO`, `ForecastWeatherDTO`, or combined array |
| **Dependencies** | Laravel `Http`, `config('services.openweather.*')` |
| **Business rules** | 10s timeout, 2 retries, 404 → location not found, 429 → rate limit |

### Public Methods

| Method | Returns |
|--------|---------|
| `getCurrentWeather($location)` | `CurrentWeatherDTO` |
| `getForecast($location)` | `ForecastWeatherDTO` |
| `getWeatherSummary($location)` | `array{current, forecast}` |

---

## `WeatherTool`

**Path:** `app/Services/AI/Tools/WeatherTool.php`

| Aspect | Detail |
|--------|--------|
| **Responsibilities** | OpenAI tool `get_weather` — schema + execution |
| **Inputs** | `array $arguments` with `location` key |
| **Outputs** | JSON string (weather data or error object) |
| **Dependencies** | `WeatherService` |
| **Business rules** | Weather failures become JSON errors for LLM (non-fatal to HTTP request) |

---

# 10. Repository Layer Documentation

## `ConversationRepository`

**Path:** `app/Repositories/ConversationRepository.php`  
**Interface:** `App\Contracts\Repositories\ConversationRepositoryInterface`

### Why It Exists

- Decouples `AgentService` from Eloquent.
- Enables testing with in-memory fake repository.
- Single place to change history retrieval strategy (pagination, caching).

### Queries Handled

| Method | SQL Pattern |
|--------|-------------|
| `store()` | `INSERT INTO conversations` |
| `getHistoryForSession()` | `SELECT role, content WHERE session_id = ? ORDER BY id LIMIT ?` |

### Performance Considerations

- **Index on `session_id`** — critical for history lookups.
- **LIMIT 20** — prevents unbounded context growth (reduces OpenAI token cost).
- **No eager loading** — single table, no relations.

### Future Optimizations

- Archive old sessions to cold storage.
- Store compressed JSON blobs per session instead of per-message rows.
- Redis cache for hot sessions.

### Reusability Benefits

Any future feature needing chat history (admin UI, analytics) uses the same interface.

---

# 11. Queue & Background Jobs

## Current State: **Not Used for Business Logic**

### What Exists (Laravel Defaults)

| Component | Location | Purpose |
|-----------|----------|---------|
| `jobs` table | migration | Database queue driver |
| `config/queue.php` | config | `QUEUE_CONNECTION=database` |
| `composer dev` script | `composer.json` | Runs `queue:listen` alongside serve |

### Custom Jobs

**None.** No classes in `app/Jobs/`.

### Recommended Future Jobs

| Job | Trigger | Purpose |
|-----|---------|---------|
| `ProcessChatRequest` | POST /api/chat | Async agent loop |
| `PruneOldConversations` | Scheduler | GDPR / storage cleanup |
| `CacheWeatherForCity` | After tool call | Reduce OpenWeatherMap usage |

### Failure Handling (Framework Default)

- `tries` configurable per job
- Failed jobs → `failed_jobs` table (if migration published)

### Execution Flow (If Async Were Added)

```mermaid
sequenceDiagram
    participant API
    participant Queue
    participant Worker
    participant Agent

    API->>Queue: dispatch ProcessChatRequest
    API-->>Client: 202 Accepted + job_id
    Worker->>Agent: chat()
    Agent-->>Worker: result
    Worker->>DB: store result / notify client
```

---

# 12. Events & Listeners

## Current State: **None**

No custom events in `app/Events/` or listeners in `app/Listeners/`.

### Suggested Events (Future)

| Event | Listener | Business Purpose |
|-------|----------|------------------|
| `ChatMessageReceived` | `LogChatAnalytics` | Usage metrics |
| `WeatherToolExecuted` | `CacheWeatherResult` | Performance |
| `OpenAIQuotaExceeded` | `NotifyAdmin` | Operations alert |

### Dispatch Flow (Conceptual)

```mermaid
flowchart LR
    AgentService -->|event| ChatMessageReceived
    ChatMessageReceived --> LogChatAnalytics
    ChatMessageReceived --> UpdateMetrics
```

---

# 13. Third-Party Integrations

## Integration 1: OpenAI

| Aspect | Detail |
|--------|--------|
| **Purpose** | Natural language understanding, tool-calling decisions, final responses |
| **Service class** | `OpenAIService` |
| **Authentication** | Bearer token via `Http::withToken($apiKey)` |
| **Endpoint** | `POST https://api.openai.com/v1/chat/completions` |
| **Model** | `gpt-4o-mini` (configurable via `OPENAI_MODEL`) |
| **Timeout** | 60 seconds (configurable) |

### Request Flow

```mermaid
sequenceDiagram
    participant AS as AgentService
    participant OAI as OpenAIService
    participant API as OpenAI API

    AS->>OAI: chat(messages, tools)
    OAI->>API: POST /v1/chat/completions
    API-->>OAI: choices[0].message
    OAI-->>AS: message (content or tool_calls)
```

### Response Handling

- Success: extract `choices[0].message`
- Failure: parse `error.code`, log, throw `AgentException`

### Failure Handling

| Failure | Action |
|---------|--------|
| Connection timeout | `AgentException` 504 |
| Quota exceeded | `AgentException` 402 |
| Invalid key | `AgentException` 401 |
| Empty choices | `AgentException` 502 |

### Retry Strategy

**None at service level** — single attempt per `chat()` call. Agent loop may call OpenAI multiple times per user request.

---

## Integration 2: OpenWeatherMap

| Aspect | Detail |
|--------|--------|
| **Purpose** | Current weather + 5-day/3-hour forecast |
| **Service class** | `WeatherService` |
| **Authentication** | Query parameter `appid=API_KEY` |
| **Base URL** | `https://api.openweathermap.org/data/2.5` |
| **Timeout** | 10 seconds (configurable) |

### Endpoints Used

| Endpoint | Method | Data |
|----------|--------|------|
| `/weather` | GET | Current conditions |
| `/forecast` | GET | 5-day forecast (3-hour steps) |

### Request Flow

```mermaid
sequenceDiagram
    participant WT as WeatherTool
    participant WS as WeatherService
    participant OWM as OpenWeatherMap

    WT->>WS: getWeatherSummary(location)
    WS->>OWM: GET /weather?q=location
    OWM-->>WS: current JSON
    WS->>OWM: GET /forecast?q=location
    OWM-->>WS: forecast JSON
    WS-->>WT: normalized array
```

### Failure Handling

| HTTP Status | Exception | Tool Behavior |
|-------------|-----------|---------------|
| 404 | `LocationNotFoundException` | JSON error to LLM |
| 429 | `WeatherApiException` | JSON error to LLM |
| 5xx | `WeatherApiException` | JSON error to LLM |
| Timeout | `WeatherApiException` 504 | JSON error to LLM |

### Retry Strategy

`Http::retry(2, 200, throw: false)` — 2 retries, 200ms between attempts.

---

## Integrations Not Present

- Payment gateways
- SMS providers
- Email (config only, `MAIL_MAILER=log`)
- Webhooks (inbound/outbound)
