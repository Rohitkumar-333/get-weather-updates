# Get Weather Updates — Technical Documentation Package

This documentation package is written for senior developers who need to understand, maintain, extend, deploy, and explain this project in technical interviews.

## Contents

| Document | Sections |
|----------|----------|
| [01-TECHNICAL_OVERVIEW.md](./01-TECHNICAL_OVERVIEW.md) | Executive Summary, Tech Stack, Folder Structure, Architecture, Database, Auth (N/A), API Docs |
| [02-BUSINESS_AND_SERVICES.md](./02-BUSINESS_AND_SERVICES.md) | Business Logic, Service Layer, Repository Layer, Queues/Events, Third-Party Integrations |
| [03-OPERATIONS_AND_DESIGN.md](./03-OPERATIONS_AND_DESIGN.md) | Security, Performance, Deployment, System Design Deep Dive |
| [04-INTERVIEW_PREP.md](./04-INTERVIEW_PREP.md) | 100 interview questions and answers |
| [05-ONBOARDING.md](./05-ONBOARDING.md) | Project ownership summary, developer knowledge transfer guide |

## Quick Start

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configure OPENAI_API_KEY and OPENWEATHER_API_KEY in .env
php artisan migrate
php artisan serve
```

**Primary API:** `POST /api/chat`
