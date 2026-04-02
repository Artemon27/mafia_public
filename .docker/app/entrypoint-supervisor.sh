#!/bin/sh
set -e

# Function to print colored output
print_info() {
    echo -e "\033[32m[INFO]\033[0m $1"
}

print_error() {
    echo -e "\033[31m[ERROR]\033[0m $1"
}

print_warning() {
    echo -e "\033[33m[WARNING]\033[0m $1"
}

print_info "Starting Laravel application with Supervisor..."

# Ensure storage and cache directories exist
mkdir -p /var/www/html/storage/logs
mkdir -p /var/www/html/bootstrap/cache

# Modern Laravel 12 approach - no need to change ownership
# Container runs with correct user from docker-compose.yml
print_info "Storage directories already have correct permissions via Docker user mapping"

# # Optimize Composer autoload automatically
# if [ -f "/var/www/html/composer.json" ]; then
#     print_info "Optimizing Composer autoload..."
#     cd /var/www/html && composer dump-autoload --optimize --no-scripts --quiet || print_warning "Failed to optimize autoload"
# fi

# Check if Laravel is installed
if [ ! -f "/var/www/html/artisan" ]; then
    print_warning "Laravel artisan file not found. Skipping Laravel initialization."
else
    print_info "Initializing Laravel application..."

    # Only clear caches (these don't require database)
    php artisan config:clear || print_warning "Failed to clear config cache"
    php artisan route:clear || print_warning "Failed to clear route cache"
    php artisan view:clear || print_warning "Failed to clear view cache"

    print_info "Laravel application initialized successfully"
fi

# Ensure log files exist with correct ownership via container user
touch /var/www/html/storage/logs/queue-worker.log
touch /var/www/html/storage/logs/scheduler.log
print_info "Log files created with correct permissions via container user mapping"

print_info "Starting Supervisor with all services..."

# Execute the main command
exec "$@"
