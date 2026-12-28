FROM php:8.3-cli-alpine

WORKDIR /app

COPY . .

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD php -r "exit(@file_get_contents('http://127.0.0.1:' . (getenv('PORT') ?: '8080') . '/') === false ? 1 : 0);"

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} -t public"]
