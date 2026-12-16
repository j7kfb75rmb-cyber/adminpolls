# Admin Polls

Система публичных опросов: админ-панель (роли «Администратор» и «Аналитик»), публичная страница
по короткой ссылке, потоковый CSV-экспорт, статистика и REST API.

Вариант 2: код ссылки — 7 символов `A-Za-z0-9` без `0 O o 1 l I`, часовой пояс `Europe/Moscow`,
порог «подозрительного» — 3 с на вопрос, дополнительная функция B — пароль на короткую ссылку.

## Требования
PHP 8.2+ (расширения pdo_mysql, mbstring), Composer, MySQL 8, Laravel 12.

## Запуск
```bash
composer install
cp .env.example .env          # затем впишите DB_USERNAME / DB_PASSWORD
php artisan key:generate
# создайте базы admin_polls и admin_polls_test (utf8mb4 / utf8mb4_unicode_ci)
php artisan migrate:fresh --seed
php artisan serve
```
Админ-панель: http://127.0.0.1:8000/admin

| Роль | Логин | Пароль |
|---|---|---|
| Администратор | admin | toor |
| Аналитик | analyst | an@lyst-2026 |

Данные из папки `media` (категории и опросы) загружаются сидерами из `database/seeders/data/`.

## Тесты
Нужна отдельная база `admin_polls_test` (настроена в `phpunit.xml`).
```bash
php artisan test
```

## Полезные команды
```bash
php artisan polls:fake-responses {poll} {count}                  # случайные корректные прохождения
php -d memory_limit=128M artisan polls:fake-responses 1 50000    # проверка CSV на 50 000 прохождений
```

## Основные маршруты
| Метод | URL | Назначение |
|---|---|---|
| GET, POST | /admin/login | Вход |
| POST | /admin/logout | Выход |
| GET | /{code} | Страница опроса по короткой ссылке |
| POST | /{code} | Отправка ответов |
| GET | /admin/polls/{poll}/responses/export |