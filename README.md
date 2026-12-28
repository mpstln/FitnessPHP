# Fitness PHP

Веб-приложение в тёмной теме для планирования силовых тренировок, отслеживания прогресса в зале, синхронизации с умными часами и автоматической выгрузки активностей в **Intervals.icu**.

## Возможности

- **База упражнений:** каталог на 1 969+ упражнений с умным поиском, избранным, 2D-картой мышц (М/Ж), созданием своих упражнений и полным персональным переопределением базовых.
- **Конструктор шаблонов:** настройка подходов, весов, повторений, времени отдыха и визуализация нагрузки по мышцам.
- **Трекер тренировок:** онлайн-режим с офлайн-кэшем в `localStorage`, таймерами отдыха/подходов, плавающим виджетом и автообновлением рабочих весов в шаблоне.
- **Календарь и почта:** планирование тренировок, подтверждение email и напоминания через Google Apps Script.
- **Синхронизация с часами:** мульти-привязка любых умных часов по одноразовому 6-значному коду, компактная выдача шаблонов и двусторонний обмен данными с пульсом.
- **Intervals.icu:** автоматическая генерация и отправка `.tcx`-файлов (`WeightTraining`) с пульсом, интервалами по упражнениям и расчётом RPE.

## Стек технологий

- **Backend:** PHP 8.3, Laravel 13, Laravel Sanctum
- **Frontend:** Blade, Tailwind CSS, Alpine.js, Chart.js, Vite
- **База данных:** MySQL 8 / TiDB Cloud (SQLite `:memory:` для тестов)
- **Инфраструктура:** Docker (Nginx + PHP-FPM + Supervisord), GitHub Actions

## API для подключения часов

Любое клиентское приложение для умных часов подключается к серверу по HTTPS через **Laravel Sanctum** в 4 шага:

1. **Привязка устройства (`POST /api/watch/pair`)**
   Пользователь берёт одноразовый 6-значный код в профиле на сайте (обновляется каждые 5 минут). Часы отправляют `{"code": "123456", "device": "My Watch"}` и получают постоянный Bearer-токен с правом `watch:sync`.
2. **Загрузка шаблонов (`GET /api/watch/routines`)**
   С заголовком `Authorization: Bearer <token>` часы получают компактный JSON со списком шаблонов (`t` — название, `ex` — упражнения с коротким именем `n`, отдыхом `rs` и подходами `s`: вес `w`, повторы `r`, время `d`, дистанция `km`, выполнено `c`).
3. **Проверка активной тренировки (`GET /api/watch/active`)**
   Возвращает текущую незавершённую тренировку (если она запущена с сайта или других часов) и флаг принудительной синхронизации (`sync: true`), если пользователь нажал «Синхронизировать» в профиле.
4. **Синхронизация и завершение (`POST /api/watch/workouts/sync`)**
   Часы отправляют прогресс или итог тренировки (`workout_id`, `routine_id`, `title`, `started_at_ts`, `finished`, `update_routine`, массив пульса `hr` и массив упражнений `ex`). При `finished: true` сервер пересчитывает статистику и выгружает тренировку в Intervals.icu.

## База данных и ресурсы

- [`database/data/exercises_merged.json`](database/data/exercises_merged.json) — русифицированный справочник упражнений с целевыми мышцами, инвентарём, техникой выполнения и сокращёнными названиями для экранов часов.
- [`public/data/body-paths.json`](public/data/body-paths.json) — векторные контуры мышечных групп для мужской и женской моделей тела.

## Структура проекта

```text
├── .github/workflows/          # CI (Pint + PHPUnit) и сборка Docker-образа
├── app/
│   ├── Console/Commands/       # Команда отправки напоминаний (workouts:send-reminders)
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Api/            # WatchApiController (REST API для умных часов)
│   │   │   ├── Auth/           # Регистрация, вход, сброс пароля и верификация email
│   │   │   └── ...             # Dashboard, Exercise, Routine, Workout, Calendar, Profile
│   │   └── Requests/           # Валидация форм
│   ├── Jobs/                   # Фоновая очередь отправки в Intervals.icu
│   ├── Models/                 # Eloquent-модели и логика агрегации статистики
│   └── Services/               # GasMailService (почта) и IntervalsIcuService (генератор .tcx)
├── database/
│   ├── data/                   # JSON-база упражнений
│   ├── migrations/             # Миграции таблиц БД
│   └── seeders/                # Сидер импорта упражнений
├── docker/                     # Конфигурации Nginx и Supervisord
├── public/                     # Статические ассеты, логотип и SVG-карта мышц
├── resources/
│   ├── css/fitness.css         # Дизайн-система на CSS-переменных
│   ├── js/components/          # Модули Alpine.js
│   └── views/                  # Blade-шаблоны
├── routes/                     # web.php, api.php, auth.php, console.php
└── tests/Feature/              # Автотесты
```

## Запуск проекта

### Локально

1. Клонируйте репозиторий и установите зависимости:

   ```bash
   git clone https://github.com/mpstln/FitnessPHP.git
   cd FitnessPHP
   composer install
   npm install
   ```

2. Скопируйте `.env.example` в `.env`, сгенерируйте ключ и заполните параметры подключения (все необходимые переменные указаны в `.env.example`):

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Примените миграции и загрузите справочник упражнений:

   ```bash
   php artisan migrate --seed
   ```

4. Соберите фронтенд и запустите сервер:

   ```bash
   npm run build
   php artisan serve
   ```

   *(Для фоновых повторов выгрузки в Intervals.icu дополнительно запустите `php artisan queue:work`).*

### Через Docker

```bash
docker build -t fitness-php .
docker run -p 8080:80 --env-file .env fitness-php
```

### Тесты и проверка стиля кода

```bash
php vendor/bin/pint --test
php artisan test
```
