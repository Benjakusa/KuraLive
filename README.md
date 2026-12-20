# KuraLive Platform

**KuraLive** is a proprietary, hyperscale enterprise election data management and polling platform. It provides high-performance, real-time vote collection, station management, and multi-tenant agent polling capabilities.

## 🚀 Enterprise Architecture

KuraLive is designed for sudden traffic spikes common during physical and remote election days. Capacity targets remain unverified; see the migration reports before using this deployment as capacity evidence.

*   **Laravel API:** The PHP 8.3 backend in `/php-backend` uses Laravel Octane with RoadRunner and has a PHP-FPM/nginx fallback profile. The original Flask service remains available during migration and rollback.
*   **Hyperscale Indexing (UUIDv7):** All core database models (`results`, `poll_votes`, `users`) utilize a custom PostgreSQL PL/pgSQL UUIDv7 implementation. This prevents B-Tree index page fragmentation under heavy, concurrent `INSERT` operations.
*   **Database Multiplexing:** PostgreSQL connections are proxied through PgBouncer in transaction pooling mode. Numbered SQL changes use `DATABASE_URL_DIRECT` for operations such as concurrent index creation.
*   **Granular Frontend Caching:** The React frontend (Vite) leverages `TanStack React Query` for background polling, cache invalidation, and server-side pagination, ensuring optimal browser performance regardless of dataset sizes.
*   **Asynchronous Processing:** Long-running I/O jobs, including SMS bulk messaging, use Redis queues and dedicated worker containers.

## 💻 Tech Stack

### Backend
*   **Core:** PHP 8.3+, Laravel 13, Laravel Octane/RoadRunner
*   **Database:** PostgreSQL 16 (PDO pgsql, range partitioning, JSONB)
*   **Connection Pooler:** PgBouncer
*   **Caching & Queues:** Redis 7
*   **Security:** Redis-backed request limits, trusted-proxy handling, Origin checks for mutations, session invalidation, and file type validation.

### Frontend
*   **Core:** React 19, Vite
*   **State Management:** `@tanstack/react-query` v5
*   **Styling:** Tailwind CSS

### Infrastructure
*   **Containerization:** Multi-stage Docker builds.
*   **Orchestration:** Kubernetes (`backend-deployment`, `frontend-deployment`, `pgbouncer-deployment`)
*   **Observability:** Prometheus & Grafana integrations via `prom/prometheus`.
*   **CI/CD:** Automated GitHub Actions pipeline for linting, security scanning, testing, and unified container deployments.

## Local services

Start the PHP API, queue worker, scheduler, PostgreSQL, PgBouncer, Redis, and
React frontend with:

```sh
docker compose --profile php up --build
```

The API listens on `http://localhost:8000` and the frontend on
`http://localhost:5174`. Use `--profile php-fpm` for the FPM/nginx API fallback.
Set production secrets in environment variables; `php-backend/.env.example`
lists the PHP service settings.

Migration status, contract checks, browser reports, load-test results, rollout,
and rollback instructions are in [`docs/migration/`](docs/migration/).

## ⚠️ License

**PROPRIETARY AND CONFIDENTIAL**

Copyright (c) 2026 KuraLive. All Rights Reserved.

This software and its documentation are proprietary to KuraLive. No part of this software may be copied, reproduced, distributed, republished, downloaded, displayed, posted, or transmitted in any form or by any means without the prior written consent of KuraLive. Unauthorized use, reproduction, distribution, displaying, or modification of this software is strictly prohibited and could result in severe civil and criminal penalties.
