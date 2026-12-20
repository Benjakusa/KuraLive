# Existing environment variables

Reviewed from `backend/config.py`, `backend/.env.example`, the repository root
`.env.example`, `docker-compose.yml`, `render.yaml`, and `k8s/*.yaml` on
2026-12-20. The Flask app reads the following directly or through its helpers.

| Variable | Flask use/default | Declared in |
|---|---|---|
| `SECRET_KEY` | Required, at least 32 characters | backend `.env.example`, root example, Compose, Render |
| `DATABASE_URL` | Required; psycopg pool URL | both examples, Compose, Render, K8s secret |
| `DATABASE_URL_DIRECT` | Not read by `config.py` or `database.py` | root example, Compose |
| `REDIS_URL` | Optional; cache and limiter; blank means in-memory cache/rate limits | both examples, Compose, Render |
| `FRONTEND_URL` | CORS origin; defaults to `http://localhost:5173` | both examples, Compose, Render |
| `FLASK_DEBUG` | Boolean; defaults false | root example, Compose, Render |
| `MAX_PAGE_SIZE` | Integer; Flask default 200 | root example says 1000 |
| `DEFAULT_PAGE_SIZE` | Integer; Flask default 50 | root example says 100 |
| `DISABLE_RATE_LIMIT` | Boolean; defaults false | root example (commented) |
| `DARAJA_ENV` | `sandbox` or `production`; default sandbox | both examples, Compose, Render |
| `DARAJA_CONSUMER_KEY` | Daraja production credentials | both examples, Compose, Render |
| `DARAJA_CONSUMER_SECRET` | Daraja production credentials | both examples, Compose, Render |
| `DARAJA_PASSKEY` | Daraja production credentials | both examples, Compose, Render |
| `DARAJA_SHORT_CODE` | Default `174379` (sandbox) | both examples, Compose, Render |
| `RESEND_API_KEY` | Email service credential | both examples, Compose, Render |
| `TWILIO_ACCOUNT_SID` | Twilio credential | both examples, Compose, Render |
| `TWILIO_AUTH_TOKEN` | Twilio credential | both examples, Compose, Render |
| `TWILIO_PHONE_NUMBER` | Twilio sender | both examples, Compose, Render |
| `TALKINGAFRICA_BASE_URL` | Optional provider endpoint | both examples, Render |
| `TALKINGAFRICA_API_KEY` | Optional provider credential | both examples, Render |
| `TALKINGAFRICA_SENDER_ID` | Defaults to `Uchaguzi360` | both examples, Render |
| `TALKINGAFRICA_SHORTCODE` | Optional provider shortcode | both examples, Render |
| `FACEBOOK_APP_ID`, `FACEBOOK_APP_SECRET` | Social OAuth | backend `.env.example` |
| `TWITTER_CLIENT_ID`, `TWITTER_CLIENT_SECRET` | Social OAuth | backend `.env.example` |
| `INSTAGRAM_APP_ID`, `INSTAGRAM_APP_SECRET` | Social OAuth | backend `.env.example` |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | Optional S3 credentials | read by `backend/utils/storage.py`; absent from examples and Render |
| `AWS_REGION` | S3 region, default `us-east-1` | read by storage helper; absent from examples and Render |
| `AWS_S3_BUCKET_NAME` | S3 bucket | read by storage helper; absent from examples and Render |
| `UPLOAD_FOLDER` | Local upload folder; Flask default `<backend>/uploads` | both examples, Compose |
| `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` | Compose database initialization | Compose only |
| `PORT` | Flask listen port; default 5000 | `backend/app.py` runtime |
| `MAX_CONTENT_LENGTH` | Fixed at 16 MiB in `Config`; not environment-backed | `backend/config.py` |

## Config mismatches to resolve in the port

- The root example advertises `MAX_PAGE_SIZE=1000` and
  `DEFAULT_PAGE_SIZE=100`; Flask's actual defaults are 200 and 50.
- `DATABASE_URL_DIRECT` appears in the example and Compose environment but is
  unused by the current Flask database module.
- S3 variables are read directly in `utils/storage.py` but are missing from the
  checked-in environment examples and Render configuration.
- `POSTGRES_*` only configure the local Compose database and should not be
  treated as application credentials for a managed deployment.
