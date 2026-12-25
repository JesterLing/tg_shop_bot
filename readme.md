<img align="right" width="129" height="61" src="https://github.com/JesterLing/tg_shop_bot/assets/29150943/891acc85-2938-40c5-aca6-864bbb7b2ec6">

# Telegram bot shop

Sells digital goods (keys, texts, files) for Telegram Stars and delivers them in the chat right after payment. The bot speaks Ukrainian, English and Russian; the admin panel is in Ukrainian.

Frontend - React. Backend - PHP 8.3, MySQL 8.4

Example of admin panel - [HERE](https://jesterling.github.io/tg_shop_bot/#/dashboard) (It has no server part: the data is invented and changes disappear after a reload. [2023 version](https://jesterling.github.io/tg_shop_bot/2023/))

## Installation

You need a server with Docker, a domain pointing to it and open ports 80 and 443.

```
git clone https://github.com/JesterLing/tg_shop_bot
cd tg_shop_bot
cp .env.example .env
```

Edit the `.env` file: `DOMAIN`, `APP_URL` (`https://` + the same domain) and `LETSENCRYPT_EMAIL`. For `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `KEY` and `SETUP_CODE` use different random strings (`openssl rand -hex 32`). Do not change `KEY` later.

```
docker compose up -d --build
```

The HTTPS certificate is issued automatically. Create a bot in [@BotFather](https://t.me/BotFather), open `https://your-domain/welcome` and enter `SETUP_CODE` and the bot token. After that, send `/admin` to the bot to sign in.

## Tests

Use a separate empty MySQL database, the tests erase its data. Set `TEST_DB_HOST`, `TEST_DB_PORT`, `TEST_DB_DATABASE`, `TEST_DB_USERNAME` and `TEST_DB_PASSWORD`, then run `composer install && composer test` in `server` and `npm ci && npm test` in `client`.
