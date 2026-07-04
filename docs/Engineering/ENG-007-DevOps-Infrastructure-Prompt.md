# ENG-007 · DevOps & Infrastructure Prompt
> **DevOps & Infrastructure — Production Setup for TransitX**
> Version: 1.0 | Status: ACTIVE | Docker · Nginx · GitHub Actions

---

## 1. Infrastructure Overview

```
┌─────────────────────────────────────────────────────────────┐
│                     Cloudflare (CDN + DDoS)                │
└──────────────────────────┬──────────────────────────────────┘
                           ↓
┌─────────────────────────────────────────────────────────────┐
│                    Load Balancer (Nginx)                    │
│                    Let's Encrypt SSL                        │
└──────┬──────────────────────────────────────┬──────────────┘
       ↓                                       ↓
┌─────────────────┐                 ┌─────────────────┐
│  App Server 1   │                 │  App Server 2   │
│  (Laravel +     │                 │  (Laravel +     │
│   Octane)       │                 │   Octane)       │
└────────┬────────┘                 └────────┬────────┘
         │                                   │
         └──────────┬────────────────────────┘
                    ↓
┌─────────────────────────────────────────────────────────────┐
│                    Shared Services                          │
│  PostgreSQL (Primary + Replica)                             │
│  Redis (Sentinel Cluster)                                   │
│  Meilisearch                                                │
│  S3-Compatible Storage (MinIO / AWS S3)                     │
└─────────────────────────────────────────────────────────────┘
```

---

## 2. Docker Setup

### docker-compose.yml (Development)
```yaml
version: '3.9'

services:
  app:
    build:
      context: .
      dockerfile: docker/Dockerfile
      target: development
    volumes:
      - .:/var/www/html
      - /var/www/html/vendor
    ports:
      - "8000:8000"
    environment:
      - PHP_OPCACHE_ENABLE=0
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
    networks:
      - transitx

  nginx:
    image: nginx:1.27-alpine
    ports:
      - "80:80"
    volumes:
      - .:/var/www/html
      - ./docker/nginx/local.conf:/etc/nginx/conf.d/default.conf
    depends_on:
      - app
    networks:
      - transitx

  postgres:
    image: postgres:16-alpine
    environment:
      POSTGRES_DB: transitx
      POSTGRES_USER: transitx
      POSTGRES_PASSWORD: ${DB_PASSWORD:-secret}
    volumes:
      - postgres_data:/var/lib/postgresql/data
    ports:
      - "5432:5432"
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U transitx"]
      interval: 5s
      timeout: 5s
      retries: 5
    networks:
      - transitx

  redis:
    image: redis:7.4-alpine
    command: redis-server --requirepass ${REDIS_PASSWORD:-secret}
    volumes:
      - redis_data:/data
    ports:
      - "6379:6379"
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      timeout: 5s
      retries: 5
    networks:
      - transitx

  meilisearch:
    image: getmeili/meilisearch:v1.11
    environment:
      MEILI_MASTER_KEY: ${MEILISEARCH_KEY:-masterKey}
      MEILI_ENV: development
    volumes:
      - meilisearch_data:/meili_data
    ports:
      - "7700:7700"
    networks:
      - transitx

  horizon:
    build:
      context: .
      dockerfile: docker/Dockerfile
      target: development
    command: php artisan horizon
    volumes:
      - .:/var/www/html
    depends_on:
      - redis
      - postgres
    networks:
      - transitx

  reverb:
    build:
      context: .
      dockerfile: docker/Dockerfile
      target: development
    command: php artisan reverb:start
    ports:
      - "8080:8080"
    volumes:
      - .:/var/www/html
    depends_on:
      - redis
    networks:
      - transitx

  mailpit:
    image: axllent/mailpit:latest
    ports:
      - "8025:8025"    # Web UI
      - "1025:1025"    # SMTP
    networks:
      - transitx

volumes:
  postgres_data:
  redis_data:
  meilisearch_data:

networks:
  transitx:
    driver: bridge
```

---

## 3. Dockerfile

```dockerfile
# docker/Dockerfile
FROM php:8.4-fpm-alpine AS base

# System dependencies
RUN apk add --no-cache \
    postgresql-dev \
    redis \
    git \
    curl \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    linux-headers

# PHP extensions
RUN docker-php-ext-install \
    pdo_pgsql \
    pgsql \
    zip \
    intl \
    bcmath \
    opcache \
    sockets \
    pcntl

# Redis extension
RUN pecl install redis && docker-php-ext-enable redis

# Swoole for Octane
RUN pecl install swoole && docker-php-ext-enable swoole

# Composer
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# ─── Development stage ────────────────────────────────────────────────────
FROM base AS development

COPY . .

RUN composer install --no-interaction --prefer-dist
RUN npm ci

ENV APP_ENV=local
ENV PHP_OPCACHE_ENABLE=0

EXPOSE 8000
CMD ["php", "artisan", "octane:start", "--server=swoole", "--host=0.0.0.0", "--port=8000", "--watch"]

# ─── Production stage ─────────────────────────────────────────────────────
FROM base AS production

COPY . .

RUN composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
RUN npm ci && npm run build && rm -rf node_modules

RUN php artisan config:cache \
    && php artisan route:cache \
    && php artisan view:cache \
    && php artisan event:cache

EXPOSE 8000
CMD ["php", "artisan", "octane:start", "--server=swoole", "--host=0.0.0.0", "--port=8000", "--workers=4"]
```

---

## 4. GitHub Actions CI/CD

```yaml
# .github/workflows/ci.yml
name: CI

on:
  push:
    branches: [main, develop]
  pull_request:
    branches: [main, develop]

jobs:
  tests:
    name: Tests (PHP ${{ matrix.php }})
    runs-on: ubuntu-latest

    services:
      postgres:
        image: postgres:16
        env:
          POSTGRES_DB: transitx_test
          POSTGRES_USER: transitx
          POSTGRES_PASSWORD: secret
        options: >-
          --health-cmd pg_isready
          --health-interval 10s
        ports:
          - 5432:5432

      redis:
        image: redis:7
        ports:
          - 6379:6379

    strategy:
      matrix:
        php: ['8.4']

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ matrix.php }}
          extensions: pdo_pgsql, redis, zip, intl, bcmath, pcntl
          coverage: xdebug

      - name: Cache Composer
        uses: actions/cache@v4
        with:
          path: vendor
          key: ${{ runner.os }}-composer-${{ hashFiles('composer.lock') }}

      - name: Install Dependencies
        run: composer install --no-interaction --prefer-dist

      - name: Copy .env
        run: cp .env.ci .env

      - name: Generate Key
        run: php artisan key:generate

      - name: Run Migrations
        run: php artisan migrate --force

      - name: Run Tests
        run: php artisan test --parallel --coverage-clover coverage.xml

      - name: Upload Coverage
        uses: codecov/codecov-action@v4
        with:
          file: coverage.xml

  lint:
    name: Code Quality
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'

      - run: composer install --no-interaction
      - run: ./vendor/bin/pint --test              # Laravel Pint (PSR-12)
      - run: ./vendor/bin/phpstan analyse --level=8 # PHPStan via Larastan

# .github/workflows/deploy.yml
name: Deploy to Production

on:
  push:
    branches: [main]

jobs:
  deploy:
    name: Deploy
    runs-on: ubuntu-latest
    environment: production

    steps:
      - uses: actions/checkout@v4

      - name: Build Docker Image
        run: |
          docker build --target production -t transitx:${{ github.sha }} .
          docker tag transitx:${{ github.sha }} ghcr.io/transitx/app:latest

      - name: Push to Registry
        run: |
          echo ${{ secrets.GITHUB_TOKEN }} | docker login ghcr.io -u ${{ github.actor }} --password-stdin
          docker push ghcr.io/transitx/app:latest

      - name: Deploy via SSH
        uses: appleboy/ssh-action@master
        with:
          host: ${{ secrets.SERVER_HOST }}
          username: deploy
          key: ${{ secrets.SSH_PRIVATE_KEY }}
          script: |
            cd /var/www/transitx
            docker compose pull
            docker compose up -d --no-deps app horizon reverb
            docker compose exec app php artisan migrate --force
            docker compose exec app php artisan config:cache
            docker compose exec app php artisan route:cache
            docker compose exec app php artisan view:cache
            docker compose exec app php artisan event:cache
```

---

## 5. Nginx Configuration (Production)

```nginx
# /etc/nginx/sites-available/transitx.conf

upstream app {
    server 127.0.0.1:8000;
    keepalive 32;
}

server {
    listen 80;
    server_name api.transitx.io;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name api.transitx.io;

    ssl_certificate     /etc/letsencrypt/live/transitx.io/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/transitx.io/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;
    ssl_ciphers         HIGH:!aNULL:!MD5;

    root /var/www/transitx/public;
    index index.php;

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Permissions-Policy "camera=(), microphone=()" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    # Rate limiting zones
    limit_req_zone $binary_remote_addr zone=api:10m rate=60r/m;
    limit_req_zone $binary_remote_addr zone=auth:10m rate=10r/m;

    location /api/v1/auth {
        limit_req zone=auth burst=5 nodelay;
        proxy_pass http://app;
        include /etc/nginx/proxy.conf;
    }

    location /api {
        limit_req zone=api burst=20 nodelay;
        proxy_pass http://app;
        include /etc/nginx/proxy.conf;
    }

    location / {
        try_files $uri $uri/ @octane;
    }

    location @octane {
        proxy_pass http://app;
        include /etc/nginx/proxy.conf;
    }

    # Static assets
    location ~* \.(css|js|png|jpg|jpeg|gif|ico|svg|woff|woff2)$ {
        expires 30d;
        add_header Cache-Control "public, immutable";
    }

    # Deny hidden files
    location ~ /\. {
        deny all;
    }
}
```

---

## 6. Environment Variables

```bash
# .env.production (secrets managed in GitHub/Vault)

# App
APP_NAME="TransitX"
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://api.transitx.io

# Database
DB_CONNECTION=pgsql
DB_HOST=db.transitx.internal
DB_PORT=5432
DB_DATABASE=transitx
DB_USERNAME=transitx
DB_PASSWORD=${DB_PASSWORD}

# Read replica
DB_REPLICA_HOST=db-replica.transitx.internal

# Redis
REDIS_HOST=redis.transitx.internal
REDIS_PASSWORD=${REDIS_PASSWORD}
REDIS_PORT=6379

# Cache
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

# Octane
OCTANE_SERVER=swoole
OCTANE_WORKERS=4
OCTANE_MAX_REQUESTS=1000

# Reverb (WebSockets)
REVERB_APP_ID=transitx
REVERB_APP_KEY=${REVERB_APP_KEY}
REVERB_APP_SECRET=${REVERB_APP_SECRET}
REVERB_HOST=ws.transitx.io
REVERB_PORT=443
REVERB_SCHEME=https

# Meilisearch
MEILISEARCH_HOST=http://search.transitx.internal:7700
MEILISEARCH_KEY=${MEILISEARCH_KEY}
SCOUT_DRIVER=meilisearch

# Storage
FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=${AWS_ACCESS_KEY_ID}
AWS_SECRET_ACCESS_KEY=${AWS_SECRET_ACCESS_KEY}
AWS_DEFAULT_REGION=me-south-1
AWS_BUCKET=transitx-production
AWS_URL=https://cdn.transitx.io

# AI
OPENAI_API_KEY=${OPENAI_API_KEY}
AI_DEFAULT_PROVIDER=openai

# Mail
MAIL_MAILER=smtp
MAIL_HOST=smtp.postmarkapp.com
MAIL_PORT=587
MAIL_USERNAME=${POSTMARK_TOKEN}

# Monitoring
SENTRY_LARAVEL_DSN=${SENTRY_DSN}
LOG_CHANNEL=stack
LOG_LEVEL=warning
```

---

## 7. Horizon Configuration

```php
// config/horizon.php — production settings
'environments' => [
    'production' => [
        'supervisor-critical' => [
            'connection' => 'redis',
            'queue'      => ['critical'],
            'balance'    => 'auto',
            'minProcesses' => 2,
            'maxProcesses' => 10,
            'balanceMaxShift' => 1,
            'balanceCooldown' => 3,
            'tries'      => 3,
            'timeout'    => 30,
        ],
        'supervisor-bookings' => [
            'queue'      => ['bookings'],
            'balance'    => 'auto',
            'minProcesses' => 2,
            'maxProcesses' => 8,
            'tries'      => 3,
            'timeout'    => 60,
        ],
        'supervisor-notifications' => [
            'queue'      => ['notifications'],
            'balance'    => 'simple',
            'processes'  => 4,
            'tries'      => 2,
        ],
        'supervisor-reports' => [
            'queue'      => ['reports'],
            'balance'    => 'simple',
            'processes'  => 2,
            'timeout'    => 300,
        ],
    ],
],
```

---

## 8. Monitoring Stack

| Tool | Purpose |
|---|---|
| **Sentry** | Error tracking & performance |
| **Laravel Pulse** | Real-time application health |
| **Uptime Robot** | External uptime monitoring |
| **Grafana + Prometheus** | Infrastructure metrics (Phase 2) |
| **Horizon Dashboard** | Queue monitoring |
