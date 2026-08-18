# Fairsplit

Fairsplit ist ein skalierbares MVP zur gemeinsamen Erfassung und Abrechnung von Einnahmen und Ausgaben in Gruppen. Einzelne Personen können zusätzlich Familien oder anderen Untergruppen angehören. Buchungen lassen sich allen Beteiligten oder gezielt Personen und Untergruppen zuordnen; für den Ausgleich können PayPal- und Wero-Zahlungsziele hinterlegt werden.

## Projektumfang

- Responsive Web-Oberfläche für Übersicht, Aktivitäten, Personen/Familien und Abrechnung
- PHP-8.2-API für einen Standard-Webserver
- MySQL-8-Schema mit unveränderlichen Buchungsanteilen und Audit-Strukturen
- Gleichmäßige, gewichtete und exakte Aufteilung von Beträgen
- Gruppen, Einladungen, Familien/Untergruppen und Mitglieder
- Salden sowie minimierter Zahlungsausgleich
- PayPal-/Wero-Zahlungsziele; die Anwendung bewegt selbst kein Geld

## Struktur

```text
app/                  Web-Oberfläche und interaktiver Prototyp
backend-php/          Produktionsnaher PHP/MySQL-MVP
docs/ARCHITECTURE.md  Architektur, Fachmodell, Sicherheit und API
```

Die Oberfläche verwendet für die gehostete Produktdemo React/Vinext. Der eigentliche Server-MVP unter `backend-php/` läuft unabhängig davon auf PHP 8.2+ und MySQL 8.0.

## PHP/MySQL starten

1. `backend-php/database/schema.sql` in eine leere MySQL-8-Datenbank importieren.
2. `backend-php/.env.example` nach `backend-php/.env` kopieren und sichere Werte eintragen.
3. Den Document Root des Webservers auf `backend-php/public/` setzen.
4. HTTPS, PHP-FPM mit OPcache und einen Datenbankbenutzer mit minimalen Rechten verwenden.

Lokal kann die API aus `backend-php/` mit folgendem Befehl gestartet werden:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
```

Weitere Details stehen in [der Systemarchitektur](docs/ARCHITECTURE.md) und in der [Backend-Dokumentation](backend-php/README.md).
