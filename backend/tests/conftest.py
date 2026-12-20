import os
import sys
import pytest
from flask.testing import FlaskClient

os.environ.setdefault("SECRET_KEY", "test-secret-key-for-testing-only")
os.environ.setdefault(
    "DATABASE_URL",
    "postgresql://postgres:postgres@localhost:5432/uchaguzi360_test",
)
os.environ.setdefault("FLASK_DEBUG", "false")


class HTTPSFlaskClient(FlaskClient):
    def open(self, *args, **kwargs):
        kwargs.setdefault("base_url", "https://localhost")
        if kwargs.get("method", "GET").upper() in {"POST", "PUT", "PATCH", "DELETE"}:
            headers = dict(kwargs.get("headers") or {})
            if not any(key.lower() == "origin" for key in headers):
                headers["Origin"] = "http://localhost:5173"
            kwargs["headers"] = headers
        return super().open(*args, **kwargs)

sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))


@pytest.fixture(scope="session")
def app():
    from app import app as _app

    _app.config["TESTING"] = True
    _app.config["DEBUG"] = False
    _app.config["WTF_CSRF_ENABLED"] = False
    yield _app


@pytest.fixture(scope="session")
def client(app):
    # Production Flask-Talisman redirects HTTP requests when debug is disabled.
    app.test_client_class = HTTPSFlaskClient
    return app.test_client()


@pytest.fixture(scope="session")
def db_pool():
    from database import init_pool, close_pool

    init_pool()
    yield
    close_pool()


@pytest.fixture
def db(db_pool):
    from database import query

    tables = [
        "user_sessions",
        "poll_votes",
        "polls",
        "sms_campaigns",
        "sms_contacts",
        "sms_templates",
        "payment_history",
        "subscriptions",
        "elections",
        "stations",
        "audit_log",
        "password_reset_tokens",
        "users",
    ]
    for t in tables:
        query(f"DELETE FROM {t}")
    yield
