# 18. Interview Preparation — 100 Questions & Answers

Questions are tailored to **this codebase** (Laravel 13 Agentic Weather Assistant).

---

## Architecture (1–20)

**1. What is the high-level architecture of this project?**  
API-first Laravel app: Controller → AgentService → OpenAIService + Tools + Repository → external APIs and MySQL.

**2. Which architectural patterns are used?**  
MVC (thin), Service Layer, Repository Pattern, DTOs, Strategy/Plugin pattern for AI tools.

**3. Why use a service layer instead of fat controllers?**  
Separates HTTP from business logic; services are unit-testable and reusable from CLI/jobs.

**4. Why is Repository Pattern used only for conversations?**  
It's the persistence boundary most likely to change (DB → Redis). Weather/OpenAI are external HTTP, not repositories.

**5. What is agentic AI in this project?**  
The LLM autonomously decides to call `get_weather` via OpenAI tool calling, then synthesizes a natural answer.

**6. How does tool calling differ from traditional intent classification?**  
No hard-coded intents; the model chooses tools dynamically based on the question.

**7. What is the role of `ToolInterface`?**  
Contract for pluggable tools: `name()`, `definition()`, `execute()` — enables adding tools without changing agent loop.

**8. How are tools registered in the container?**  
`AIServiceProvider` tags `WeatherTool` as `ai.tools` and injects `$app->tagged('ai.tools')` into `AgentService`.

**9. Why singleton bindings for services?**  
One instance per request lifecycle; stateless services don't need new instances each time.

**10. Is this microservices architecture?**  
No — modular monolith. Single deployable Laravel app calling external SaaS APIs.

**11. What are the bounded contexts?**  
AI Orchestration, Weather Data, Conversation Persistence.

**12. Why DTOs instead of arrays?**  
Type safety, explicit API contracts, immutable `readonly` classes in PHP 8.3.

**13. How would you add a second tool (e.g. air quality)?**  
Implement `ToolInterface`, register in `AIServiceProvider` tag array — `AgentService` picks it up automatically.

**14. What is the max tool iteration limit and why?**  
10 — prevents infinite loops if the model keeps requesting tools.

**15. Why store only user/assistant messages, not tool messages?**  
Simpler schema and lower storage; trade-off is incomplete replay of exact OpenAI context.

**16. How does dependency injection work in `AgentController`?**  
Constructor injection of `AgentService`; Laravel container resolves automatically.

**17. What design principle does `ConversationRepositoryInterface` follow?**  
Dependency Inversion — high-level `AgentService` depends on abstraction, not Eloquent.

**18. Is this Domain-Driven Design?**  
Light DDD — services and exceptions by domain, but no aggregates, domain events, or ubiquitous language workshops.

**19. What's the trade-off of synchronous agent processing?**  
Simplicity vs latency — user waits 2–10 seconds; blocks a PHP worker.

**20. How would you evolve to event-driven architecture?**  
Dispatch `ChatMessageReceived`, `ToolExecuted` events; listeners for analytics, caching, notifications.

---

## Database (21–35)

**21. What tables does the app actively use?**  
`conversations` for chat history. Others are Laravel skeleton (users, jobs, cache).

**22. Describe the `conversations` schema.**  
`id`, `session_id` (UUID, indexed), `role`, `content`, timestamps.

**23. Why index `session_id`?**  
Every chat request queries history by session — index avoids full table scans.

**24. What is the relationship between sessions and conversations?**  
Logical one-to-many: one `session_id`, many message rows. No FK constraint.

**25. Why no foreign key on `session_id`?**  
Sessions are client-generated UUIDs, not rows in a `sessions` table for API chat.

**26. Why limit history to 20 messages?**  
Controls OpenAI token cost and latency.

**27. How are migrations managed?**  
Laravel migrations in `database/migrations/`; run via `php artisan migrate`.

**28. Would you use JSON column for messages instead?**  
Possible for fewer rows; trade-off is harder querying/analytics per message.

**29. How do you scale conversation storage?**  
Partition by date, archive cold sessions, prune old data via scheduled job.

**30. Is there any N+1 query problem?**  
No — single-table queries, no eager loading needed.

**31. What ORM is used?**  
Eloquent via `Conversation` model.

**32. Why is `content` TEXT not VARCHAR?**  
Assistant answers and comparisons can exceed 255 characters.

**33. What happens if MySQL is unavailable?**  
Request fails — no circuit breaker or fallback cache.

**34. How would you add user-owned conversations?**  
Add `user_id` FK to `conversations`, scope queries by authenticated user.

**35. ER diagram relationship types in this project?**  
Only logical 1:N (session → messages). No M:N or 1:1 in app schema.

---

## API (36–50)

**36. What is the main API endpoint?**  
`POST /api/chat`

**37. What are the request parameters?**  
`message` (required), `session_id` (optional UUID).

**38. What validation rules apply?**  
`message`: required, string, 1–2000 chars. `session_id`: nullable UUID.

**39. What is the success response shape?**  
`{"answer": "..."}` with `X-Session-Id` response header.

**40. How is session continuity implemented?**  
Client sends `session_id` from prior response header; server loads history.

**41. How are API routes registered?**  
`routes/api.php` + `bootstrap/app.php` `withRouting(api: ...)`.

**42. Why JSON errors for `api/*` routes?**  
`bootstrap/app.php` configures `shouldRenderJsonWhen` for API paths.

**43. Sample question for current weather?**  
`"What is the weather in London?"`

**44. How does multi-city comparison work at API level?**  
Single API call — agent internally calls tool multiple times.

**45. What HTTP status for validation errors?**  
422 Unprocessable Entity.

**46. What HTTP status for OpenAI quota exceeded?**  
402 Payment Required (mapped in `OpenAIService`).

**47. Is the API idempotent?**  
No — each POST appends messages and may call external APIs.

**48. How would you version the API?**  
`routes/api/v1.php` or `Route::prefix('v1')`.

**49. What's missing for production API?**  
Authentication, rate limiting, request ID tracing, OpenAPI/Swagger docs.

**50. How does health check work?**  
`GET /up` — Laravel built-in health route.

---

## Security (51–65)

**51. Is the chat API authenticated?**  
No — publicly accessible.

**52. How are API keys protected?**  
Stored in `.env`, used server-side only, never sent to client.

**53. SQL injection risk?**  
Low — Eloquent parameterized queries.

**54. CSRF on API?**  
Not applied to API routes — standard for token-based APIs.

**55. XSS risk?**  
API returns JSON; risk is on clients rendering markdown answers unsanitized.

**56. What is prompt injection?**  
User manipulates input to override system instructions — mitigated partially by system prompt, not fully prevented.

**57. Biggest security gap?**  
Unauthenticated + unlimited access to paid external APIs.

**58. How to fix unauthorized API use?**  
Sanctum tokens, API gateway, rate limiting per IP/token.

**59. Should `APP_DEBUG` be true in production?**  
No — leaks stack traces and OpenAI error details.

**60. How to rotate compromised API keys?**  
Revoke in OpenAI/OpenWeather dashboards, update `.env`, redeploy.

**61. Is session ID secure?**  
UUID v4 — unguessable; but no auth means anyone with ID can continue session if leaked.

**62. Rate limiting recommendation?**  
`throttle:60,1` middleware on chat route.

**63. How does Laravel prevent mass assignment?**  
`$fillable` on `Conversation` model.

**64. HTTPS requirement?**  
Production must terminate TLS at load balancer/nginx.

**65. Logging sensitive data risk?**  
Ensure logs don't include API keys or full OpenAI payloads in production.

---

## Performance (66–78)

**66. What is the main latency bottleneck?**  
Sequential OpenAI API calls (2+ per request).

**67. How many OpenWeather calls per tool invocation?**  
Two — `/weather` and `/forecast`.

**68. What caching exists?**  
None in application code; database cache driver configured but unused.

**69. How would you cache weather data?**  
`Cache::remember("weather:{$city}", 600, fn() => ...)` in `WeatherService`.

**70. Why singleton services?**  
Avoid re-instantiation overhead; services are stateless.

**71. How does history limit help performance?**  
Smaller payloads to OpenAI — faster and cheaper.

**72. OpenWeather retry strategy?**  
2 retries, 200ms delay.

**73. OpenAI retry strategy?**  
None — could add exponential backoff for 429.

**74. How to scale to more concurrent users?**  
More PHP-FPM workers, horizontal pods, async queue for agent.

**75. Database index used?**  
`session_id` on `conversations`.

**76. Would eager loading help?**  
No relations on hot path.

**77. Cost optimization for OpenAI?**  
Use `gpt-4o-mini`, shorten system prompt, cache tool results.

**78. Cost optimization for OpenWeather?**  
Cache by city, combine calls if API plan allows one-call weather.

---

## Scaling (79–88)

**79. How to scale to 1M users?**  
Stateless API servers behind LB, MySQL replicas, Redis cache, async agents, CDN for static only.

**80. Is the app stateless?**  
Mostly — session state in MySQL, not server memory.

**81. Horizontal scaling requirement?**  
Shared MySQL + shared `.env` secrets; no sticky sessions needed.

**82. When to introduce Redis?**  
Weather cache, session store, queue driver at scale.

**83. When to use queue for chat?**  
When p99 latency acceptable as async (polling/WebSocket for result).

**84. Database bottleneck at scale?**  
`conversations` table growth — partition and archive.

**85. External API limits at scale?**  
OpenAI TPM/RPM and OpenWeather rate limits — need caching and quotas per user.

**86. Load balancer health check?**  
`GET /up`

**87. Multi-region deployment?**  
Deploy app in multiple regions; central or replicated DB is harder — consider regional stacks.

**88. Auto-scaling trigger?**  
CPU/latency on PHP-FPM, queue depth if async.

---

## Business Logic (89–100)

**89. What business problem does this solve?**  
Natural language weather Q&A without building intent parsers.

**90. What is `get_weather` tool?**  
OpenAI function that fetches current + forecast data for a location.

**91. What units are used?**  
Celsius (metric) — enforced in OpenWeather request and system prompt.

**92. How are forecast days aggregated?**  
Group 3-hour forecast items by date; min/max temp, max pop per day; slice to 5 days.

**93. What happens if city not found?**  
`LocationNotFoundException` → JSON error to LLM → user-friendly explanation.

**94. What does system prompt enforce?**  
Use tools for weather facts, markdown tables for comparisons, Celsius, concise answers.

**95. Can the agent answer without calling tools?**  
Technically yes if model skips tools — prompt instructs against this for factual weather.

**96. How is comparison table generated?**  
LLM synthesizes markdown from multiple tool results — not hard-coded in PHP.

**97. What's `MAX_TOOL_ITERATIONS` for?**  
Safety cap on agent loop — e.g. 3 cities + retries stays under 10.

**98. Difference between `WeatherException` in tool vs HTTP?**  
Caught in `WeatherTool` → JSON to LLM. Uncaught config errors → HTTP 500.

**99. Why OpenWeatherMap over others?**  
Simple city query, free tier, well-documented; trade-off is rate limits on free plan.

**100. If rebuilding today, what would you change first?**  
Add auth + rate limiting + weather caching + feature tests + async option for agent loop.

---

## Quick Reference Card

| Topic | One-liner |
|-------|-----------|
| Entry point | `POST /api/chat` |
| Core service | `AgentService` |
| AI provider | OpenAI `gpt-4o-mini` |
| Weather provider | OpenWeatherMap 2.5 |
| DB table | `conversations` |
| Tool name | `get_weather` |
| Patterns | Service + Repository + DTO + Tools |
| Main risk | Public API, no rate limit |
| Main bottleneck | Sequential OpenAI calls |
