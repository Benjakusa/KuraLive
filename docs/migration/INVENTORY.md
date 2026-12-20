# Flask route and environment inventory

Generated from the registered route declarations in `backend/routes/*.py` and the root handlers in `backend/app.py` on 2026-12-20. The registered URL map contains 83 rules including Flask's `/static/<path:filename>` framework rule; this inventory omits that static rule and lists the 82 application rules. Blueprint prefixes are applied exactly as registered in `backend/app.py`.

The route decorators identify auth and explicit rate limits. `5000/hour global` is Flask-Limiter's configured fallback (unless `DISABLE_RATE_LIMIT=true`). The table column lists SQL table names found directly in each handler; indirect repository/helper calls need review. Provider calls are listed when visible in handler source.

Request and response shapes are defined by the linked handlers but have **not yet been captured as executable contract fixtures**. Error, cookie, CORS, CSRF, pagination and duplicate cases also remain to be characterized. Phase 0 is therefore incomplete.

| Method | Path | Auth | Rate limit | Direct SQL tables | External calls | Hot path | Source |
|---|---|---|---|---|---|---|---|
| `GET` | `/` | `public` | `5000/hour global` | see handler | none | no | `backend/app.py:186` |
| `GET` | `/api/admin/all-profiles` | `admin_required` | `5000/hour global` | users | none directly visible | no | `backend/routes/admin_routes.py:196` |
| `GET` | `/api/admin/analytics` | `admin_required` | `5000/hour global` | loads, payment_history, subscriptions | none directly visible | no | `backend/routes/admin_routes.py:236` |
| `GET` | `/api/admin/billing` | `admin_required` | `5000/hour global` | payment_history, users | none directly visible | no | `backend/routes/admin_routes.py:211` |
| `POST` | `/api/admin/billing/<payment_id>/mark-paid` | `admin_required` | `5000/hour global` | payment_history | none directly visible | no | `backend/routes/admin_routes.py:229` |
| `GET` | `/api/admin/clients` | `admin_required` | `5000/hour global` | elections, subscriptions, users | none directly visible | no | `backend/routes/admin_routes.py:88` |
| `DELETE` | `/api/admin/clients/<client_id>` | `admin_required` | `5000/hour global` | elections, results, stations, subscriptions, users | none directly visible | no | `backend/routes/admin_routes.py:171` |
| `PUT` | `/api/admin/clients/<client_id>` | `admin_required` | `5000/hour global` | users | none directly visible | no | `backend/routes/admin_routes.py:151` |
| `PUT` | `/api/admin/clients/<client_id>/status` | `admin_required` | `5000/hour global` | users | none directly visible | no | `backend/routes/admin_routes.py:184` |
| `GET` | `/api/admin/stats` | `admin_required` | `5000/hour global` | Python, results, stations, subscriptions, users | none directly visible | no | `backend/routes/admin_routes.py:50` |
| `GET` | `/api/admin/table-counts` | `admin_required` | `5000/hour global` | in | none directly visible | no | `backend/routes/admin_routes.py:289` |
| `GET` | `/api/admin/table/<table_name>` | `admin_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/admin_routes.py:257` |
| `GET` | `/api/agents` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | yes | `backend/routes/api_routes.py:134` |
| `POST` | `/api/agents` | `login_required` | `5000/hour global` | services | none directly visible | no | `backend/routes/api_routes.py:150` |
| `DELETE` | `/api/agents/<agent_id>` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/api_routes.py:179` |
| `PUT` | `/api/agents/<agent_id>` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/api_routes.py:167` |
| `POST` | `/api/auth/change-password` | `login_required` | `5000/hour global` | user_sessions, users | none directly visible | no | `backend/routes/auth_routes.py:275` |
| `POST` | `/api/auth/forgot-password` | `public` | `3/minute` | password_reset_tokens, users | none directly visible | no | `backend/routes/auth_routes.py:214` |
| `POST` | `/api/auth/login` | `public` | `10/minute` | user_sessions, users | none directly visible | no | `backend/routes/auth_routes.py:126` |
| `POST` | `/api/auth/logout` | `login_required` | `5000/hour global` | user_sessions | none directly visible | no | `backend/routes/auth_routes.py:195` |
| `POST` | `/api/auth/logout-all` | `login_required` | `5000/hour global` | user_sessions | none directly visible | no | `backend/routes/auth_routes.py:205` |
| `GET` | `/api/auth/me` | `login_required` | `5000/hour global` | users | none directly visible | yes | `backend/routes/auth_routes.py:182` |
| `POST` | `/api/auth/reset-password` | `public` | `5/minute` | password_reset_tokens, user_sessions, users | none directly visible | no | `backend/routes/auth_routes.py:239` |
| `POST` | `/api/auth/signup` | `public` | `5/minute` | user_sessions, users | none directly visible | no | `backend/routes/auth_routes.py:76` |
| `GET` | `/api/contacts` | `manager_required` | `5000/hour global` | sms_contacts | none directly visible | no | `backend/routes/contacts_routes.py:142` |
| `DELETE` | `/api/contacts/<cid>` | `manager_required` | `5000/hour global` | sms_contacts | none directly visible | no | `backend/routes/contacts_routes.py:305` |
| `DELETE` | `/api/contacts/group` | `manager_required` | `5000/hour global` | sms_contacts | none directly visible | no | `backend/routes/contacts_routes.py:292` |
| `GET` | `/api/contacts/group-phones` | `manager_required` | `5000/hour global` | config, sms_contacts | none directly visible | no | `backend/routes/contacts_routes.py:262` |
| `GET` | `/api/contacts/groups` | `manager_required` | `5000/hour global` | sms_contacts | none directly visible | no | `backend/routes/contacts_routes.py:194` |
| `POST` | `/api/contacts/import` | `manager_required` | `5000/hour global` | SET, sms_contacts | none directly visible | no | `backend/routes/contacts_routes.py:16` |
| `POST` | `/api/daraja/callback` | `public` | `5000/hour global` | non, payment_history, subscriptions | none directly visible | no | `backend/routes/daraja_routes.py:155` |
| `POST` | `/api/daraja/send-email` | `login_required` | `5000/hour global` | services | none directly visible | no | `backend/routes/daraja_routes.py:283` |
| `POST` | `/api/daraja/stk-push` | `login_required` | `5000/hour global` | subscriptions | HTTP/provider | no | `backend/routes/daraja_routes.py:84` |
| `POST` | `/api/daraja/stk-status` | `login_required` | `5000/hour global` | indirect/helper or none | HTTP/provider | no | `backend/routes/daraja_routes.py:236` |
| `GET` | `/api/elections` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/api_routes.py:63` |
| `POST` | `/api/elections` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/api_routes.py:78` |
| `GET` | `/api/managers` | `manager_required` | `5000/hour global` | users | none directly visible | no | `backend/routes/api_routes.py:438` |
| `GET` | `/api/payment-history` | `login_required` | `5000/hour global` | payment_history | none directly visible | no | `backend/routes/api_routes.py:427` |
| `GET` | `/api/polls` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/poll_routes.py:19` |
| `POST` | `/api/polls` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/poll_routes.py:33` |
| `DELETE` | `/api/polls/<pid>` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/poll_routes.py:64` |
| `GET` | `/api/polls/<pid>` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/poll_routes.py:45` |
| `PUT` | `/api/polls/<pid>` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/poll_routes.py:54` |
| `GET` | `/api/polls/<pid>/results` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/poll_routes.py:71` |
| `GET` | `/api/profile` | `login_required` | `5000/hour global` | users | none directly visible | yes | `backend/routes/api_routes.py:52` |
| `GET` | `/api/public/poll/<share_token>` | `public` | `60/minute` | stations | none directly visible | yes | `backend/routes/poll_routes.py:143` |
| `POST` | `/api/public/poll/<share_token>/vote` | `public` | `20/minute` | indirect/helper or none | none directly visible | yes | `backend/routes/poll_routes.py:184` |
| `GET` | `/api/results` | `login_required` | `5000/hour global` | results | none directly visible | yes | `backend/routes/api_routes.py:188` |
| `POST` | `/api/results` | `login_required` | `5000/hour global` | results, users | none directly visible | yes | `backend/routes/api_routes.py:220` |
| `POST` | `/api/sms/broadcast` | `manager_required` | `5000/hour global` | sms_campaigns | Twilio | no | `backend/routes/sms_routes.py:70` |
| `GET` | `/api/sms/campaigns` | `manager_required` | `5000/hour global` | sms_campaigns | none directly visible | no | `backend/routes/sms_routes.py:21` |
| `DELETE` | `/api/sms/campaigns/<cid>` | `manager_required` | `5000/hour global` | sms_campaigns | none directly visible | no | `backend/routes/sms_routes.py:60` |
| `POST` | `/api/sms/delivery-report` | `public` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/sms_routes.py:209` |
| `GET` | `/api/sms/templates` | `manager_required` | `5000/hour global` | sms_templates | none directly visible | no | `backend/routes/sms_routes.py:217` |
| `POST` | `/api/sms/templates` | `manager_required` | `5000/hour global` | sms_templates | none directly visible | no | `backend/routes/sms_routes.py:228` |
| `DELETE` | `/api/sms/templates/<tid>` | `manager_required` | `5000/hour global` | sms_templates | none directly visible | no | `backend/routes/sms_routes.py:249` |
| `POST` | `/api/sms/upload-numbers` | `manager_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/sms_routes.py:155` |
| `GET` | `/api/social/accounts` | `manager_required` | `5000/hour global` | social_accounts | none directly visible | no | `backend/routes/social_routes.py:17` |
| `POST` | `/api/social/accounts/<aid>/disconnect` | `manager_required` | `5000/hour global` | social_accounts | none directly visible | no | `backend/routes/social_routes.py:89` |
| `POST` | `/api/social/accounts/connect` | `manager_required` | `5000/hour global` | social_accounts | none directly visible | no | `backend/routes/social_routes.py:36` |
| `GET` | `/api/social/competitors` | `manager_required` | `5000/hour global` | social_competitors | none directly visible | no | `backend/routes/social_routes.py:284` |
| `POST` | `/api/social/competitors` | `manager_required` | `5000/hour global` | social_competitors | none directly visible | no | `backend/routes/social_routes.py:295` |
| `DELETE` | `/api/social/competitors/<cid>` | `manager_required` | `5000/hour global` | social_competitors | none directly visible | no | `backend/routes/social_routes.py:320` |
| `GET` | `/api/social/keywords` | `manager_required` | `5000/hour global` | social_keywords | none directly visible | no | `backend/routes/social_routes.py:242` |
| `POST` | `/api/social/keywords` | `manager_required` | `5000/hour global` | social_keywords | none directly visible | no | `backend/routes/social_routes.py:253` |
| `DELETE` | `/api/social/keywords/<kid>` | `manager_required` | `5000/hour global` | social_keywords | none directly visible | no | `backend/routes/social_routes.py:274` |
| `GET` | `/api/social/mentions` | `manager_required` | `5000/hour global` | social_mentions | none directly visible | no | `backend/routes/social_routes.py:230` |
| `GET` | `/api/social/metrics` | `manager_required` | `5000/hour global` | social_metrics | none directly visible | no | `backend/routes/social_routes.py:181` |
| `POST` | `/api/social/metrics` | `manager_required` | `5000/hour global` | SET, social_metrics | none directly visible | no | `backend/routes/social_routes.py:200` |
| `GET` | `/api/social/posts` | `manager_required` | `5000/hour global` | scheduled_posts | none directly visible | no | `backend/routes/social_routes.py:99` |
| `POST` | `/api/social/posts` | `manager_required` | `5000/hour global` | scheduled_posts | none directly visible | no | `backend/routes/social_routes.py:114` |
| `DELETE` | `/api/social/posts/<pid>` | `manager_required` | `5000/hour global` | scheduled_posts | none directly visible | no | `backend/routes/social_routes.py:171` |
| `PUT` | `/api/social/posts/<pid>` | `manager_required` | `5000/hour global` | scheduled_posts | none directly visible | no | `backend/routes/social_routes.py:143` |
| `GET` | `/api/stations` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | yes | `backend/routes/api_routes.py:94` |
| `POST` | `/api/stations` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/api_routes.py:113` |
| `DELETE` | `/api/stations/<station_id>` | `login_required` | `5000/hour global` | indirect/helper or none | none directly visible | no | `backend/routes/api_routes.py:125` |
| `GET` | `/api/subscriptions` | `login_required` | `5000/hour global` | subscriptions | none directly visible | no | `backend/routes/api_routes.py:355` |
| `POST` | `/api/subscriptions/activate` | `login_required` | `5000/hour global` | subscriptions | none directly visible | no | `backend/routes/api_routes.py:402` |
| `POST` | `/api/subscriptions/upgrade` | `login_required` | `5000/hour global` | subscriptions | none directly visible | no | `backend/routes/api_routes.py:374` |
| `POST` | `/api/upload` | `login_required` | `5000/hour global` | config, utils | none directly visible | no | `backend/routes/api_routes.py:281` |
| `GET` | `/health` | `public` | `5000/hour global` | see handler | DB/Redis | no | `backend/app.py:191` |
| `GET` | `/uploads/<path:filename>` | `login_required` | `5000/hour global` | see handler | S3/local storage | no | `backend/app.py:248` |
