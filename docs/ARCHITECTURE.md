# Fairsplit – Systemarchitektur

## Zielbild

Fairsplit ist ein mandantenfähiger Gruppenabrechnungsdienst. Das MVP läuft auf PHP 8.2+ und MySQL 8.0, ist serverseitig gerendert bzw. über eine JSON-API nutzbar und benötigt außer einem Webserver keine proprietäre Infrastruktur.

```mermaid
flowchart TD
  B[Browser / mobile Web-App] --> W[HTTPS Webserver]
  W --> P[PHP Front Controller]
  P --> M[Auth, CSRF, Rate Limit, Authorization]
  M --> A[Application Services]
  A --> D[Domain: Buchungen, Anteile, Salden]
  A --> R[PDO Repositories]
  R --> DB[(MySQL Primary)]
  A --> Q[Outbox Jobs]
  Q --> E[E-Mail / Notifications]
  DB -. später .-> RR[(Read Replicas)]
  W -. statische Assets .-> CDN[CDN]
```

Die Anwendung startet als modularer Monolith. Das ist für ein MVP deutlich robuster und günstiger als Microservices, hält aber klare Modulgrenzen. Rechenintensive Salden- und Export-Jobs können später anhand der Outbox ohne API-Bruch in Worker ausgelagert werden.

## Fachmodell

- **User** ist eine registrierte Identität.
- **Group** ist der Abrechnungsraum, z. B. eine Reise oder Wohngemeinschaft.
- **Group member** ist die kontextuelle Teilnahme eines Users. Einladungen können zunächst Platzhalter-Mitglieder erzeugen und später mit einem registrierten User verknüpft werden.
- **Subgroup** bildet eine Familie oder andere Abrechnungseinheit innerhalb genau einer Gruppe ab.
- **Transaction** ist eine Einnahme oder Ausgabe. Betrag wird immer als Integer in kleinster Währungseinheit gespeichert.
- **Allocation target** kann ein Mitglied oder eine Untergruppe sein. Beim Buchen wird jede Zielgruppe in unveränderliche `transaction_shares` je Mitglied aufgelöst. Spätere Familienänderungen verändern historische Buchungen daher nicht.
- **Settlement** dokumentiert eine empfohlene oder bestätigte Ausgleichszahlung. PayPal/Wero sind im MVP nur Deep-Links bzw. Zahlungsadressen; Fairsplit bewegt kein Geld.

### Aufteilungsarten

`equal` verteilt Rest-Cents deterministisch nach Mitglieds-ID. `weight` verteilt proportional nach ganzzahligen Gewichten. `exact` verlangt exakte Teilbeträge, deren Summe dem Buchungsbetrag entspricht. Eine Untergruppe zählt bei `equal` standardmäßig als eine Einheit; optional kann die UI sie in ihre Mitglieder auflösen.

## Sicherheitsmodell

- Argon2id-Passworthashes, rotierbare serverseitige Sessions, `Secure`/`HttpOnly`/`SameSite=Lax` Cookies.
- CSRF-Token für Cookie-authentifizierte Schreibzugriffe; CORS bleibt same-origin.
- Jede Gruppenabfrage enthält eine serverseitige Membership-/Rollenprüfung. IDs sind zufällige UUIDv7/ULID-kompatible Strings und keine Autorisierung.
- Prepared Statements, strikte JSON-Validierung, Beträge ausschließlich als Integer.
- Zahlungskennungen sind personenbezogene Daten: verschlüsselte Spalte für die Kennung, separat gespeicherter maskierter Anzeigewert, nie in Logs.
- Einladungs- und Verifizierungstokens werden nur gehasht gespeichert und verfallen.
- Idempotency-Key für Buchungen und Settlements; Datenbanktransaktion mit `SELECT ... FOR UPDATE` schützt vor Doppelbuchungen.
- Audit Log für Rollen-, Buchungs- und Zahlungsdatenänderungen. Löschung erfolgt zunächst als Soft Delete; gesetzliche Aufbewahrung und DSGVO-Prozess sind vor Launch juristisch festzulegen.

## Skalierung

1. Stateless PHP-FPM hinter Load Balancer; Sessions liegen in MySQL, später Redis.
2. Indizes beginnen mit `group_id` und zeitlicher Sortierung. Keyset Pagination statt großer Offsets.
3. Salden werden zunächst aus unveränderlichen Shares berechnet und in `group_balance_cache` materialisiert. Jede Buchung erhöht `groups.ledger_version`; Cache und API tragen diese Version.
4. Outbox Pattern koppelt E-Mail, Webhooks und spätere Zahlungsintegrationen von der Request-Transaktion ab.
5. Bei hoher Last: Read Replicas für Aktivitäten, Redis für Rate Limits/Cache, Queue Worker für Exporte, getrennte Ledger-Datenbank erst nach gemessenem Bedarf.

## API

Alle Antworten sind JSON, Fehler verwenden `{ "error": { "code", "message", "fields?" } }`. Pfade sind unter `/api/v1` versioniert.

| Methode | Endpoint | Zweck |
|---|---|---|
| POST | `/auth/register` | Konto anlegen |
| POST | `/auth/login` | Session anlegen |
| POST | `/auth/logout` | Session widerrufen |
| GET | `/me` | Profil und Zahlungsziele |
| PUT | `/me/payment-handles/{provider}` | PayPal/Wero hinterlegen |
| GET/POST | `/groups` | Gruppen lesen/anlegen |
| GET/PATCH | `/groups/{id}` | Gruppe lesen/ändern |
| POST | `/groups/{id}/invites` | Person/Familie einladen |
| GET/POST | `/groups/{id}/subgroups` | Familien verwalten |
| POST | `/groups/{id}/subgroups/{sid}/members` | Familienmitglied zuordnen |
| GET/POST | `/groups/{id}/transactions` | Buchungen paginiert lesen/anlegen |
| GET/PATCH/DELETE | `/groups/{id}/transactions/{tid}` | Buchung ändern/stornieren |
| GET | `/groups/{id}/balances` | Salden je Mitglied und Familie |
| POST | `/groups/{id}/settlement-plan` | Minimalen Ausgleich berechnen |
| POST | `/groups/{id}/settlements` | Zahlung als erledigt markieren |

## UI-Architektur

Die Web-App nutzt vier fachliche Hauptbereiche: Übersicht, Aktivitäten, Personen & Familien und Abrechnen. Das Buchungsformular ist ein fokussierter Dialog mit progressiver Offenlegung: Beschreibung/Betrag → Zahlender → Beteiligte → Aufteilung prüfen. Auf Mobilgeräten liegt die Hauptnavigation unten; Tabellen werden als Karten dargestellt.

Zustand wird in drei Ebenen getrennt: URL für Navigation/Filter, Serverzustand aus der API und ausschließlich flüchtiger Formularzustand im Client. Optimistische Updates sind nur mit Idempotency-Key erlaubt; Geldbeträge werden nach der Serverantwort final angezeigt.

## Nicht im MVP

Keine echte Zahlungsinitiierung, keine Bankkonten, keine automatische Währungsumrechnung, kein Offline-Ledger und keine algorithmische Schuldoptimierung nach sozialen Präferenzen. Mehrwährungsgruppen speichern zwar die Währung je Gruppe, erlauben im MVP aber nur eine Währung pro Gruppe.
