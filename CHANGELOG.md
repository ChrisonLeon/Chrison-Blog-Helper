# Changelog

## 2027.0.2 central / 2027.0.2 Typecho / 2027.0.1 WordPress

- Central administration: pending-task breakdown and readable business, task and log results.
- Three exclusive user categories: complete blog binding, incomplete configuration and login-only users. Clear counts reconciled to the configuration and session tables.
- Creation time and latest submission time descending, before pagination. Keep sorting and tab context in administrative actions.
- Integrate three production-accepted admin-only patches; add synthetic regression covering cross-page ordering, expired sessions, category transitions and counts.
- No schema, API, V1/V2, plugin version or plugin content changes. The existing central 2027.0.1 service with the three admin patches may continue running normally.

## 2027.0.1 central / 2027.0.2 Typecho / 2027.0.1 WordPress

- Central-first automatic V2 detection and persistent anti-downgrade; legacy V1 only for confirmed old receivers.
- Strict V2 for both new plugins, including ping; preserve endpoints, keys, history and frontend functions.
- Add central administration, image preview, synchronous task records, controlled retries, security checks and incremental migrations.
- Typecho configuration lifecycle fix; WordPress REST/media/schema improvements.
- See docs/PUBLIC-COMPATIBILITY.md for actual test scope and limits.
