# Docker Setup для Laravel Mafia Game

## ✅ Проблемы решены!

### Что было исправлено:
1. **MySQL healthcheck** - теперь работает корректно
2. **Переменные из .env** - все настройки читаются из .env файла  
3. **Порт MySQL** - изменен на 3307 (чтобы избежать конфликтов)
4. **Версия MySQL** - используется стабильная 8.0

## Быстрый старт

1. **Убедитесь что в .env файле правильные настройки:**
   ```env
   # App settings
   APP_ENV=local
   APP_DEBUG=true
   APP_URL=http://localhost:8084
   APP_PORT=8084

   # Database (важно: используйте НЕ root пользователя)
   DB_CONNECTION=mysql
   DB_HOST=mysql
   DB_PORT=3307
   DB_DATABASE=mafia2
   DB_USERNAME=user
   DB_PASSWORD=user

   # MySQL settings
   MYSQL_ROOT_PASSWORD=rootpass
   MYSQL_PORT=3307

   # Redis
   REDIS_HOST=redis
   REDIS_PORT=6379

   # Google OAuth
   GOOGLE_CLIENT_ID=your_google_client_id
   GOOGLE_CLIENT_SECRET=your_google_client_secret
   GOOGLE_REDIRECT_URI=http://localhost:8084/auth/google/callback

   # Reverb (WebSockets)
   REVERB_APP_ID=app
   REVERB_APP_KEY=key
   REVERB_APP_SECRET=secret
   REVERB_PORT=6001
   ```

2. **Запустите контейнеры**
   ```bash
   docker compose up -d
   ```

3. **Проверьте статус**
   ```bash
   docker compose ps
   ```

4. **Установите зависимости**
   ```bash
   docker compose exec app composer install
   docker compose exec app npm install
   ```

5. **Сгенерируйте ключ приложения**
   ```bash
   docker compose exec app php artisan key:generate
   ```

6. **Запустите миграции**
   ```bash
   docker-compose exec app php artisan migrate
   ```

7. **Скомпилируйте фронтенд**
   ```bash
   docker compose exec app npm run build
   ```

## Доступные сервисы

- **Laravel App**: http://localhost:8084
- **MySQL**: localhost:3307 (изменен порт!)
- **Redis**: localhost:6379
- **Reverb (WebSockets)**: localhost:6001

## Решение проблем

### ❌ "dependency failed to start: container laravel_mysql is unhealthy"

**✅ РЕШЕНО!** Проблема была в:
1. Неправильной версии MySQL (использовалась 9.x вместо 8.0)
2. Конфликте пользователя root
3. Занятом порте 3306

### ❌ "port is already allocated"

**✅ РЕШЕНО!** MySQL теперь использует порт 3307

### ❌ "MYSQL_USER="root" cannot be used for the root user"

**✅ РЕШЕНО!** Используется отдельный пользователь `user` вместо `root`

## Полезные команды

```bash
# Просмотр логов
docker-compose logs -f app
docker-compose logs -f mysql
docker-compose logs -f reverb

# Проверка здоровья контейнеров
docker-compose ps

# Выполнение команд в контейнере
docker-compose exec app php artisan tinker
docker-compose exec app php artisan test

# Подключение к MySQL
docker-compose exec mysql mysql -u user -p mafia2

# Остановка контейнеров
docker-compose down

# Полная очистка (удаляет volumes)
docker compose down -v

# Пересборка контейнеров
docker compose build --no-cache
docker compose up -d
```

## Что работает

### ✅ **Исправления:**

✅ **MySQL 8.0** - стабильная версия
✅ **Healthcheck** - корректно проверяет состояние
✅ **Переменные из .env** - все настройки настраиваемые
✅ **Порты** - нет конфликтов (MySQL на 3307)
✅ **Пользователи** - правильная настройка MySQL пользователей
✅ **Google OAuth** - переменные готовы

### 🚀 **Преимущества:**

- **Настраиваемость**: Все через .env файл
- **Надежность**: Исправленные healthcheck
- **Гибкость**: Настраиваемые порты
- **Стабильность**: Проверенная версия MySQL 8.0

## Подключение к базе данных

Для подключения к MySQL из приложения используйте:
- **Host**: `mysql` (внутри Docker сети)
- **Port**: `3306` (внутри контейнера)
- **Database**: `mafia2`
- **Username**: `user`
- **Password**: `user`

Для подключения извне Docker:
- **Host**: `localhost`
- **Port**: `3307`
- **Database**: `mafia2`
- **Username**: `user`
- **Password**: `user`

## Безопасность

⚠️ **Важно**: В продакшене обязательно измените:
- `MYSQL_ROOT_PASSWORD`
- `DB_PASSWORD` 
- `GOOGLE_CLIENT_SECRET`
- `REVERB_APP_SECRET`

Используйте сильные пароли и не коммитьте .env в git!
