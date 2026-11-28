# WeatherTrack — оновлення v2 (28.11.2026)

## Оновлення існуючого проєкту (Windows PowerShell)

Збережіть поточні `.env`, `.git`, `backend/vendor`, `frontend/node_modules` та PostgreSQL volume. Не виконуйте `down -v`, `migrate:fresh` або `db:wipe`.

1. У корені поточного репозиторію зробіть резервну копію БД та зупиніть процеси, які її змінюють:

```powershell
docker compose stop scheduler queue-worker backend
docker compose exec postgres pg_dump -U weather_user -d weather_db -Fc -f /tmp/weather-before-v2.dump
docker cp weather-postgres:/tmp/weather-before-v2.dump "$env:USERPROFILE\Desktop\weather-before-v2.dump"
git status
```

Збережіть також свої незакомічені файли (окрема копія або commit). Розпакуйте **weathertrack-v2-update.zip** поверх поточного репозиторію, не поверх нової порожньої папки. Наприклад, якщо ZIP знаходиться в Downloads:

```powershell
Expand-Archive -LiteralPath "$env:USERPROFILE\Downloads\weathertrack-v2-update.zip" -DestinationPath . -Force
docker compose config --quiet
docker compose run --rm --no-deps backend php artisan migrate
docker compose up -d --build
docker compose exec backend php artisan optimize:clear
docker compose exec backend php artisan migrate:status
docker compose ps
```

Якщо міграція або запуск не пройшли, зупиніться та перевірте помилку; не очищайте БД.

2. Перший запуск оновлених алгоритмів (після міграцій):

```powershell
docker compose exec backend php artisan weather:ingest
docker compose exec backend php artisan weather:forecast-range --from=1 --to=24 --algorithm=historical_average
docker compose exec backend php artisan weather:forecast-range --from=1 --to=24 --algorithm=similar_conditions
docker compose exec backend php artisan weather:validate
docker compose exec backend php artisan weather:aggregate
docker compose exec backend php artisan weather:backtest --city=1 --stride=6
```

Для свіжої БД спочатку `php artisan db:seed` і `weather:import-archive --days=30`. Для вже заповненої БД повторно seed запускати не треба. Якщо kNN має менше трьох аналогів, команда повідомить про недостатність даних і не створить фіктивний прогноз. Historical Moving Average потребує щонайменше 7 погодинних значень для відповідної години за останні 14 днів. При першому імпорті 14 днів перевірте `inserted`, помилки та `skipped`.

3. У другому терміналі: `cd frontend`, `npm.cmd install` (якщо потрібно), `npm.cmd run dev`. Відкрийте http://localhost:5173. API: http://localhost:8000/api/weather/1/forecast?algorithm=historical_average та аналогічно для similar_conditions. У статистиці можна обрати джерело й версію алгоритму. Версія v1 показує вже накопичені перевірки; v2 почне заповнюватися після 24 годин від генерації та появи відповідних даних. Backtesting v2 доступний відразу після імпорту архіву.

4. Пошта: локальний Mailpit http://localhost:8025. Перевірка SMTP: `docker compose exec backend php artisan weather:mail-test demo@example.test`. Це тест транспорту, а не тригера. Створіть правило в UI та перевірте спрацювання на новому переході через поріг. Mailpit не доставляє листи зовнішнім адресатам; для справжнього SMTP задайте змінні WEATHER_MAIL_HOST, WEATHER_MAIL_PORT, WEATHER_MAIL_SCHEME, WEATHER_MAIL_USERNAME, WEATHER_MAIL_PASSWORD у кореневому `.env`, не комітьте їх. Повторно виконайте `docker compose up -d`.

## Чисте встановлення (повний ZIP)

Повний ZIP не містить секретів, Git, встановлених залежностей або БД. Розпакуйте окремо. Створіть `.env` з `.env.example` та `backend/.env` з `backend/.env.example`. Задайте однаковий пароль PostgreSQL (Compose передає його до backend). Для окремої БД використайте інше ім'я Compose-проєкту і змініть порти/імена контейнерів, якщо поточні зайняті. Не використовуйте його для заміни робочого volume. Підніміть postgres, встановіть залежності `docker compose run --rm --no-deps backend composer install --no-interaction`, створіть ключ `docker compose run --rm --no-deps backend php artisan key:generate`, виконайте міграції та `db:seed`, потім `docker compose up -d --build` і кроки 2–4.

## Модель і методологія

- v2: історичне середнє для тієї самої години (7–14 зразків за останні 14 діб), скориговане лінійним трендом методом найменших квадратів; kNN — лише кандидати з |ΔP| ≤ 3 гПа та |ΔH| ≤ 5 відсоткових пунктів, мінімум 3 кандидати, до 5 найближчих, ваги обернені відстані. Історична пара не може включати майбутнє відносно моменту прогнозування.
- Власний прогноз на горизонти 1–24 год, оцінка впевненості евристична. Немає вигаданих нулів або прогнозу вітру. Старі прогнози v1 залишаються в БД; нові v2 не перезаписують старі випуски. Історичний експеримент виконувати через backtesting, а не штучне датування live прогнозів.
- Open-Meteo model — оперативна погодинна серія модельних оцінок; ERA5 — архівний реаналіз, що надходить із затримкою; synthetic — тестові дані. Це не незалежні вимірювання метеостанцій. Старі actual_temp без підтвердженого джерела позначено legacy, не перейменовано на ERA5. Не порівнюйте метрики різних версій/джерел як рівноцінні; кNN може мати меншу кількість доступних прогнозів.
- UTC у БД та Scheduler; щоденний rollup попередньої UTC-доби о 00:05. Після 24 годин від випуску виконується оцінка за доступними погодинними даними, окрема ERA5-перевірка після надходження архіву.
- Frontend React + Sanctum збережено, а не переписано на Blade/Breeze. Це архітектурне відхилення від буквального ТЗ; узгодити з викладачем.
- Не повторюйте seed у робочій БД. Seeder дає 180 днів synthetic для нової БД; джерела розділено унікальністю city/time/source.
- Перед зміною коду старий backtesting Києва: MAE HA 2.947/2.981/3.026/3.211 та kNN 0.262/1.926/2.307/2.511 для 1/6/12/24 год, 88 тестів на комбінацію. Це baseline, а не результати v2.

## Перевірка

У середовищі підготовки перевірено PHP syntax, JS/JSX syntax, YAML parse та чисті алгоритми на детермінованих прикладах. Повний Docker запуск, реальний PostgreSQL, Vite build та доставка SMTP потребують перевірки на вашому ПК. Для тестів створіть/перевірте окрему БД `weather_db_test`, а не `weather_db`; переконайтеся, що `phpunit.xml` примусово використовує тестову БД, після чого `docker compose exec backend php artisan test`. Не запускайте RefreshDatabase на робочій базі.
