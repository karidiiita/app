FROM dunglas/frankenphp:latest-php8.3

# Install PostgreSQL client libraries required to build the pdo_pgsql extension
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Set the working directory to FrankenPHP's default document root
WORKDIR /app

# Copy Caddyfile so FrankenPHP serves the app via index.php instead of phpinfo()
COPY Caddyfile /etc/caddy/Caddyfile

# Copy all application files into the container
COPY . .

# Ensure writable directories exist for uploads and cache
RUN mkdir -p uploads/avatars cache \
    && chmod -R 775 uploads cache

# FrankenPHP listens on port 80 by default; remap to 8080 for Railway
ENV SERVER_NAME=":8080"

EXPOSE 8080

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
