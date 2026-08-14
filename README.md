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

5. Run the database migrations and seed the demo accounts.

    ```bash
    php artisan migrate --seed
    ```

    The seeder creates three accounts, all with the password `password123`:

    | Email               | Role  |
    | ------------------- | ----- |
    | `admin@example.com` | admin |
    | `jane@example.com`  | user  |
    | `john@example.com`  | user  |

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

## API quick start

Import [the Postman collection](docs/postman/Classified-Ads-API.postman_collection.json). It has 19 requests across 5 folders and 56 saved example responses — the success path and every failure path for each request, all captured from the running API rather than written by hand.

| Folder            | Covers                                         |
| ----------------- | ---------------------------------------------- |
| 0. Service        | Root descriptor and `/up` health probe         |
| 1. Authentication | Register, login, profile, logout               |
| 2. Categories     | Public reads used to build an ad form          |
| 3. Ads            | The protected CRUD surface, including `my-ads` |
| 4. OLX Upstream   | The **external** OLX API the sync imports from |

Nothing needs copying by hand. The collection variables (`access_token`, `category_id`, `ad_id`) fill in automatically as you go:

1. **Authentication → Login** — saves `access_token`.
2. **Categories → List Categories** — saves the first leaf `category_id`.
3. **Categories → Category Fields** — shows which `fields` that category expects.
4. **Ads → Create Ad** — saves the new `ad_id`.

Every other request is then ready to send. To read a response without sending anything, open a request and use the examples dropdown at the top right.

Log in as `admin@example.com` to see **List All Ads** return every ad, or as `john@example.com` against one of jane's ads to reproduce the 403 examples.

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

| Method | Endpoint                        | Authentication | Purpose                                   |
| ------ | ------------------------------- | -------------- | ----------------------------------------- |
| POST   | `/auth/register`                | No             | Create an account and token               |
| POST   | `/auth/login`                   | No             | Log in and receive a token                |
| GET    | `/auth/me`                      | Yes            | View the current user                     |
| POST   | `/auth/logout`                  | Yes            | Remove the current token                  |
| GET    | `/categories`                   | No             | Read the active category tree             |
| GET    | `/categories/{category}/fields` | No             | Read active category fields and choices   |
| GET    | `/my-ads`                       | Yes            | List your own ads, paginated              |
| GET    | `/ads`                          | Yes            | List your ads; admins see every ad        |
| POST   | `/ads`                          | Yes            | Create an ad                              |
| GET    | `/ads/{ad}`                     | Yes            | View an owned ad or, for admins, any ad   |
| PUT    | `/ads/{ad}`                     | Yes            | Update an owned ad or, for admins, any ad |
| DELETE | `/ads/{ad}`                     | Yes            | Delete an owned ad or, for admins, any ad |

All endpoints have the `/api/v1` prefix. For example: `GET /api/v1/categories`.

List endpoints accept `?per_page=` between 1 and 100, defaulting to 15.

## Response shape

Every response, success or failure, uses the same envelope. Records are shaped by
API Resources, and paginated endpoints put the page information under `meta`.

```json
{
    "success": true,
    "type": "success",
    "message": "Your ads loaded successfully.",
    "data": [{ "id": 1, "title": "Honda Accord 2020", "fields": [] }],
    "meta": {
        "pagination": {
            "current_page": 1,
            "per_page": 15,
            "total": 1,
            "last_page": 1
        }
    }
}
```

Failures use the same keys with `"success": false` and a `type` of `error` or
`validation_error`, plus an `errors` object on 422.

## Rate limits

| Scope                           | Limit                  |
| ------------------------------- | ---------------------- |
| `/auth/register`, `/auth/login` | 5 requests per minute  |
| Everything else under `/api`    | 60 requests per minute |

Authenticated callers are keyed by user ID, guests by IP. Exceeding a limit
returns `429` in the standard envelope.

## OLX API endpoint

`config/olx.php` points at `https://api.olx.com.lb/api/v1`, which is **not** the
URL printed in the assessment PDF. That was checked against the live service:

- The PDF's `https://www.olx.com.lb/api/categories/` returns **404**.
- `https://api.olx.com.lb/api/v1/categories` returns **200** with valid JSON.
- The PDF's extra query parameters are unnecessary here, and `flatChoices=true`
  is actively harmful: it flattens the choice tree and removes the `children`
  arrays the sync uses to record which model belongs to which brand.
- All **135** categories in the live tree import their fields through the
  request format this project uses.

The PDF's example category **61** (Apartments & Villas for Rent) no longer exists
in the live taxonomy; **23** and **327** do and both import cleanly.

## Testing

Run the test suite with:

```bash
php artisan test
```

The suite is hermetic — it uses an in-memory SQLite database, an array cache, and
fakes every outbound HTTP call. The one test that needs a running Redis server is
excluded by default and can be run on demand:

```bash
php artisan test --group=redis
```

Format PHP files with:

```bash
vendor/bin/pint
```

## Documentation

- [Postman collection](docs/postman/Classified-Ads-API.postman_collection.json)
- [Software design](docs/software-design.md)
