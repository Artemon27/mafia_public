#!/bin/bash

echo "🔬 Устанавливаем PHPStan для Laravel..."

# Установка PHPStan (Larastan)
echo "📦 Устанавливаем Larastan..."
composer require --dev larastan/larastan

# Создание конфигурации phpstan.neon
echo "⚙️ Создаем конфигурацию phpstan.neon..."
cat > phpstan.neon << 'EOF'
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
        - config/
        - database/
        - routes/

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
EOF

# Добавляем скрипты в composer.json
echo "📝 Добавляем скрипты в composer.json..."
if command -v jq >/dev/null 2>&1; then
    # Используем jq если доступен
    tmp=$(mktemp)
    jq '.scripts.phpstan = "./vendor/bin/phpstan analyse" | .scripts."phpstan-baseline" = "./vendor/bin/phpstan analyse --generate-baseline"' composer.json > "$tmp" && mv "$tmp" composer.json
else
    echo "💡 Добавьте в composer.json секцию scripts:"
    echo '  "phpstan": "./vendor/bin/phpstan analyse",'
    echo '  "phpstan-baseline": "./vendor/bin/phpstan analyse --generate-baseline"'
fi

# Первый запуск для проверки
echo "🧪 Запускаем первый анализ..."
vendor/bin/phpstan analyse || echo "⚠️ Найдены проблемы, но это нормально для первого запуска"

echo ""
echo "✅ PHPStan установлен и настроен!"
echo ""
echo "📋 Доступные команды:"
echo "  composer phpstan                    # Анализ кода"
echo "  vendor/bin/phpstan analyse          # Прямой запуск"
echo "  vendor/bin/phpstan analyse app/     # Анализ только app/"
echo "  vendor/bin/phpstan analyse --help   # Справка"
echo ""
echo "🔧 Настройка:"
echo "  Конфигурация: phpstan.neon"
echo "  Уровень анализа: 5 (средний)"
echo "  Для изменения уровня отредактируйте 'level' в phpstan.neon"
