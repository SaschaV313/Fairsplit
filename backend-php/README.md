# Fairsplit PHP API

Produktionsnahes, frameworkfreies MVP für PHP 8.2 und MySQL 8.0. Die bewusst kleine Codebasis nutzt PDO, einen Front Controller, serverseitige Sessions, CSRF-Schutz, idempotente Schreibzugriffe und transaktionale Ledger-Updates.

## Start

1. `database/schema.sql` in eine leere MySQL-8-Datenbank importieren.
2. `.env.example` als `.env` außerhalb des Webroots bereitstellen und sichere Secrets setzen.
3. Den Document Root des Webservers auf `public/` setzen; Requests an `public/index.php` weiterleiten.
4. Für Produktion PHP-FPM mit OPcache, HTTPS und einem separaten DB-Benutzer mit minimalen Rechten verwenden.

Für lokale Entwicklung: `php -S 127.0.0.1:8080 -t public public/index.php`.

## Struktur

```text
backend-php/
├── config/app.php
├── database/schema.sql
├── public/index.php
├── src/
│   ├── Auth/SessionAuth.php
│   ├── Domain/MoneyAllocator.php
│   ├── Http/{Request,Response,Router}.php
│   ├── Persistence/Database.php
│   ├── Service/{GroupService,TransactionService}.php
│   └── Support/{Env,Id}.php
└── tests/MoneyAllocatorTest.php
```

Die vollständigen Architekturentscheidungen, das Datenmodell und die Endpoint-Liste stehen in `../docs/ARCHITECTURE.md`.
