# 19. Project Ownership Summary

## Why Was This Project Built?

To demonstrate a **production-style agentic AI pattern in Laravel**: an LLM that reasons about user intent, calls structured tools (weather API), and returns conversational answers — including multi-city comparisons — without hard-coding every query type.

It solves the gap between **raw weather APIs** (JSON for developers) and **end-user questions** (natural language).

---

## Hardest Technical Challenges

| Challenge | Why It's Hard |
|-----------|---------------|
| **Agent loop orchestration** | Multiple round-trips to OpenAI; must handle `tool_calls`, append results, terminate correctly |
| **Error semantics across layers** | OpenAI 429 can mean quota OR rate limit; weather errors must not always fail HTTP |
| **Conversation context management** | Rebuilding OpenAI messages from DB without duplicating or leaking tool internals |
| **Multi-city comparisons** | Relies on LLM calling tools N times reliably within iteration cap |
| **External API cost & latency** | 2+ OpenAI + 2 OpenWeather calls per tool invocation — synchronous and expensive |

---

## Key Design Decisions

| Decision | Rationale | Trade-off |
|----------|-----------|-----------|
| Laravel HTTP Client vs OpenAI SDK | Fewer dependencies, full control | Manual error mapping |
| Repository only for conversations | Most likely persistence change | Weather stays in service |
| Tool interface + container tags | Extensible tools | Slight DI complexity |
| Sync agent in request cycle | Simplest MVP | Poor latency under load |
| `session_id` UUID in header/body | Stateless API servers | No user binding |
| Store user/assistant only | Simple schema | Incomplete audit trail |
| `gpt-4o-mini` default | Cost vs quality balance | May struggle on complex reasoning |

---

## Trade-offs Summary

```
Simplicity ◄────────────────────────────► Scalability
     ↑                                           ↑
 Current architecture                    Queue + cache + auth

Cost ◄──────────────────────────────────► Quality
     ↑                                           ↑
 gpt-4o-mini + no cache                    gpt-4o + caching
```

---

## How Would You Scale to 1M Users?

### Phase 1 — Immediate (0–10K DAU)
1. Add **Sanctum API auth** + per-token rate limits.
2. **Cache weather** responses (Redis, 10-min TTL).
3. Add **`throttle` middleware** on `/api/chat`.
4. **Feature tests** with mocked HTTP.

### Phase 2 — Growth (10K–100K DAU)
1. Move agent processing to **queue workers**; return job ID or use WebSockets.
2. **Redis** for cache + queue driver.
3. MySQL **read replica** for history reads.
4. **OpenAI retry** with exponential backoff.
5. Monitor tokens/cost per session (metrics).

### Phase 3 — Scale (100K–1M DAU)
1. Horizontal **PHP-FPM autoscaling** (Kubernetes/ECS).
2. **Partition `conversations`** table by month.
3. **Regional deployments** with geo-routed weather cache.
4. Consider **Azure OpenAI** or multi-provider fallback.
5. API gateway (Kong/AWS API Gateway) for global rate limits and billing.

### Target Architecture at 1M Users

```mermaid
flowchart TB
    Users --> CDN[Cloudflare/WAF]
    CDN --> LB[Load Balancer]
    LB --> API1[Laravel API]
    LB --> API2[Laravel API]
    API1 --> Redis[(Redis Cache/Queue)]
    API2 --> Redis
    API1 --> MySQL_Primary[(MySQL Primary)]
    API2 --> MySQL_Primary
    MySQL_Primary --> Replica[(Read Replica)]
    API1 --> Workers[Queue Workers]
    Workers --> OpenAI[OpenAI]
    Workers --> OWM[OpenWeatherMap]
```

---

## What Would You Improve If Rebuilding Today?

1. **API authentication** from day one (Sanctum).
2. **Weather caching layer** with stale-while-revalidate.
3. **Structured logging** (request ID, session ID, token usage).
4. **Feature tests** mocking `Http::fake()`.
5. **OpenAPI spec** auto-generated from Form Requests.
6. **Optional async mode** (`?async=1` → job poll).
7. **Store tool calls** in DB for debugging and replay.
8. **Circuit breaker** for external APIs (e.g. `laravel-resilience` pattern).
9. **Prompt injection guards** and output moderation.
10. **CI/CD pipeline** in repo (GitHub Actions).

---

# 20. Developer Knowledge Transfer Guide

## Day 1 — Local Setup

### Prerequisites
- PHP 8.3+, Composer, MySQL (XAMPP), Git

### Steps

```bash
git clone <repo-url> get-weather-updates
cd get-weather-updates
composer install
cp .env.example .env
php artisan key:generate
```

### Configure `.env`

```env
DB_DATABASE=weather_updates
DB_USERNAME=root
DB_PASSWORD=

OPENAI_API_KEY=sk-your-key
OPENWEATHER_API_KEY=your-key
```

### Migrate & Run

```bash
php artisan migrate
php artisan serve
```

### Verify

```bash
curl -X POST http://127.0.0.1:8000/api/chat \
  -H "Content-Type: application/json" \
  -d "{\"message\": \"What is the weather in London?\"}"
```

---

## How Requests Flow Through the System

```
POST /api/chat
  → routes/api.php
  → AgentController::chat(ChatRequest)
  → ChatRequest validates input
  → AgentService::chat(sessionId, message)
      → ConversationRepository::store (user)
      → buildMessages() from history
      → loop: OpenAIService::chat()
      → if tool_calls: WeatherTool::execute()
          → WeatherService::getWeatherSummary()
      → ConversationRepository::store (assistant)
  → ChatResponseDTO → JSON + X-Session-Id header
```

**Debug tip:** Set `LOG_LEVEL=debug` and watch `storage/logs/laravel.log`.

---

## How to Add a New Feature

### Example: Add "air quality" tool

1. **Create service** `app/Services/AirQuality/AirQualityService.php`
2. **Create tool** `app/Services/AI/Tools/AirQualityTool.php` implementing `ToolInterface`
3. **Register** in `AIServiceProvider`:
   ```php
   $this->app->singleton(AirQualityTool::class);
   $this->app->tag([WeatherTool::class, AirQualityTool::class], 'ai.tools');
   ```
4. **Update system prompt** in `AgentService` to mention air quality questions.
5. **Add tests** with `Http::fake()`.

No changes needed to `AgentController` or agent loop.

---

## How to Add a New API Endpoint

1. Create Form Request for validation (optional).
2. Add controller method.
3. Register in `routes/api.php`:
   ```php
   Route::get('/history/{sessionId}', [ConversationController::class, 'show']);
   ```
4. Inject repository/service via constructor.
5. Return JSON API resources or DTOs.

---

## How to Add a Database Table

```bash
php artisan make:migration create_weather_cache_table
php artisan make:model WeatherCache
```

1. Define schema in migration.
2. Run `php artisan migrate`.
3. Create repository if accessed from multiple services.
4. Add factory/seeder if needed for tests.

---

## How to Debug Issues

| Symptom | Check |
|---------|-------|
| 500 OpenAI key | `.env` `OPENAI_API_KEY`, run `php artisan config:clear` |
| 402 quota error | OpenAI billing dashboard |
| Empty answer | `storage/logs/laravel.log`, OpenAI response shape |
| City not found | OpenWeather spelling; try `London,UK` |
| Slow responses | Expected — multiple API calls; check network |
| DB errors | MySQL running, credentials, `php artisan migrate:status` |
| Config cached wrong | `php artisan config:clear` |

### Useful Commands

```bash
php artisan route:list
php artisan migrate:status
php artisan tinker
php artisan pail          # live logs (dev)
./vendor/bin/pint         # code style
php artisan test
```

### HTTP Fake in Tinker/Test

```php
Http::fake([
    'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => 'Sunny']]]]),
    'api.openweathermap.org/*' => Http::response([/* mock weather */]),
]);
```

---

## Common Pitfalls

| Pitfall | Solution |
|---------|----------|
| Forgot `php artisan config:clear` after `.env` change | Clear config cache |
| OpenAI 429 on first request | Usually **quota**, not rate — add billing |
| One HTTP request ≠ one OpenAI call | Agent makes 2+ calls per chat |
| Committing `.env` | Never — use `.env.example` only |
| `APP_DEBUG=true` in production | Leaks sensitive error details |
| No API auth in production | Add Sanctum before public launch |
| Testing without mocking HTTP | Tests hit real APIs — use `Http::fake()` |
| Long conversation sessions | History capped at 20 — document for users |

---

## Code Map (Where to Look)

| Task | File |
|------|------|
| Change agent behavior | `app/Services/AI/AgentService.php` (system prompt) |
| Change OpenAI errors | `app/Services/AI/OpenAIService.php` |
| Change weather API | `app/Services/Weather/WeatherService.php` |
| Change tool schema | `app/Services/AI/Tools/WeatherTool.php` |
| Change validation | `app/Http/Requests/ChatRequest.php` |
| Change API route | `routes/api.php` |
| Change DI bindings | `app/Providers/AIServiceProvider.php` |
| Change credentials | `config/services.php` + `.env` |
| Change history logic | `app/Repositories/ConversationRepository.php` |

---

## Recommended Reading Order for New Developers

1. `docs/README.md` — overview
2. `routes/api.php` + `AgentController.php` — entry point
3. `AgentService.php` — core logic
4. `WeatherTool.php` + `WeatherService.php` — tool pattern
5. `AIServiceProvider.php` — wiring
6. `docs/04-INTERVIEW_PREP.md` — deepen understanding

---

## Getting Help

- Laravel 13 docs: https://laravel.com/docs
- OpenAI tool calling: https://platform.openai.com/docs/guides/function-calling
- OpenWeatherMap API: https://openweathermap.org/api

**Estimated onboarding time:** Experienced Laravel developer — **2–4 hours** to full productivity.
