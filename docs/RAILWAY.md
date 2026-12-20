# Railway API deployment

Use `Dockerfile.railway` for the API service. The image includes the MongoDB and SQLite PHP drivers and listens on port 8080. The web client is hosted separately.

Mount a persistent volume at `/var/www/storage`. The startup script creates Laravel's storage directories, initializes the SQLite file when needed, and runs forward migrations after Railway mounts the volume. The same volume holds uploaded covers under `app/public`.

| Service setting | Value or source |
| --- | --- |
| `RAILWAY_DOCKERFILE_PATH` | `Dockerfile.railway` |
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_KEY` | Store a generated Laravel key as a Railway service variable |
| `APP_URL` | The API service's public HTTPS origin |
| `BOOKHIVE_WEB_ORIGINS` | The Flutter web origin |
| `DB_CONNECTION`, `DB_DATABASE` | `sqlite`, `/var/www/storage/database/bookhive.sqlite` for the isolated demo |
| `MONGO_CONNECTION_STRING`, `MONGO_DATABASE` | The application credential for the Atlas cluster and the dedicated catalog database |
| `BOOKHIVE_SEED_DEMO` | Set to `1` to load 30 fictional listings and their original covers into `bookhive_demo` |
| `BOOKHIVE_REPORT_EGRESS` | Set to `1` to report the current outbound IPv4 address in the private runtime logs |

Allow the API instance's outbound IPv4 address in the dedicated Atlas project. On Railway plans with dynamic egress, check the runtime logs again after replacing or moving the instance. The demo seeder runs separately from the HTTP server and skips previously seeded listings.

Verify `GET /up`, then confirm the API returns catalog data from MongoDB. Configure the Flutter deployment with the HTTPS origin followed by `/api` once the catalog check succeeds.
