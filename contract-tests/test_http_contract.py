"""Black-box Flask/PHP parity checks, configured with BASE_URL."""
import os
import re
from pathlib import Path

import pytest
import requests

BASE_URL = os.getenv("BASE_URL", "http://127.0.0.1:5000").rstrip("/")
ORIGIN = os.getenv("CONTRACT_ORIGIN", "http://localhost:5173")
INVENTORY = Path(__file__).parents[1] / "docs" / "migration" / "INVENTORY.md"


def _routes():
    routes = []
    for line in INVENTORY.read_text().splitlines():
        match = re.match(r"\| `([A-Z,]+)` \| `([^`]+)` \| `([^`]+)` \|", line)
        if not match:
            continue
        methods, path, auth = match.groups()
        if auth == "public":
            continue
        for method in methods.split(","):
            concrete_path = re.sub(r"<path:([^>]+)>|<([^>]+)>", lambda m: "contract-test-file" if m.group(1) else "contract-test-id", path)
            routes.append((method, concrete_path, path))
    return routes


@pytest.fixture(scope="module")
def http():
    session = requests.Session()
    session.trust_env = False
    yield session
    session.close()


@pytest.mark.parametrize("method,path,source_path", _routes())
def test_protected_routes_require_a_valid_session(http, method, path, source_path):
    headers = {"Origin": ORIGIN} if method not in {"GET", "HEAD", "OPTIONS"} else {}
    response = http.request(method, BASE_URL + path, headers=headers, timeout=10, allow_redirects=False)
    assert response.status_code == 401, f"{method} {source_path}: {response.status_code} {response.text[:300]}"
    assert response.headers.get("content-type", "").startswith("application/json")
    assert response.json().get("error") in {"No authorization token", "Invalid or expired token"}


def test_root_response_shape(http):
    response = http.get(BASE_URL + "/", timeout=10, allow_redirects=False)
    assert response.status_code == 200
    assert response.json() == {
        "status": "ok",
        "message": "Uchaguzi360 API is running",
        "version": "1.0.0",
    }


def test_health_response_shape(http):
    response = http.get(BASE_URL + "/health", timeout=10, allow_redirects=False)
    assert response.status_code in {200, 503}
    assert set(response.json()) == {"status", "database", "redis", "version"}


def test_unknown_route_is_json_404(http):
    response = http.get(BASE_URL + "/api/contract-test-missing", timeout=10, allow_redirects=False)
    assert response.status_code == 404
    assert response.json() == {"error": "Not found"}


def test_wrong_method_is_json_405(http):
    response = http.patch(BASE_URL + "/api/auth/me", timeout=10, allow_redirects=False)
    assert response.status_code == 405
    assert response.json() == {"error": "Method not allowed"}


def test_cors_preflight_allows_credentials(http):
    response = http.options(
        BASE_URL + "/api/auth/login",
        headers={
            "Origin": ORIGIN,
            "Access-Control-Request-Method": "POST",
            "Access-Control-Request-Headers": "content-type,authorization",
        },
        timeout=10,
        allow_redirects=False,
    )
    assert response.status_code in {200, 204}
    assert response.headers.get("Access-Control-Allow-Origin") == ORIGIN
    assert response.headers.get("Access-Control-Allow-Credentials") == "true"


def test_mutating_cookie_auth_requires_origin(http):
    response = http.post(
        BASE_URL + "/api/auth/logout",
        headers={"Cookie": "auth_token=invalid"},
        timeout=10,
        allow_redirects=False,
    )
    assert response.status_code == 403
    assert response.json() == {"error": "CSRF validation failed"}


def test_public_poll_not_found_is_json(http):
    response = http.get(BASE_URL + "/api/public/poll/contract-missing-token", timeout=10, allow_redirects=False)
    assert response.status_code == 404
    assert response.json() == {"error": "Poll not found"}


def test_empty_daraja_callback_validation(http):
    response = http.post(
        BASE_URL + "/api/daraja/callback",
        json={},
        timeout=10,
        allow_redirects=False,
    )
    assert response.status_code == 400
    assert response.json() == {"ResultCode": 1, "ResultDesc": "Invalid callback data"}


def test_sms_delivery_report_acknowledges_public_webhook(http):
    response = http.post(BASE_URL + "/api/sms/delivery-report", json={}, timeout=10, allow_redirects=False)
    assert response.status_code == 200
    assert response.json() == {"ok": True}


def test_oversized_request_has_json_413(http):
    response = http.post(
        BASE_URL + "/api/auth/login",
        data=b"x" * (16 * 1024 * 1024 + 1),
        headers={"Content-Type": "application/json"},
        timeout=30,
        allow_redirects=False,
    )
    assert response.status_code == 413
    assert response.json() == {"error": "Request entity too large"}


def test_cookie_attributes_when_signup_succeeds(http):
    response = http.post(
        BASE_URL + "/api/auth/signup",
        headers={"Origin": ORIGIN},
        json={"email": f"contract-{os.getpid()}@example.test", "password": "ContractPass1!", "role": "agent"},
        timeout=10,
        allow_redirects=False,
    )
    assert response.status_code == 201, response.text[:300]
    cookie = response.headers.get("Set-Cookie", "").lower()
    assert "auth_token=" in cookie
    assert "httponly" in cookie
    assert "path=/" in cookie
    assert "samesite=lax" in cookie
    if os.getenv("EXPECT_SECURE_COOKIE", "false").lower() == "true":
        assert "secure" in cookie


@pytest.mark.skipif(os.getenv("EXPECT_RATE_LIMIT", "false").lower() != "true", reason="run against a server with rate limiting enabled")
def test_signup_rate_limit_returns_json_429(http):
    responses = [
        http.post(
            BASE_URL + "/api/auth/signup",
            headers={"Origin": ORIGIN},
            json={"email": "invalid", "password": "bad"},
            timeout=10,
            allow_redirects=False,
        )
        for _ in range(6)
    ]
    assert responses[-1].status_code == 429
    assert responses[-1].json().get("error") == "Rate limit exceeded"
    assert "retry_after" in responses[-1].json()
