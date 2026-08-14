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
- **Redis** keeps OLX responses for three hours to reduce external API calls, and backs the rate limiter.
- **OLX API** is the external source for categories and dynamic fields.
- **Laravel Scheduler** triggers the OLX sync every three hours.
</details>

## Request lifecycle

Every API request passes through the same layers. Business logic lives in services, and no controller returns an Eloquent model directly.

```mermaid
flowchart TD
    In[HTTP request] --> Throttle{Within rate limit?}
    Throttle -- No --> E429[429 envelope]
    Throttle -- Yes --> Auth{Route needs a token?}
    Auth -- Yes, missing --> E401[401 envelope]
    Auth -- Yes, valid --> Form
    Auth -- No --> Form
    Form[Form Request<br/>static + dynamic rules] -- Invalid --> E422[422 envelope]
    Form -- Valid --> Policy{Ad policy allows?}
    Policy -- No --> E403[403 envelope]
    Policy -- Yes --> Controller[Controller]
    Controller --> Service[Service class]
    Service --> Db[(MySQL)]
    Controller --> Resource[API Resource]
    Resource --> Out[Success envelope]
```

<details>
<summary>Expand: where each concern lives</summary>

| Layer | Responsibility |
| --- | --- |
| `throttle` middleware | 5 requests a minute on the credential routes, 60 elsewhere. |
| `auth:sanctum` | Rejects missing or expired bearer tokens. |
| `StoreAdRequest` / `UpdateAdRequest` | All validation, including the rules built from the database. |
| `AdPolicy` | Ownership. A `before()` hook grants admins every ability. |
| Controllers | Wiring only. No business logic and no query building beyond scopes. |
| `AdCreationService`, `OlxCategorySyncService` | Persistence and external integration. |
| API Resources | The JSON shape. The database schema never leaks into the response. |
| `ApiResponse` + exception renderers | One envelope for success and failure alike. |
</details>

## Response envelope

```mermaid
flowchart LR
    subgraph Success
        S1["success: true"]
        S2["type: success"]
        S3["message"]
        S4["data"]
        S5["meta.pagination"]
    end
    subgraph Failure
        F1["success: false"]
        F2["type: error or validation_error"]
        F3["message"]
        F4["data: null"]
        F5["errors"]
    end
```

<details>
<summary>Expand: envelope rules</summary>

- Every response carries `success`, `type`, `message` and `data`.
- `meta.pagination` is added by list endpoints only. Records sit directly in `data`, never nested a second time.
- `errors` is added on 422 only, keyed by field. Dynamic field errors use the `fields.{attribute}` key.
- 401, 403, 404, 422 and 429 are all rendered through the same envelope by exception renderers, so a client parses one shape.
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
    C->>O: Get category tree
    O-->>C: Nested categories
    C->>R: Cache tree for 3 hours
    C->>O: Get fields, 25 categories per request
    O-->>C: Fields and nested choices, keyed per category
    C->>R: Cache fields per category for 3 hours
    C->>D: Create or update categories
    C->>D: Create or update fields and choices
    C-->>S: Print progress and summary
```

<details>
<summary>Expand: sync rules</summary>

The sync uses `external_id` values from OLX to find an existing record. A matching record is updated. A missing record is created. It does not delete existing records.

Two details matter for correctness:

- **Every HTTP call happens before any transaction opens.** Database transactions wrap writes only, so a slow external response never holds locks.
- **Field requests are batched**, 25 category IDs per call. The live tree holds 135 categories, so a cold sync makes about 6 requests rather than 135. Each category is still cached under its own key, so the three-hour TTL and per-category invalidation are unaffected.

The response carries a `common_category_fields` block alongside the per-category keys. Those shared fields are merged into every category, and a category-specific field wins when both define the same attribute.
</details>

<details>
<summary>Expand: why the request format differs from the assessment PDF</summary>

`config/olx.php` points at `https://api.olx.com.lb/api/v1`, which is **not** the URL printed in the assessment PDF. This was checked against the live service:

- The PDF's `https://www.olx.com.lb/api/categories/` returns **404**.
- `https://api.olx.com.lb/api/v1/categories` returns **200** with valid JSON.
- The PDF's extra query parameters are unnecessary. The keyed `flatFields` shape the parser expects is already the default.
- `flatChoices=true` is actively harmful here. It flattens the choice tree, hoisting every model to the top level with a `parentID` and removing the `children` arrays that `saveChoices()` recurses through. Sending it would leave every `parent_external_value` null and silently break the brand/model dependency.

All 135 categories in the live tree import their fields through the request format this project uses. The PDF's example category **61** no longer exists upstream; **23** and **327** do and both import cleanly.
</details>

## Create an ad

```mermaid
flowchart TD
    Request[POST /api/v1/ads] --> Auth{Valid Sanctum token?}
    Auth -- No --> Unauthorized[401 envelope]
    Auth -- Yes --> Resolve[Form request loads the category<br/>with its active fields and choices]
    Resolve --> Build[Build rules: static fields<br/>plus one rule set per category field]
    Build --> Validate[Laravel runs every rule]
    Validate --> After[after hook: unknown fields<br/>and parent choice dependencies]
    After -- Invalid --> Invalid[422 envelope with errors]
    After -- Valid --> Controller[Controller hands the loaded<br/>category to the service]
    Controller --> Transaction[Open transaction]
    Transaction --> Ad[Save ad]
    Ad --> Values[Upsert ad field values]
    Values --> Resource[AdResource]
    Resource --> Done[201 envelope]
```

<details>
<summary>Expand: how the dynamic rules are built</summary>

`DynamicAdFieldValidator` turns each stored field definition into Laravel rules, so the "dynamically built" requirement is satisfied inside normal Form Request validation rather than after the controller has been entered.

| Stored `type` | Generated rules |
| --- | --- |
| `enum`, single choice | `required`/`nullable`, `string`, `in:` the field's option values |
| `enum`, multiple choice | `required`/`nullable`, `array`, plus `in:` on each element |
| `integer` | `required`/`nullable`, `integer`, `min:`/`max:` from `minValue`/`maxValue` |
| `float` | `required`/`nullable`, `numeric`, `min:`/`max:` from `minValue`/`maxValue` |
| `boolean` | `required`/`nullable`, `boolean` |
| anything else | `required`/`nullable`, `string`, `min:`/`max:` from `minLength`/`maxLength` |

The category is loaded once per request and reused by `rules()`, `attributes()`, the after hook and the service.

Two checks cannot be expressed as plain rules and run in an `after` hook:

- **Unknown fields.** An attribute that does not belong to the category is rejected rather than silently dropped.
- **Parent choice dependencies.** See below.
</details>

<details>
<summary>Expand: parent-child validation</summary>

If the submitted `model` option has `parent_external_value: honda`, the request must also submit `make: honda`. A request with `make: toyota` and `model: accord` is rejected.

The check resolves the field that actually **owns** the parent option, then inspects that specific attribute's submitted value. It does not scan the whole payload, so an unrelated free-text field containing the string `honda` proves nothing.

If no field in the category owns the parent value, the dependency cannot be verified and the check is skipped rather than rejecting an otherwise valid ad.
</details>

## Data relationships

```mermaid
erDiagram
    USERS ||--o{ ADS : creates
    CATEGORIES ||--o{ ADS : classifies
    CATEGORIES ||--o{ CATEGORIES : parents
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

`ad_field_values` is unique on `(ad_id, category_field_id)`, so an ad holds at most one value per field. Updates upsert against that constraint and delete only the values the caller dropped.

Deleting a category is restricted while ads reference it; deleting an ad, a category field or an option cascades to its children.
</details>

## API access rules

```mermaid
flowchart LR
    Public[Public visitor] --> Categories[Read categories and fields]
    User[Logged-in user] --> OwnAds[Create and manage own ads]
    User --> MyAds[List own ads]
    Admin[Admin] --> AllAds[Read and manage every ad]
    Admin --> MyAds
```

<details>
<summary>Expand: route groups</summary>

- `/api/v1/auth/register` and `/api/v1/auth/login` are public and limited to 5 requests a minute.
- Category read endpoints are public so clients can build the ad form.
- Ad endpoints use `auth:sanctum`.
- `GET /api/v1/my-ads` is always scoped to the authenticated user, including for admins.
- `GET /api/v1/ads` returns the caller's own ads, or every ad when the caller is an admin.
- The ad policy permits an ad owner to view, update and delete an ad. A `before()` hook grants admins the same abilities without repeating the rule.
- Tokens are issued with abilities matching the holder's role and expire after seven days.
</details>
