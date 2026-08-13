# Classified Ads API

A Laravel REST API for classified ads. It imports OLX categories and dynamic fields, validates ads against those fields, and uses Sanctum token authentication.

## Features

- Register, log in, view the current user, and log out with Laravel Sanctum.
- Download OLX categories, fields, and choices into MySQL.
- Cache OLX API responses in Redis for three hours.
- Run an OLX sync manually or automatically every three hours.
- Create and manage ads with dynamic validation based on their category.
- Validate dependent choices, such as a model that belongs to the chosen brand.
- Read the local category tree and category fields through public API endpoints.

## Requirements

- PHP 8.3 or newer
- Composer
- MySQL
- Redis

## Setup

1. Install PHP packages.

   ```bash
   composer install
   ```

2. Create your environment file and application key.

   ```bash
   copy .env.example .env
   php artisan key:generate
   ```

3. Create a MySQL database named `olx_classified_ads`, then update the database values in `.env` if needed.

4. Start Redis and make sure these values remain in `.env`.

   ```env
   CACHE_STORE=redis
   OLX_CACHE_STORE=redis
   REDIS_HOST=127.0.0.1
   ```

5. Run the database migrations.

   ```bash
   php artisan migrate
   ```

6. Download the OLX data into the database.

   ```bash
   php artisan olx:sync-categories
   ```

7. Start the API server.

   ```bash
   php artisan serve
   ```

The API is now available at `http://127.0.0.1:8000/api/v1`.

## OLX sync and scheduler

Run this command when you want fresh category data. It clears the old OLX cache keys, downloads fresh data, and creates or updates records.

```bash
php artisan olx:sync-categories
```

Laravel schedules this command every three hours. During local development, keep this running in another terminal:

```bash
php artisan schedule:work
```

On a server, add this cron entry and let Laravel decide which scheduled tasks are due:

```cron
* * * * * cd /path/to/backend-classified-ads-api && php artisan schedule:run >> /dev/null 2>&1
```

## API quick start

Import [the Postman collection](docs/postman/Classified-Ads-API.postman_collection.json). Send **Register** or **Login** first. The collection stores the returned token automatically and sends it as a Bearer token for protected requests.

### Create an ad

First call `GET /categories` and `GET /categories/{category}/fields`. Use the returned `id` for `category_id`, field `attribute` names as keys, and option `external_value` values as choices.

```json
{
  "category_id": 1,
  "title": "Honda Accord 2020",
  "description": "Clean car in good condition.",
  "price": 12000,
  "fields": {
    "make": "26",
    "model": "17",
    "year": 2020
  }
}
```

Protected endpoints need this header:

```http
Authorization: Bearer YOUR_TOKEN
```

## Main endpoints

| Method | Endpoint | Authentication | Purpose |
| --- | --- | --- | --- |
| POST | `/auth/register` | No | Create an account and token |
| POST | `/auth/login` | No | Log in and receive a token |
| GET | `/auth/me` | Yes | View the current user |
| POST | `/auth/logout` | Yes | Remove the current token |
| GET | `/categories` | No | Read the active category tree |
| GET | `/categories/{category}/fields` | No | Read active category fields and choices |
| GET | `/ads` | Yes | List your ads; admins see every ad |
| POST | `/ads` | Yes | Create an ad |
| GET | `/ads/{ad}` | Yes | View an owned ad or, for admins, any ad |
| PUT | `/ads/{ad}` | Yes | Update an owned ad or, for admins, any ad |
| DELETE | `/ads/{ad}` | Yes | Delete an owned ad or, for admins, any ad |

All endpoints have the `/api/v1` prefix. For example: `GET /api/v1/categories`.

## Testing

Run the test suite with:

```bash
php artisan test
```

Format PHP files with:

```bash
vendor/bin/pint
```

## Documentation

- [Postman collection](docs/postman/Classified-Ads-API.postman_collection.json)
- [Software design](docs/software-design.md)
