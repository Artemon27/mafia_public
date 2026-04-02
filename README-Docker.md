# 🚀 Modern Laravel Docker Setup

## 📋 **Overview**

This is a **production-ready Docker setup** for Laravel 12+ applications, following industry best practices and inspired by top Laravel Docker projects:

- ✅ **PHP-FPM + Nginx** separation for optimal performance
- ✅ **Multi-stage builds** for smaller production images  
- ✅ **Separate development and production** configurations
- ✅ **Named volumes** for data persistence
- ✅ **Health checks** for all services
- ✅ **Security optimizations** and best practices
- ✅ **Hot reload** for development with Vite
- ✅ **Supervisor** for queue workers and task scheduler management

## 🏗️ **Architecture**

```
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│     Nginx       │    │    PHP-FPM      │    │   Frontend      │
│  (Web Layer)    │◄───┤ (App Layer)     │    │   (Node.js)     │
└─────────────────┘    └─────────────────┘    └─────────────────┘
         │                       │                       │
         └───────────────────────┼───────────────────────┘
                                 │
         ┌─────────────────┬─────┴─────┬─────────────────┐
         │                 │           │                 │
  ┌─────────────┐   ┌─────────────┐   ┌─────────────────────────┐
  │   MySQL     │   │   Redis     │   │    Supervisor          │
  │ (Database)  │   │  (Cache)    │   │ ┌─────────────────────┐ │
  └─────────────┘   └─────────────┘   │ │ Queue Workers (x2)  │ │
                                      │ │ Scheduler           │ │
                                      │ │ Optional: Horizon   │ │
                                      │ └─────────────────────┘ │
                                      └─────────────────────────┘
```

## 🛠️ **Services**

| Service | Description | Port | 
|---------|-------------|------|
| **nginx** | Web server (Nginx 1.27) | 8080 |
| **app** | PHP-FPM 8.4 application | 9000 |
| **frontend** | Node.js 20 + Vite dev server | 5173 |
| **supervisor** | Process manager (Queue + Scheduler) | - |
| **mysql** | MySQL 8.1 database | 3306 |
| **redis** | Redis 7.2 cache & sessions | 6379 |
| **phpmyadmin** | Database management | 8081 |
| **mailpit** | Development mail testing | 8025 |

## 🚀 **Quick Start**

### **Development Setup**

1. **Clone and setup environment:**
```bash
cp .env.example .env
# Edit .env with your settings
```

2. **Start development environment:**
```bash
docker-compose up -d --build
```

3. **Install dependencies:**
```bash
docker-compose exec app composer install
docker-compose exec frontend npm install
```

4. **Setup Laravel:**
```bash
docker-compose exec app php artisan key:generate
docker-compose exec app php artisan migrate
```

5. **Access your application:**
- **Laravel App**: http://localhost:8080
- **phpMyAdmin**: http://localhost:8081  
- **Mailpit**: http://localhost:8025
- **Vite Dev Server**: http://localhost:5173

### **Production Setup**

1. **Build production images:**
```bash
docker-compose -f docker-compose.prod.yml build
```

2. **Deploy to production:**
```bash
docker-compose -f docker-compose.prod.yml up -d
```

## 🔧 **Environment Variables**

Add these to your `.env` file:

```env
# App
APP_PORT=8080
VITE_PORT=5173

# Database  
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret

# Redis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

# Cache & Sessions
CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

# Mail (Development)
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null

# Docker User (Linux/macOS)
WWWGROUP=1000
WWWUSER=1000

# Xdebug (Development)
XDEBUG_MODE=off
XDEBUG_CONFIG=client_host=host.docker.internal

# Ports
PHPMYADMIN_PORT=8081
MAILPIT_WEB_PORT=8025
MAILPIT_SMTP_PORT=1025

# Supervisor
SUPERVISOR_QUEUE_WORKERS=2
```

## 📝 **Common Commands**

### **Development Commands**
```bash
# Start all services
docker-compose up -d

# View logs
docker-compose logs -f app

# Execute commands in containers
docker-compose exec app php artisan migrate
docker-compose exec app php artisan tinker
docker-compose exec frontend npm run build

# Stop all services
docker-compose down

# Rebuild images
docker-compose up -d --build
```

### **Production Commands**
```bash
# Deploy production
docker-compose -f docker-compose.prod.yml up -d

# View production logs
docker-compose -f docker-compose.prod.yml logs -f

# Monitor supervisor processes
docker-compose exec supervisor supervisorctl status
```

### **Useful Laravel Commands**
```bash
# Clear all caches
docker-compose exec app php artisan optimize:clear

# Cache configurations (production)
docker-compose exec app php artisan config:cache
docker-compose exec app php artisan route:cache
docker-compose exec app php artisan view:cache

# Supervisor management
docker-compose exec supervisor supervisorctl status
docker-compose exec supervisor supervisorctl restart laravel-queue-worker:*
docker-compose exec supervisor supervisorctl stop laravel-scheduler

# Queue management
docker-compose exec app php artisan queue:failed
docker-compose exec app php artisan queue:retry all
```

## 🐛 **Debugging**

### **Enable Xdebug**
```bash
# Set in .env
XDEBUG_MODE=debug

# Restart containers
docker-compose up -d --force-recreate app
```

### **View Logs**
```bash
# All services
docker-compose logs -f

# Specific service
docker-compose logs -f app
docker-compose logs -f nginx
docker-compose logs -f mysql
```

### **Common Issues**

**Permission Issues (Linux/macOS):**
```bash
# Set correct user ID in .env
WWWUSER=$(id -u)
WWWGROUP=$(id -g)
```

**Node modules not found:**
```bash
# Rebuild frontend container
docker-compose build frontend
```

**Database connection failed:**
```bash
# Check MySQL health
docker-compose exec mysql mysqladmin ping
```

## 🔐 **Security Features**

- ✅ Non-root users in containers
- ✅ Read-only volumes where appropriate
- ✅ Security headers in Nginx
- ✅ PHP expose_php disabled
- ✅ Hidden Nginx version
- ✅ Restricted file access

## 📊 **Performance Optimizations**

- ✅ **OPcache** enabled with optimized settings
- ✅ **Redis** for sessions and caching
- ✅ **Gzip compression** in Nginx
- ✅ **Static asset caching** with long expires
- ✅ **MySQL** optimized configuration
- ✅ **PHP-FPM** dynamic process management

## 🔄 **Development vs Production Differences**

| Feature | Development | Production |
|---------|-------------|------------|
| **Code Mounting** | Live reload | Baked into image |
| **Xdebug** | Enabled | Disabled |
| **Error Display** | Enabled | Disabled |
| **Optimizations** | Minimal | Full caching |
| **Dependencies** | Dev included | Production only |
| **Restart Policy** | unless-stopped | always |

## 📁 **File Structure**

```
├── .docker/
│   ├── app/
│   │   ├── Dockerfile
│   │   ├── php.ini
│   │   ├── php-fpm.conf
│   │   └── xdebug.ini
│   ├── nginx/
│   │   ├── Dockerfile
│   │   ├── nginx.conf
│   │   └── default.conf
│   └── node/
│       └── Dockerfile
├── docker-compose.yml      # Development
├── docker-compose.prod.yml # Production
├── .dockerignore
└── README-Docker.md
```

## 🎯 **Best Practices Implemented**

1. **Multi-stage builds** for optimized images
2. **Layer caching** optimization in Dockerfiles  
3. **Named volumes** for data persistence
4. **Health checks** for service monitoring
5. **Proper user permissions** and security
6. **Environment-specific configurations**
7. **Comprehensive logging** setup
8. **Resource limits** and optimizations

## 🤝 **Contributing**

Feel free to suggest improvements! This setup follows community best practices and is designed to be:

- **Maintainable** - Clear structure and documentation
- **Scalable** - Ready for production deployment
- **Secure** - Following security best practices
- **Fast** - Optimized for performance

---

**Inspired by:**
- [refactorian/laravel-docker](https://github.com/refactorian/laravel-docker)
- [rw4lll/laravel-docker-examples](https://github.com/rw4lll/laravel-docker-examples)
- Laravel community best practices 

# Laravel Docker Setup - Modern 2024-2025 Practices

This project uses modern Docker practices for Laravel 12 development and production deployment.

## 🚀 Quick Start

```bash
# Clone the repository
git clone <your-repo-url>
cd your-project

# Copy environment files
cp .env.example .env

# Start the development environment
docker-compose up -d

# Install dependencies and setup
docker exec laravel_app composer install
docker exec laravel_app php artisan key:generate
docker exec laravel_app php artisan migrate
```

## 🔧 Modern Solutions Implemented

### 1. Storage Permissions Fix (2024-2025 Best Practice)

**Problem**: Laravel Docker containers often have permission issues with `storage/` and `bootstrap/cache/` directories.

**Modern Solution**: We've implemented automatic permission handling using:

```yaml
# In docker-compose.yml
services:
  app:
    user: "${WWWUSER:-1000}:${WWWGROUP:-1000}"
    volumes:
      # Direct mount with delegated performance
      - ./storage:/var/www/html/storage:delegated
      - ./bootstrap/cache:/var/www/html/bootstrap/cache:delegated
```

**Benefits**:
- ✅ No manual `chown` commands needed
- ✅ Automatic permission handling
- ✅ Works across different host systems
- ✅ Follows Laravel 12 and Docker 2024-2025 best practices

### 2. Modern GitHub Actions CI/CD Pipeline

**Features**:
- 🧪 **Multi-stage testing** with PHP 8.4 and Node.js 22
- 🐳 **Container-based deployment** using GitHub Container Registry
- 🔒 **Security scanning** with Trivy vulnerability scanner
- 🚀 **Zero-downtime deployment** with maintenance mode
- 📊 **Health checks** and automatic rollback capabilities
- 🧹 **Automatic cleanup** of old Docker resources

**Pipeline Stages**:
1. **Build & Test** - Laravel tests, PHPStan, Laravel Pint
2. **Build Docker Image** - Build and push to GHCR
3. **Security Scan** - Vulnerability scanning
4. **Deploy** - Zero-downtime deployment to production
5. **Rollback** - Manual rollback capability

## 📁 Architecture

```
.
├── .docker/
│   ├── app/
│   │   ├── Dockerfile              # Modern multi-stage PHP 8.4 container
│   │   ├── Dockerfile.supervisor   # Supervisor for queue/scheduler
│   │   ├── supervisor.conf         # Supervisor configuration
│   │   └── entrypoint-supervisor.sh
│   ├── nginx/
│   │   └── Dockerfile              # Nginx 1.27 Alpine
│   └── node/
│       └── Dockerfile              # Node.js 24 Alpine
├── .github/
│   └── workflows/
│       └── deploy.yml              # Modern CI/CD pipeline
└── docker-compose.yml             # Modern Docker Compose v3.8+
```

## 🐳 Services

| Service | Image | Ports | Purpose |
|---------|-------|-------|---------|
| **app** | PHP 8.4-FPM Alpine | 9000 | Laravel application |
| **nginx** | Nginx 1.27 Alpine | 8085 | Web server |
| **mysql** | MySQL 8.4 | 3306 | Database |
| **redis** | Redis 8.0 Alpine | 6379 | Cache & sessions |
| **supervisor** | Custom PHP 8.4 | - | Queue workers & scheduler |
| **frontend** | Node.js 24 Alpine | 5173 | Vite development server |
| **mailpit** | Mailpit v1.20 | 8025, 1025 | Email testing |

## 🔧 Environment Configuration

### Development Environment

```bash
# Required environment variables
WWWUSER=1000        # Your user ID (run: id -u)
WWWGROUP=1000       # Your group ID (run: id -g)
APP_PORT=8085       # Application port
VITE_PORT=5173      # Vite development server port
```

### Production Environment

The production environment uses GitHub Container Registry (GHCR) for Docker images:

```yaml
# Production configuration uses:
REGISTRY: ghcr.io
IMAGE_NAME: your-username/your-repo-name
```

## 🚀 GitHub Actions Setup

### 1. Required Secrets

Configure these secrets in your GitHub repository settings:

```bash
# SSH Configuration
SSH_PRIVATE_KEY     # SSH private key for server access
HOST               # Server hostname or IP
USERNAME           # SSH username
PROJECT_PATH       # Full path to project on server

# Application Configuration  
PRODUCTION_DOMAIN  # Your production domain
MAINTENANCE_SECRET # Secret for maintenance mode bypass
```

### 2. Optional Secrets

```bash
SLACK_WEBHOOK      # Slack notifications
SENTRY_DSN         # Error tracking
```

### 3. Workflow Features

- **Multi-environment testing** (PHP 8.4, Node.js 22)
- **Automated security scanning**
- **Zero-downtime deployments**
- **Automatic health checks**
- **Rollback capabilities**
- **Resource cleanup**

## 🛠️ Development Commands

```bash
# Start development environment
docker-compose up -d

# View logs
docker-compose logs -f

# Run Laravel commands
docker exec laravel_app php artisan migrate
docker exec laravel_app php artisan test

# Run NPM commands
docker exec laravel_frontend npm run dev
docker exec laravel_frontend npm run build

# Access containers
docker exec -it laravel_app bash
docker exec -it laravel_mysql mysql -u root -p
```

## 🏗️ Production Deployment

### Automatic Deployment

Push to `main` branch triggers automatic deployment:

```bash
git push origin main
```

### Manual Rollback

Use GitHub Actions workflow_dispatch to rollback:

1. Go to Actions tab in GitHub
2. Select "Deploy to Production" workflow
3. Click "Run workflow"
4. Select rollback option

### Health Checks

The deployment includes automatic health checks:

- ✅ Container status verification
- ✅ Laravel application responsiveness
- ✅ Database connectivity
- ✅ Website accessibility

## 🔍 Monitoring & Debugging

### Container Status

```bash
# Check all containers
docker-compose ps

# View specific logs
docker-compose logs app
docker-compose logs nginx
docker-compose logs mysql
```

### Application Health

```bash
# Laravel health check
docker exec laravel_app php artisan --version

# Database connectivity
docker exec laravel_app php artisan migrate:status

# Queue workers status
docker exec laravel_supervisor supervisorctl status
```

## 🔧 Troubleshooting

### Permission Issues

If you encounter permission issues:

```bash
# Check your user/group IDs
id -u  # Should match WWWUSER in .env
id -g  # Should match WWWGROUP in .env

# Restart containers with correct user
docker-compose down
docker-compose up -d
```

### Database Issues

```bash
# Reset database
docker-compose down
docker volume rm maffia2_mysql_data
docker-compose up -d
docker exec laravel_app php artisan migrate
```

### Performance Issues

```bash
# Clear all caches
docker exec laravel_app php artisan optimize:clear

# Rebuild containers
docker-compose build --no-cache
docker-compose up -d
```

## 📚 Modern Practices Used

This setup follows 2024-2025 best practices:

1. **User-based permissions** instead of manual `chown`
2. **Multi-stage Docker builds** for optimized images
3. **GitHub Container Registry** for image storage
4. **Security scanning** in CI/CD pipeline
5. **Zero-downtime deployments** with health checks
6. **Automatic resource cleanup** to prevent disk bloat
7. **Modern Docker Compose** syntax and features
8. **Laravel 12** optimized configuration

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Run tests: `docker exec laravel_app php artisan test`
5. Submit a pull request

## 📄 License

This project is open-sourced software licensed under the [MIT license](LICENSE).
