# ==========================================================================
# Modern Node.js Multi-Stage Dockerfile for Laravel Frontend
# Optimized for Vite and modern build tools, following 2024-2025 best practices
# ==========================================================================

# Base stage with common dependencies
FROM node:24-alpine AS base

# Install dependencies for building native modules
RUN apk add --no-cache \
    git \
    python3 \
    make \
    g++

# Create app directory and set proper ownership before copying files
RUN mkdir -p /var/www/html && chown node:node /var/www/html

# Set working directory
WORKDIR /var/www/html

# Switch to node user BEFORE copying files (modern approach)
USER node

# Copy package files first (for better Docker layer caching)
# Use --chown to set ownership during copy (avoids slow chown operations)
COPY --chown=node:node package*.json ./

# ==========================================================================
# Development Stage
# ==========================================================================
FROM base AS development

# Install all dependencies (including devDependencies for development)
RUN npm ci

# Copy the rest of the application with proper ownership
COPY --chown=node:node . .

# Expose Vite dev server port
EXPOSE 5173

# Default command for development
CMD ["npm", "run", "dev"]

# ==========================================================================
# Production Build Stage
# ==========================================================================
FROM base AS production

# Install all dependencies (including devDependencies needed for build)
RUN npm ci

# Copy the rest of the application with proper ownership
COPY --chown=node:node . .

# Build assets for production
RUN npm run build

# Default command for production (build and exit)
CMD ["npm", "run", "build"]
