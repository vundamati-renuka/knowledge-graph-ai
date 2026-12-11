# GraphMind backend: PHP 8.3 API server.
# Build:  docker build -t graphmind-backend ./backend
# Run:    docker run -p 8000:8000 --env-file backend/.env graphmind-backend

# 1) Install PHP libraries with Composer (production only, no test tools).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --ignore-platform-req=ext-pdo

# 2) The runtime image: plain PHP CLI (curl and json are built in).
FROM php:8.3-cli-alpine
WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY public ./public
COPY bin ./bin
COPY composer.json ./

# Hosting platforms (e.g. Render) set PORT; default to 8000 locally.
ENV PORT=8000 \
    PHP_CLI_SERVER_WORKERS=4

RUN adduser -D -H app
USER app

EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=5s CMD wget -qO- "http://127.0.0.1:${PORT}/api/health" || exit 1

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT} -t public public/index.php"]
