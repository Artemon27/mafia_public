FROM mysql:8.4

# Копируем конфигурационный файл с правильными правами
COPY my.cnf /etc/mysql/conf.d/my.cnf

# Устанавливаем правильные права доступа
RUN chmod 644 /etc/mysql/conf.d/my.cnf && \
    chown root:root /etc/mysql/conf.d/my.cnf

# Экспонируем стандартный порт MySQL
EXPOSE 3307
