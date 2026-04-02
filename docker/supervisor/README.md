# Laravel Supervisor в Docker

Этот проект настроен с автоматическим запуском Supervisor для управления Laravel воркерами.

## Что запускается автоматически

1. **Laravel Queue Workers** (2 процесса) - обработка очередей
2. **Laravel Reverb** (1 процесс) - WebSocket сервер
3. **Laravel Schedule** (1 процесс) - планировщик задач

## Проверка статуса

```bash
# Статус всех процессов
docker exec -it laravel_app manage-workers status

# Или напрямую
docker exec -it laravel_app supervisorctl status
```

## Управление воркерами

```bash
# Перезапуск всех процессов
docker exec -it laravel_app manage-workers restart

# Перезапуск только queue workers
docker exec -it laravel_app manage-workers restart laravel-queue-worker:*

# Остановка/запуск конкретного сервиса
docker exec -it laravel_app manage-workers stop laravel-reverb
docker exec -it laravel_app manage-workers start laravel-reverb
```

## Просмотр логов

```bash
# Логи queue workers
docker exec -it laravel_app manage-workers logs queue

# Логи WebSocket сервера
docker exec -it laravel_app manage-workers logs reverb

# Логи планировщика
docker exec -it laravel_app manage-workers logs schedule
```

## Изменение конфигурации

1. Отредактируйте файлы в `docker/supervisor/`
2. Пересоберите контейнер:
   ```bash
   docker-compose up --build -d
   ```

3. Или перезагрузите конфигурацию без пересборки:
   ```bash
   docker exec -it laravel_app manage-workers reload
   ```

## Настройка количества воркеров

В файле `docker/supervisor/laravel-queue-worker.conf` измените параметр `numprocs`:

```ini
numprocs=4  ; Количество процессов queue workers
```

## Отладка проблем

1. **Проверка логов Supervisor:**
   ```bash
   docker exec -it laravel_app cat /var/log/supervisor/supervisord.log
   ```

2. **Проверка процессов системы:**
   ```bash
   docker exec -it laravel_app ps aux | grep php
   ```

3. **Проверка статуса:**
   ```bash
   docker exec -it laravel_app manage-workers status
   ```

## Полезные команды

```bash
# Зайти в контейнер
docker exec -it laravel_app bash

# Проверить что queue работает
docker exec -it laravel_app php artisan queue:work --once

# Добавить job в очередь для тестирования
docker exec -it laravel_app php artisan tinker
>>> dispatch(new App\Jobs\TestJob());

# Проверить WebSocket соединение
curl http://localhost:6001/app/your-app-key
``` 
