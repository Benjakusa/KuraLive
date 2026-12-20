# Browser E2E results

## Manager signup and dashboard smoke

| Item | Result |
|---|---|
| Browser | Google Chrome 142, headless Chromium |
| Frontend | React production bundle served by nginx at `http://localhost:5174` |
| Backend | Laravel Octane/RoadRunner at the same origin through nginx `/api` proxy |
| Journey | Register manager → create account → redirect to `/manager` → load dashboard data |
| Result | Passed on desktop and 390×844 mobile viewport |
| API calls after signup | `GET /subscriptions`, `/elections`, `/stations`, `/agents`, `/results`: all 200 |
| Screenshots | `test-reports/login-desktop.png`, `manager-dashboard-desktop.png`, `login-mobile.png`, `manager-dashboard-mobile.png` |

Run it with a local Playwright install and Chrome:

```sh
npm install --prefix /tmp/kuralive-e2e playwright
NODE_PATH=/tmp/kuralive-e2e/node_modules \
CHROME_PATH=/usr/bin/google-chrome \
FRONTEND_URL=http://localhost:5174 \
node contract-tests/browser_signup.cjs
```

Repeat with `VIEWPORT=mobile` to exercise the 390×844 mobile layout. Set
`SAVE_SCREENSHOTS=true` to write the four screenshots listed above.

The first unauthenticated `GET /auth/me` and dashboard data probes return 401
before signup, as expected. The authenticated calls after signup all return 200.

## Remaining E2E scope

This covers manager signup and dashboard data on desktop and mobile. Anonymous
voting, forced password reset, logout and reset flows, agent and admin journeys,
manager CRUD modules, provider mock flows, authorization matrix, resilience
checks, screenshot comparison, and post-run SQL assertions remain open. This
document is not a full-application acceptance report.
