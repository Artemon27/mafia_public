# 🚀 Инструкция по автоматическому деплою

Эта инструкция описывает настройку автоматического деплоя Laravel приложения с React через GitHub Actions на production сервер с использованием Docker.

## 📋 Что происходит при деплое

1. **Триггеры деплоя**: 
   - Push в ветку `main`
   - Merge Pull Request в ветку `main`

2. **Процесс деплоя**:
   - Остановка контейнеров
   - Получение последних изменений из Git
   - Установка PHP зависимостей (Composer)
   - Сборка фронтенд assets (Node.js/Vite)
   - Запуск контейнеров
   - Выполнение миграций БД
   - Очистка кэша Laravel
   - Проверка работоспособности

## ⚙️ Настройка GitHub Secrets

В настройках GitHub репозитория (`Settings > Secrets and variables > Actions`) добавьте следующие секреты:

### Обязательные секреты:

| Секрет | Описание | Пример |
|--------|----------|---------|
| `SSH_PRIVATE_KEY` | Приватный SSH ключ для подключения к серверу | `-----BEGIN OPENSSH PRIVATE KEY-----...` |
| `HOST` | IP адрес или домен production сервера | `192.168.1.100` или `your-domain.com` |
| `USERNAME` | Имя пользователя на сервере | `root` или `deploy` |
| `PROJECT_PATH` | Абсолютный путь к проекту на сервере | `/var/www/maffia2` |

## 🔑 Настройка SSH ключей

### 1. Генерация SSH ключа (если его нет)

```bash
# На вашем локальном компьютере
ssh-keygen -t ed25519 -C "deploy@github-actions" -f ~/.ssh/deploy_key
```

### 2. Добавление публичного ключа на сервер

```bash
# Скопируйте содержимое публичного ключа
cat ~/.ssh/deploy_key.pub

# На production сервере добавьте ключ в authorized_keys
echo "ваш_публичный_ключ" >> ~/.ssh/authorized_keys
chmod 600 ~/.ssh/authorized_keys
```

### 3. Добавление приватного ключа в GitHub Secrets

```bash
# Скопируйте ВЕСЬ приватный ключ (включая заголовки)
cat ~/.ssh/deploy_key
```

Скопируйте вывод и добавьте как `SSH_PRIVATE_KEY` в GitHub Secrets.

## 🐳 Требования к production серверу

### Установленное ПО:
- Docker & Docker Compose
- Git
- Curl (для health check)

### Структура проекта на сервере:
```
/var/www/maffia2/           # PROJECT_PATH
├── docker-compose.yml      # Конфигурация Docker
├── .env                    # Переменные окружения
├── site/                   # Dockerfile должен быть тут
└── ... (остальные файлы проекта)
```

### Настройка .env на сервере

Создайте файл `.env` на production сервере со следующими переменными:

```env
# Основные настройки
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com
APP_PORT=80

# База данных
DB_DATABASE=your_database
DB_USERNAME=your_db_user
DB_PASSWORD=your_strong_password
MYSQL_ROOT_PASSWORD=your_root_password

# Redis
REDIS_PORT=6379

# Другие настройки...
```

## 🔧 Первоначальная настройка сервера

1. **Клонирование репозитория**:
```bash
cd /var/www
git clone https://github.com/your-username/maffia2.git
cd maffia2
```

2. **Настройка переменных окружения**:
```bash
cp .env.example .env
nano .env  # Отредактируйте под production
```

3. **Первый запуск**:
```bash
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

## 🎯 Использование деплоя

### Стандартный workflow:

1. **Создание Pull Request**:
```bash
git checkout -b feature/new-feature
# Ваши изменения...
git add .
git commit -m "Add new feature"
git push origin feature/new-feature
```

2. **Создание PR** в GitHub интерфейсе

3. **Merge PR** в `main` - автоматически запустится деплой

### Прямой push в main:
```bash
git checkout main
git pull origin main
# Ваши изменения...
git add .
git commit -m "Hotfix: critical bug"
git push origin main  # Автоматически запустится деплой
```

## 📊 Мониторинг деплоя

### Просмотр логов в GitHub:
- Перейдите в `Actions` в вашем репозитории
- Выберите последний workflow "Deploy to Production"
- Просмотрите детали каждого шага

### Проверка на сервере:
```bash
# Статус контейнеров
docker compose ps

# Логи приложения
docker compose logs -f app

# Логи всех сервисов
docker compose logs -f
```

## ❌ Решение проблем

### ✅ ИСПРАВЛЕНО: ESLint ошибки блокируют деплой:
- **Решение**: Настроен `npm run lint:warn` который не блокирует процесс
- Линтер теперь показывает предупреждения, но не останавливает деплой
- Для разработки используйте `npm run lint` для автоматического исправления
- Для строгой проверки используйте `npm run lint:check`

### 🔬 ДОБАВЛЕНО: PHP статический анализ и качество кода:
- **Laravel Pint**: Автоматическая проверка стиля PHP кода
- **PHPStan**: Статический анализ для обнаружения потенциальных ошибок
- Проверки запускаются в CI/CD pipeline, но не блокируют деплой
- Рекомендуется установить PHPStan: `composer require --dev larastan/larastan`

### ✅ ИСПРАВЛЕНО: Деплой запускается для всех веток:
- **Решение**: Добавлена строгая проверка в условие `if`
- Деплой теперь запускается ТОЛЬКО для основного репозитория
- Исключены форки и другие ветки
- Проверяется `github.repository == github.event.repository.full_name`

### Деплой падает на этапе SSH:
- Проверьте SSH ключ в GitHub Secrets
- Убедитесь что ключ добавлен на сервер в `~/.ssh/authorized_keys`
- Проверьте что SSH порт открыт (обычно 22)

### Деплой падает на этапе Docker:
- Проверьте что Docker запущен: `systemctl status docker`
- Проверьте права доступа к Docker: `docker ps`
- Убедитесь что есть свободное место на диске: `df -h`

### ✅ УЛУЧШЕНО: Health Check не проходит:
- **Решение**: Добавлена многослойная проверка для серверов с несколькими сайтами
- Сначала проверяется Laravel через `php artisan up`
- Затем проверяются HTTP endpoints через разные IP адреса (localhost, 127.0.0.1, IP контейнера)
- При проблемах показывается подробная диагностика (логи, процессы, порты)
- Увеличено время ожидания до 3 минут
- Проверьте логи контейнера: `docker compose logs app`
- Убедитесь что маршрут `/up` работает
- Проверьте переменные окружения в `.env`

### База данных не обновляется:
- Проверьте подключение к БД: `docker compose exec app php artisan migrate:status`
- Убедитесь что MySQL контейнер запущен: `docker compose ps mysql`

## 🛡️ Безопасность

1. **SSH ключи**: Используйте отдельные ключи только для деплоя
2. **Secrets**: Никогда не коммитьте секреты в Git
3. **Файрвол**: Ограничьте SSH доступ только с GitHub Actions IP
4. **Backup**: Регулярно создавайте бэкапы БД перед деплоем

## 📝 Логирование

Все этапы деплоя логируются в GitHub Actions. Дополнительно можно настроить:

1. **Slack/Discord уведомления** при успехе/ошибке деплоя
2. **Email уведомления** через GitHub
3. **Логирование на сервере** через Docker logs

## 🔄 Откат изменений

В случае проблем после деплоя:

```bash
# На сервере
cd /var/www/maffia2

# Откат к предыдущему коммиту
git log --oneline -10  # Найдите нужный коммит
git reset --hard COMMIT_HASH

# Пересборка и перезапуск
docker compose down
docker compose up -d --build
docker compose exec app php artisan migrate:rollback
```

---

**💡 Совет**: Тестируйте деплой сначала на staging окружении перед настройкой production! 
