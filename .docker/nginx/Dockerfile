# ==========================================================================
# Modern Nginx Dockerfile for Laravel
# Optimized for performance and security
# ==========================================================================

# Stage 1: Build assets
FROM node:24-alpine AS assets

# Set working directory
WORKDIR /var/www/html

# Copy package files first for better caching
COPY package*.json ./
COPY vite.config.ts ./
COPY eslint.config.js ./

# Install Node.js dependencies
RUN npm ci

# Copy source files
COPY resources/ ./resources/
COPY public/ ./public/

# Build production assets
RUN npm run build

# Stage 2: Nginx production image
FROM nginx:alpine

# Copy custom Nginx configuration
COPY .docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# Copy Laravel's public directory from the assets build stage
COPY --from=assets --chown=nginx:nginx /var/www/html/public/build /var/www/html/public/build

# Copy static public files
COPY public/ /var/www/html/public/

# Set the working directory
WORKDIR /var/www/html/public

# Expose port 80 and start Nginx
EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]
