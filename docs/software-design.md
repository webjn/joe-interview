# Software Design

This document explains how the Classified Ads API is organised. The diagrams use Mermaid. In GitHub, select a diagram to expand it; your browser zoom controls can make it larger or smaller. The sections below can also be expanded and minimized.

## System overview

```mermaid
flowchart LR
    Client[Web or mobile client]
    Api[Laravel API]
    Mysql[(MySQL)]
    Redis[(Redis)]
    Olx[OLX API]
    Scheduler[Laravel Scheduler]

    Client --> Api
    Api --> Mysql
    Api --> Redis
    Api --> Olx
    Scheduler -->|Every 3 hours| Api
```

<details>
<summary>Expand: what each part does</summary>

- **Client** calls the versioned API endpoints.
- **Laravel API** authenticates users, validates data, and returns JSON responses.
- **MySQL** stores users, categories, fields, options, ads, and field values.
- **Redis** keeps OLX responses for three hours to reduce external API calls.
- **OLX API** is the external source for categories and dynamic fields.
- **Laravel Scheduler** triggers the OLX sync every three hours.
</details>

## OLX category sync

```mermaid
sequenceDiagram
    participant S as Scheduler or terminal
    participant C as olx:sync-categories
    participant R as Redis
    participant O as OLX API
    participant D as MySQL

    S->>C: Start sync
    C->>R: Remove old OLX cache keys
    C->>O: Get categories and fields
    O-->>C: Categories, fields, and choices
    C->>R: Cache responses for 3 hours
    C->>D: Create or update categories
    C->>D: Create or update fields and choices
    C-->>S: Print progress and summary
```

<details>
<summary>Expand: sync rules</summary>

The sync uses `external_id` values from OLX to find an existing record. A matching record is updated. A missing record is created. It does not delete existing records.
</details>

## Create an ad

```mermaid
flowchart TD
    Request[POST /api/v1/ads] --> Auth{Valid Sanctum token?}
    Auth -- No --> Unauthorized[401 response]
    Auth -- Yes --> Basic[Check title, description, price, category]
    Basic --> Fields[Load active fields and choices]
    Fields --> Dynamic[Validate required fields, types, options, and parent choices]
    Dynamic -- Invalid --> Invalid[422 validation response]
    Dynamic -- Valid --> Transaction[Start database transaction]
    Transaction --> Ad[Save ad]
    Ad --> Values[Save ad field values]
    Values --> Done[201 created response]
```

<details>
<summary>Expand: parent-child validation example</summary>

If the submitted model option has `parent_external_value: honda`, the request must also submit `make: honda`. A request with `make: toyota` and `model: accord` is rejected.
</details>

## Data relationships

```mermaid
erDiagram
    USERS ||--o{ ADS : creates
    CATEGORIES ||--o{ ADS : classifies
    CATEGORIES ||--o{ CATEGORY_FIELDS : has
    CATEGORY_FIELDS ||--o{ CATEGORY_FIELD_OPTIONS : offers
    ADS ||--o{ AD_FIELD_VALUES : stores
    CATEGORY_FIELDS ||--o{ AD_FIELD_VALUES : describes
```

<details>
<summary>Expand: main tables</summary>

| Table | Purpose |
| --- | --- |
| `users` | Account details, password, and `user` or `admin` role. |
| `categories` | OLX categories, including the parent external ID for the tree. |
| `category_fields` | Dynamic fields for a category, such as make or year. |
| `category_field_options` | Valid values for enum fields. A child option stores its parent value. |
| `ads` | Main ad details and owner. |
| `ad_field_values` | Values submitted for the dynamic fields of one ad. |
</details>

## API access rules

```mermaid
flowchart LR
    Public[Public visitor] --> Categories[Read categories and fields]
    User[Logged-in user] --> OwnAds[Create and manage own ads]
    Admin[Admin] --> AllAds[Read and manage every ad]
```

<details>
<summary>Expand: route groups</summary>

- `/api/v1/auth/register` and `/api/v1/auth/login` are public.
- Category read endpoints are public so clients can build the ad form.
- Ad endpoints use `auth:sanctum`.
- The ad policy permits an ad owner or an admin to view, update, and delete an ad.
</details>
