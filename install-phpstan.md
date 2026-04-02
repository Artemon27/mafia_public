# 🔬 Установка PHPStan для статического анализа PHP

## Установка

```bash
composer require --dev larastan/larastan
```

## Создание конфигурации

Создайте файл `phpstan.neon` в корне проекта:

```neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
        - config/
        - database/
        - routes/
        - tests/

    # Уровень анализа (0-9, где 9 самый строгий)
    level: 5

    # Игнорировать определенные ошибки
    ignoreErrors:
        - '#Call to an undefined method App\\Models\\[a-zA-Z0-9\\_]+::[a-zA-Z0-9\\_]+\(\)#'

    # Исключения
    excludePaths:
        - vendor/
        - node_modules/
        - bootstrap/cache/
        - storage/

    # Дополнительные правила
    checkMissingIterableValueType: false
    checkGenericClassInNonGenericObjectType: false
```

## Использование

```bash
# Анализ всего кода
./vendor/bin/phpstan analyse

# Анализ с более детальным выводом
./vendor/bin/phpstan analyse --verbose

# Анализ только app/ директории
./vendor/bin/phpstan analyse app/
```

## Интеграция в composer.json

Добавьте в секцию `scripts`:

```json
{
    "scripts": {
        "phpstan": "./vendor/bin/phpstan analyse",
        "phpstan-baseline": "./vendor/bin/phpstan analyse --generate-baseline"
    }
}
```

Тогда можно будет запускать:

```bash
composer phpstan
```

## Автоматическая установка

Выполните эту команду для установки PHPStan с базовой конфигурацией:

```bash
composer require --dev larastan/larastan && echo 'includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
    level: 5
    ignoreErrors: []' > phpstan.neon
``` 
