# 14. Security Analysis

## Authentication Controls

| Control | Status | Notes |
|---------|--------|-------|
| API authentication | **Missing** | `/api/chat` is public |
| API keys in `.env` | Present | OpenAI + OpenWeatherMap server-side only |
| User registration/login | Not implemented | Laravel skeleton only |

**Risk:** Anyone with network access can consume OpenAI/OpenWeatherMap quota.

**Recommendation:** Add Laravel Sanctum API tokens, API gateway keys, or IP allowlisting.

---

## Authorization Controls

| Control | Status |
|---------|--------|
| Roles/permissions | None |
| Policies | None |
| Resource ownership | Sessions not tied to users |

---

## Input Validation

| Layer | Mechanism |
|-------|-----------|
| HTTP | `ChatRequest` — `message` required, max 2000 chars; `session_id` UUID |
| Tool args | JSON decode + location non-empty check |
| SQL | Eloquent parameterized queries |

**Gap:** No content filtering for prompt injection (user can manipulate agent behavior via system prompt override attempts).

**Mitigation (future):** Input sanitization, output moderation API, stricter system prompt isolation.

---

## SQL Injection Prevention

- **Eloquent ORM** and query builder use parameter binding.
- No raw `DB::select()` with user input in application code.

**Verdict:** Low risk for SQL injection.

---

## XSS Prevention

- API returns JSON, not HTML — XSS risk is on **client** that renders `answer` (may contain markdown).
- Blade welcome page uses Laravel escaping by default.

**Recommendation:** If embedding answers in web UI, sanitize markdown/HTML client-side.

---

## CSRF Protection

| Route Group | CSRF |
|-------------|------|
| `web` (`GET /`) | Enabled (web middleware) |
| `api` (`POST /api/chat`) | **Disabled** (stateless API convention) |

Appropriate for token-based API; inappropriate if using cookie sessions for API.

---

## API Security

| Topic | Status |
|-------|--------|
| Rate limiting | **Not configured** on `/api/chat` |
| HTTPS | Required in production (not enforced in code) |
| CORS | Laravel default `HandleCors` middleware |
| Secret exposure | Keys must stay in `.env`; never commit |

### Identified Vulnerabilities / Risks

| Risk | Severity | Description |
|------|----------|-------------|
| Unauthenticated API | **High** | Unlimited third-party API abuse |
| No rate limiting | **High** | DoS and cost exhaustion |
| Prompt injection | **Medium** | Users may manipulate agent behavior |
| Session ID guessing | **Low** | UUID v4 sessions hard to guess; no sensitive PII in chats |
| Error message leakage | **Low** | `APP_DEBUG=true` exposes OpenAI errors in responses |
| API keys in logs | **Low** | Ensure logs don't dump full HTTP bodies with keys |

---

# 15. Performance Optimization

## Current Optimizations

| Optimization | Where | Why |
|--------------|-------|-----|
| `session_id` index | `conversations` migration | Fast history lookup |
| History limit (20) | `ConversationRepository` | Caps OpenAI token usage |
| HTTP timeouts | OpenAI 60s, OpenWeather 10s | Prevents hung workers |
| HTTP retries | OpenWeather 2× | Transient network resilience |
| Singleton services | `AIServiceProvider` | Reuse instances per request |
| `readonly` DTOs | DTO classes | Memory-safe immutable objects |

## Not Yet Implemented

| Optimization | Benefit |
|--------------|---------|
| Weather response caching | Reduce OpenWeatherMap calls 80%+ for popular cities |
| Async queue for agent | Free HTTP workers faster |
| Connection pooling | Marginal for low traffic |
| Eager loading | N/A — no Eloquent relations in hot path |
| Database read replicas | Scale read-heavy history |
| CDN | N/A for API-only |

## Query Analysis

**Hot query:**
```sql
SELECT role, content FROM conversations
WHERE session_id = ? ORDER BY id ASC LIMIT 20;
```
Uses `session_id` index — adequate for moderate scale.

## Bottlenecks

1. **OpenAI latency** — 2+ sequential API calls per request (1–5+ seconds typical).
2. **OpenWeatherMap** — 2 HTTP calls per tool invocation.
3. **Synchronous PHP** — Blocks FPM worker for entire agent loop.

---

# 16. Deployment Architecture

## Environment Setup

### Server Requirements

| Requirement | Version |
|-------------|---------|
| PHP | 8.3+ with extensions: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `json` |
| Composer | 2.x |
| MySQL | 8.0+ |
| Node.js | 18+ (only if building frontend assets) |

### Environment Variables (Required)

```env
APP_KEY=base64:...
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=weather_updates
DB_USERNAME=...
DB_PASSWORD=...

OPENAI_API_KEY=sk-...
OPENAI_MODEL=gpt-4o-mini
OPENWEATHER_API_KEY=...
```

### Production `.env` Recommendations

```env
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=warning
```

---

## Web Server Configuration

### Apache (XAMPP)

Document root must point to `public/`:

```apache
DocumentRoot "D:/xampp/htdocs/github/get-weather-updates/public"
<Directory "D:/xampp/htdocs/github/get-weather-updates/public">
    AllowOverride All
    Require all granted
</Directory>
```

### Nginx (Recommended Production)

```nginx
server {
    listen 80;
    server_name weather-api.example.com;
    root /var/www/get-weather-updates/public;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

---

## Queue Workers

**Current:** Not required for core functionality.

**If async jobs added:**
```bash
php artisan queue:work --tries=3 --timeout=120
```
Run under Supervisor with `numprocs=4` or more.

---

## Cron Jobs

**Current:** None custom.

**Suggested scheduler** (`routes/console.php`):
```php
Schedule::command('model:prune')->daily(); // if pruning added
```

Crontab:
```
* * * * * cd /var/www/get-weather-updates && php artisan schedule:run >> /dev/null 2>&1
```

---

## CI/CD Pipeline (Recommended — Not in Repo)

```mermaid
flowchart LR
    Push[Git Push] --> CI[GitHub Actions]
    CI --> Test[php artisan test]
    CI --> Pint[./vendor/bin/pint --test]
    Test --> Deploy[Deploy to server]
    Deploy --> Migrate[php artisan migrate --force]
    Deploy --> Cache[php artisan config:cache]
```

### Sample Deploy Commands

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## Deployment Process

1. Clone repository to server.
2. `composer install --no-dev`
3. Copy `.env`, set production values.
4. `php artisan key:generate` (first deploy only).
5. `php artisan migrate --force`
6. Point web server to `public/`.
7. Set folder permissions: `storage/` and `bootstrap/cache/` writable.
8. Configure HTTPS (Let's Encrypt).
9. Add API auth + rate limiting before public launch.

---

# 17. System Design Deep Dive

## Component Diagram

```mermaid
flowchart TB
    subgraph Client_Layer
        Mobile[Mobile App]
        Web[Web Client]
        Postman[API Client]
    end

    subgraph Laravel_App
        subgraph HTTP
            Router[API Router]
            Controller[AgentController]
        end

        subgraph Application_Services
            Agent[AgentService]
            OpenAI_Svc[OpenAIService]
            Weather_Svc[WeatherService]
            Tool[WeatherTool]
        end

        subgraph Data
            Repo[ConversationRepository]
            MySQL[(MySQL)]
        end
    end

    subgraph External
        OpenAI_API[OpenAI API]
        OWM_API[OpenWeatherMap API]
    end

    Mobile --> Router
    Web --> Router
    Postman --> Router
    Router --> Controller
    Controller --> Agent
    Agent --> OpenAI_Svc
    Agent --> Tool
    Agent --> Repo
    Tool --> Weather_Svc
    OpenAI_Svc --> OpenAI_API
    Weather_Svc --> OWM_API
    Repo --> MySQL
```

## Request Lifecycle

```mermaid
sequenceDiagram
    participant N as Nginx/Apache
    participant P as public/index.php
    participant K as HTTP Kernel
    participant R as Router
    participant M as Middleware
    participant C as AgentController
    participant S as AgentService

    N->>P: POST /api/chat
    P->>K: bootstrap Laravel
    K->>R: dispatch route
    R->>M: api middleware stack
    M->>C: chat(ChatRequest)
    C->>S: chat(sessionId, message)
    S-->>C: ChatResponseDTO
    C-->>N: JSON response
```

## Data Flow Diagram

```mermaid
flowchart LR
    subgraph Input
        MSG[User message]
        SID[session_id]
    end

    subgraph Processing
        VAL[Validation]
        HIST[Load history]
        LLM[OpenAI reasoning]
        TOOL[Weather tool]
    end

    subgraph External_Data
        W[Weather JSON]
    end

    subgraph Output
        ANS[Natural language answer]
        HDR[X-Session-Id]
    end

    MSG --> VAL
    SID --> VAL
    VAL --> HIST
    HIST --> LLM
    LLM -->|needs data| TOOL
    TOOL --> W
    W --> LLM
    LLM --> ANS
    VAL --> HDR
```

## Scalability

| Dimension | Current Limit | Scale Strategy |
|-----------|---------------|----------------|
| HTTP throughput | ~10–50 req/s per FPM worker (agent-bound) | Horizontal PHP-FPM pods + load balancer |
| OpenAI cost | Per token + per request | Cache weather, smaller model, prompt compression |
| Database | Single MySQL | Read replicas, partition `conversations` by date |
| Sessions | UUID in DB | Move hot sessions to Redis |

## Reliability

| Mechanism | Status |
|-----------|--------|
| Health check `/up` | Yes |
| OpenWeather retries | Yes |
| OpenAI retries | No |
| Circuit breaker | No |
| Graceful degradation | Partial — tool errors returned to LLM |

## Fault Tolerance

- **OpenAI down:** HTTP 502/504 to client; message in JSON.
- **OpenWeather down:** Tool returns error JSON; agent may explain failure.
- **MySQL down:** Request fails with 500; no fallback.

### Improvements for HA

1. Redis cache for weather (serve stale data if API down).
2. Queue + retry for OpenAI transient failures.
3. Multi-region deployment with global load balancer.
