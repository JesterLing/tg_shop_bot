<img align="right" width="129" height="61" src="https://github.com/JesterLing/tg_shop_bot/assets/29150943/891acc85-2938-40c5-aca6-864bbb7b2ec6">

# Telegram-магазин цифрових товарів

Бот продає ключі, акаунти, тексти й файли за Telegram Stars та видає їх у чаті після оплати. Один екземпляр обслуговує один магазин. Сервер працює на PHP 8.3 без фреймворку, адмінпанель — на React, база даних — MySQL 8.4.

**English** — A self-hosted Telegram shop for digital goods. Buyers pay in Telegram Stars and receive their purchases in chat. A Ukrainian React dashboard manages the catalog, orders, refunds and broadcasts.

[Демо адмінпанелі](https://jesterling.github.io/tg_shop_bot/#/dashboard) показує інтерфейс. Сервер до демо не підключений.

## Можливості за специфікацією

- **Каталог.** Вкладені категорії, фото, описи, залишки й знижки за кількість. Ціни — цілі числа в Stars (`XTR`). Інтерфейс бота доступний українською, англійською й російською. Мову можна змінити командою `/language`. Тексти товарів і категорій мають одну мову.
- **Продаж.** Бот резервує товар на 15 хвилин, перевіряє суму та покупця перед оплатою й обробляє кожен платіж один раз. Покупець бачить історію, статуси й може знову відкрити видане, доки кошти не повернено.
- **Видача.** Файли до 50 МБ, текст, блоки з роздільником або окремі рядки. Довгий текст надходить як файл `.txt`. Після трьох невдалих спроб за п’ять хвилин бот ініціює повернення Stars і сповіщає адміністраторів.
- **Підтримка.** Команда `/terms` показує умови продажу. Повідомлення з `/support` та `/paysupport` отримують адміністратори. Щоб відповісти покупцеві, скористайтеся функцією «Відповісти» в Telegram.
- **Адмінпанель.** Каталог, покупки, повне повернення коштів, виручка, продажі, повернення й топ-10 товарів за період. Розсилки показують прогрес, підтримують скасування та продовжуються після перезапуску.
- **Налаштування.** Адміністратори, вітання, текст після покупки, умови продажу, режим обслуговування та сповіщення про продажі, помилки й малий залишок. Типовий поріг — 3 одиниці.

## Підготовка

Команди нижче розраховані на Bash. Починайте з кореня репозиторію.

```bash
git clone https://github.com/JesterLing/tg_shop_bot
cd tg_shop_bot
(umask 077 && cp .env.example .env)
```

Згенеруйте чотири різні значення для `KEY`, `SETUP_CODE`, `DB_PASSWORD` та `DB_ROOT_PASSWORD`. Для кожного виконайте `openssl rand -hex 32` окремо й запишіть результат у відповідне поле `.env`. Збережіть `KEY` під час оновлень і відновлення. Від нього залежать авторизація й секрет webhook. `SETUP_CODE` потрібен для першого налаштування. Не додавайте `.env` до Git. Зберігайте захищену копію окремо від резервних копій даних.

## Локальний запуск

Потрібні PHP 8.3 з `pdo_mysql`, `gd`, `zip`, `mbstring`, `curl` та `pcntl` для воркера, Composer 2, Node.js 24 і MySQL 8.4. Для воркера використовуйте Linux або WSL. PHP та сеанс MySQL мають працювати в UTC.

1. Створіть порожню базу `tg_shop` й користувача `shop` з правами на цю базу. У `.env` вкажіть `DB_HOST=127.0.0.1`, локальний порт, назву бази, користувача та його пароль. Для локального перегляду встановіть `APP_URL=http://127.0.0.1:8080`.
2. Один раз імпортуйте схему в порядку імен файлів. Установіть залежності, зберіть панель і запустіть сервер.

```bash
export COMPOSER_HOME="$PWD/.cache/composer" npm_config_cache="$PWD/.cache/npm"
cat server/import/*.sql | mysql -h 127.0.0.1 -P 3306 -u shop -p tg_shop
mkdir -p server/storage/files server/logs public/Upload public/Download
(cd server && composer install)
(cd client && npm ci && npm run prod)
php -d date.timezone=UTC -d upload_max_filesize=50M -d post_max_size=55M -S 127.0.0.1:8080 -t public
```

3. В іншому терміналі з кореня запустіть `php server/worker.php`. Воркер знімає прострочені резерви, повторює видачу й виконує розсилки. Для автоматичного перезбирання панелі запустіть `npm run watch` у `client/`.
4. Відкрийте [локальну панель](http://127.0.0.1:8080/). Локальний HTTP підходить для перегляду. Для webhook та входу через Telegram потрібна публічна адреса HTTPS у `APP_URL`.

## Розгортання на VPS

1. Підготуйте Linux із Docker Engine і Docker Compose v2. Спрямуйте запис DNS `A` домену на VPS. Якщо є `AAAA`, перевірте також IPv6. Відкрийте TCP-порти 80 і 443. Порт MySQL залишається у внутрішній мережі Compose.
2. Виконайте кроки з розділу «Підготовка» на VPS. У `.env` запишіть домен без протоколу в `DOMAIN`, відповідну адресу виду `https://shop.example.com` без кінцевої косої риски в `APP_URL` і свою пошту в `LETSENCRYPT_EMAIL`. Залиште `DB_HOST=mysql`, `DB_PORT=3306` і `DB_CHARSET=utf8mb4`. Для застосунку використовуйте окремого користувача, наприклад `shop`.
3. Ознайомтеся з [умовами Let’s Encrypt](https://letsencrypt.org/repository/). Certbot приймає їх під час запуску. Перевірте конфігурацію та запустіть сервіси. MySQL імпортує `server/import/*.sql` лише в порожній том. PHP і воркер використовують спільний образ. Статичні файли панелі входять до образу nginx.

```bash
docker compose config --quiet
docker compose build --pull php nginx
docker compose up -d
docker compose ps
docker compose logs --tail=50 certbot nginx
```

4. **Перший сертифікат.** nginx спочатку приймає HTTP-запити для перевірки домену. Certbot автоматично запитує сертифікат через [HTTP-01](https://eff-certbot.readthedocs.io/en/stable/using.html#webroot). Протягом 30 секунд після видачі nginx вмикає HTTPS. Якщо перевірка не вдалася, виправте DNS або доступ до порту 80 і виконайте `docker compose restart certbot`.
5. **Поновлення.** Certbot перевіряє сертифікат кожні 12 годин. Після заміни сертифіката nginx перевіряє конфігурацію й перечитує її автоматично. Залиште порт 80 відкритим. Перевірте конфігурацію та пробне поновлення після першої видачі.

```bash
docker compose exec nginx nginx -t
docker compose exec certbot certbot renew --dry-run
```

6. Створіть бота в @BotFather. Відкрийте `https://ваш-домен/welcome`, введіть `SETUP_CODE` і дані бота. Напишіть боту `/start`, виберіть адміністратора та завершіть налаштування. Адреса webhook — `APP_URL/hook.php`. Для наступних входів надішліть боту `/admin` і відкрийте одноразове посилання протягом п’яти хвилин.
7. До відкриття магазину заповніть умови продажу та перевірте `/terms`, `/support` і `/paysupport`. Додайте категорію, товар і запас для видачі.

**Оновлення.** Зробіть резервну копію, оновіть файли репозиторію й повторіть `docker compose build --pull php nginx` та `docker compose up -d` у тому самому каталозі. Для наявної бази окремо перевірте зміни схеми. Код оновлюється з образів, а дані, журнали й сертифікати зберігаються в іменованих томах. Команда `docker compose down -v` видаляє ці томи.

## Тести та CI

Підготуйте **окрему порожню тестову базу** MySQL 8.4 і користувача з правами лише на неї. Тести можуть очищати дані. У прикладі MySQL слухає локальний порт `33306`. Відповіді Telegram у тестах підмінені.

```bash
export COMPOSER_HOME="$PWD/.cache/composer" npm_config_cache="$PWD/.cache/npm"
export TEST_DB_HOST=127.0.0.1 TEST_DB_PORT=33306
export TEST_DB_DATABASE=tg_shop_test TEST_DB_USERNAME=shop_test
read -rsp 'Пароль тестової бази: ' TEST_DB_PASSWORD
export TEST_DB_PASSWORD
(cd server && composer validate && composer install && composer audit)
git ls-files -z -- '*.php' | xargs -0 -n 1 php -l
(cd server && composer test)
(cd client && npm ci && npm audit --omit=dev --audit-level=high && npm run prod)
```

GitHub Actions запускає перевірки PHP з MySQL та збирання React двома незалежними завданнями на кожен push і pull request.

## Резервна копія

Заплануйте коротку перерву. Щоб база та файли відповідали одному моменту, на час копіювання призупиніть PHP і воркер. Наведений блок знову запускає їх і в разі помилки.

```bash
(
  set -eu
  umask 077
  dir="backups/$(date -u +%Y%m%dT%H%M%SZ)"
  mkdir -p "$dir"
  trap 'docker compose start php worker' EXIT
  docker compose stop php worker
  docker compose exec -T mysql sh -c \
    'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump -u "$MYSQL_USER" --single-transaction --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE"' > "$dir/db.sql"
  docker compose run --rm -T --no-deps php tar -czf - \
    server/storage public/Upload public/Download > "$dir/files.tar.gz"
  test -s "$dir/db.sql"
  tar -tzf "$dir/files.tar.gz" > /dev/null
)
```

До архіву входять приватні файли з `server/storage/files`, фотографії та завантаження. Зашифруйте копії, перенесіть їх за межі VPS і періодично перевіряйте відновлення в ізольованому середовищі. Для відновлення потрібні SQL-дамп, архів відповідної дати та збережені налаштування з початковим `KEY`.
