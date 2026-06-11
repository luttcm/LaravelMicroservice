# Notification Service

Микросервис уведомлений на Laravel 11 с поддержкой SMS и Email, приоритезацией трафика, дедубликацией и асинхронной обработкой через RabbitMQ.

## Архитектура

Сервис реализован по CQRS-подобному принципу: команды (отправка уведомлений) обрабатываются асинхронно через очередь, а запросы (статусы, история) читаются напрямую из базы данных. В основе лежит слоистая архитектура, так как использование более сложных архитектур тут излишне.

**Входящий запрос** попадает в Laravel (PHP 8.3) через Nginx. Контроллер валидирует данные, создаёт запись в PostgreSQL и отправляет задачу в RabbitMQ. Для каждого уведомления генерируется UUID, а idempotency_key проверяется через Redis (SET с TTL 24 часа) и уникальный индекс в базе данных — это гарантирует защиту от дубликатов даже при повторной отправке.

**Асинхронная обработка** выполняется воркером под управлением Laravel Horizon. В RabbitMQ настроены две очереди: `high_priority` для транзакционных уведомлений (коды подтверждения, платежи) и `default` для маркетинговых (рассылки, промо). Приоритет выбирается параметром `priority` в запросе. Job использует exponential backoff (5, 15, 30 секунд) и максимум 3 попытки, а middleware `RateLimited` ограничивает отправку 50 уведомлениями в минуту через Redis.

**Доставка** выполняется через провайдеры — `SmsProvider` и `EmailProvider`. В текущей реализации это mock-провайдеры с симуляцией задержки и заданным процентом успеха (85% для SMS, 90% для Email). Каждый шаг обработки логируется в таблицу `notification_logs`: статус меняется с `queued` на `sent`, а затем на `delivered` или `dropped`.

**Хранение.** PostgreSQL 16 содержит две таблицы: `notifications` (данные уведомления) и `notification_logs` (аудит изменений статуса). Redis используется для кеша idempotency-ключей и для rate limiting.

## Быстрый старт

### Требования

- Docker и Docker Compose
- Make (опционально)

### Запуск

```bash
git clone <repo-url>
cd laraMicro

cp .env.example .env

docker-compose up -d

docker-compose exec app composer install

docker-compose exec app php artisan key:generate

docker-compose exec app php artisan migrate

docker-compose exec app php artisan horizon
```

Так же необходимо создать очереди в RabbitMQ

### Проверка

```bash
curl http://localhost:8080/api/health

curl -X POST http://localhost:8080/api/notifications/send \
  -H "Content-Type: application/json" \
  -d '{
    "channel": "sms",
    "recipients": ["+79001234567"],
    "message": "Тестовое уведомление",
    "priority": "transactional",
    "idempotency_key": "test-1"
  }'
```

## API

### Эндпоинты

| Метод | Путь | Описание |
|-------|------|----------|
| GET | `/api/health` | Проверка состояния сервиса |
| POST | `/api/notifications/send` | Отправка уведомления(й) |
| GET | `/api/notifications/{id}` | Статус уведомления |
| GET | `/api/notifications/subscriber/{recipient}` | История подписчика |

### Документация

- [OpenAPI спецификация](docs/openapi.yaml)
- [Postman коллекция](docs/postman-collection.json)
- **Redoc UI** — после запуска проекта доступен по адресу [http://localhost:8081](http://localhost:8081) (интерактивная визуализация OpenAPI спецификации)

## Приоритезация трафика

| Приоритет | Очередь RabbitMQ | Примеры |
|-----------|-----------------|---------|
| `transactional` | `high_priority` | Коды подтверждения, уведомления о платежах |
| `marketing` | `default` | Рассылки, промо-акции |

## Дедубликация

- **Idempotency key** — обязательный параметр каждого запроса
- **Redis SET** с TTL 24 часа — быстрая проверка дубликатов
- **Уникальный индекс** `idempotency_key` в PostgreSQL — защита от race condition
- При повторном запросе возвращается существующее уведомление (status: `delivered`)

## Статусы уведомлений

- `queued` — поставлено в очередь
- `sent` — отправлено провайдеру
- `delivered` — успешно доставлено
- `dropped` — ошибка доставки

## Тестирование

```bash
php artisan test

php artisan test --testsuite=Unit

php artisan test --testsuite=Feature

php artisan test --coverage
```

## CI/CD

GitHub Actions настроен в [`.github/workflows/ci.yml`](.github/workflows/ci.yml):

- **lint** — composer validate, PHPStan (level 5)
- **test** — PHPUnit (SQLite in-memory)

## Docker

```bash
docker-compose up -d --build

docker-compose logs -f app worker

docker-compose down

docker-compose down -v && docker-compose up -d
```

## Структура проекта

```
├── app/
│   ├── DTOs/              # Data Transfer Objects
│   ├── Enums/             # Перечисления (Channel, Priority, Status)
│   ├── Exceptions/        # Исключения (IdempotencyException)
│   ├── Http/
│   │   ├── Controllers/   # NotificationController
│   │   ├── Requests/      # SendNotificationRequest
│   │   └── Resources/     # API Resources
│   ├── Jobs/              # SendNotificationJob + Middleware
│   ├── Models/            # Notification, NotificationLog
│   ├── Repositories/      # NotificationRepository
│   ├── Services/          # NotificationService, IdempotencyService
│   │   └── Providers/     # SmsProvider, EmailProvider
│   └── Traits/            # HasUuid
├── config/                # Laravel configs
├── database/
│   ├── factories/         # NotificationFactory
│   └── migrations/        # Миграции БД
├── docker/                # Dockerfile, nginx.conf, php.ini
├── docs/                  # OpenAPI, Postman
├── routes/                # api.php
└── tests/                 # Unit + Feature тесты
