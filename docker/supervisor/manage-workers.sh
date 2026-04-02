#!/bin/bash

# Скрипт для управления Laravel workers через Supervisor

case "$1" in
    "status")
        echo "=== Статус всех процессов ==="
        supervisorctl status
        ;;
    "restart")
        if [ -z "$2" ]; then
            echo "=== Перезапуск всех процессов ==="
            supervisorctl restart all
        else
            echo "=== Перезапуск $2 ==="
            supervisorctl restart $2
        fi
        ;;
    "stop")
        if [ -z "$2" ]; then
            echo "=== Остановка всех процессов ==="
            supervisorctl stop all
        else
            echo "=== Остановка $2 ==="
            supervisorctl stop $2
        fi
        ;;
    "start")
        if [ -z "$2" ]; then
            echo "=== Запуск всех процессов ==="
            supervisorctl start all
        else
            echo "=== Запуск $2 ==="
            supervisorctl start $2
        fi
        ;;
    "logs")
        if [ -z "$2" ]; then
            echo "Доступные логи:"
            echo "  - queue    (queue workers)"
            echo "  - reverb   (websocket server)"
            echo "  - schedule (task scheduler)"
        else
            case "$2" in
                "queue")
                    tail -f /var/www/html/storage/logs/queue-worker.log
                    ;;
                "reverb")
                    tail -f /var/www/html/storage/logs/reverb.log
                    ;;
                "schedule")
                    tail -f /var/www/html/storage/logs/schedule.log
                    ;;
                *)
                    echo "Неизвестный тип лога: $2"
                    echo "Доступные: queue, reverb, schedule"
                    ;;
            esac
        fi
        ;;
    "reload")
        echo "=== Перезагрузка конфигурации Supervisor ==="
        supervisorctl reread
        supervisorctl update
        ;;
    *)
        echo "Использование: $0 {status|restart|stop|start|logs|reload} [service_name]"
        echo ""
        echo "Команды:"
        echo "  status          - показать статус всех процессов"
        echo "  restart [name]  - перезапустить процесс(ы)"
        echo "  stop [name]     - остановить процесс(ы)"
        echo "  start [name]    - запустить процесс(ы)"
        echo "  logs [type]     - показать логи (queue|reverb|schedule)"
        echo "  reload          - перезагрузить конфигурацию"
        echo ""
        echo "Доступные сервисы:"
        echo "  laravel-queue-worker:*"
        echo "  laravel-reverb"
        echo "  laravel-schedule"
        ;;
esac
