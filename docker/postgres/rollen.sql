-- =============================================================================
-- Fundus: Datenbankrollen und Schema einrichten (einmalig, als Superuser)
-- =============================================================================
--
-- Aufruf (psql-Variablen für die Kennwörter):
--   psql -v ON_ERROR_STOP=1 -U postgres -d fundus \
--        -v owner_kennwort=... -v app_kennwort=... -v sicherung_kennwort=... \
--        -f docker/postgres/rollen.sql
--
-- Im Docker-Compose-Betrieb ruft docker/postgres/10-rollen.sh diese Datei beim
-- ersten Start des Datenbank-Containers auf. In der CI ruft sie der Test-Job auf.
--
-- Danach arbeitet niemand mehr als Superuser mit der Fundus-Datenbank
-- (Entscheidung E-06, docs/technik/entscheidungen.md).

-- Eigentümer des Schemas: führt die Migrationen aus (DDL erlaubt).
CREATE ROLE fundus_owner LOGIN PASSWORD :'owner_kennwort';

-- Die laufende Anwendung: kein Eigentum, kein DDL. Welche Tabellen sie lesen
-- oder schreiben darf, vergibt jede Migration ausdrücklich mit GRANT.
CREATE ROLE fundus_app LOGIN PASSWORD :'app_kennwort';

-- Für die Sicherung mit pg_dump: darf nur lesen.
CREATE ROLE fundus_sicherung LOGIN PASSWORD :'sicherung_kennwort';

-- Niemand außer den Fundus-Rollen soll sich mit der Datenbank verbinden.
REVOKE ALL ON DATABASE :"DBNAME" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"DBNAME" TO fundus_owner, fundus_app, fundus_sicherung;

-- Im Schema "public" darf seit PostgreSQL 15 ohnehin niemand mehr Tabellen anlegen;
-- wir sagen es trotzdem ausdrücklich.
REVOKE CREATE ON SCHEMA public FROM PUBLIC;

-- Eigenes Schema für alle Fundus-Tabellen, im Besitz von fundus_owner.
CREATE SCHEMA fundus AUTHORIZATION fundus_owner;
GRANT USAGE ON SCHEMA fundus TO fundus_app, fundus_sicherung;

-- Die Sicherungsrolle darf automatisch alles lesen, was fundus_owner künftig anlegt.
ALTER DEFAULT PRIVILEGES FOR ROLE fundus_owner IN SCHEMA fundus
    GRANT SELECT ON TABLES TO fundus_sicherung;
ALTER DEFAULT PRIVILEGES FOR ROLE fundus_owner IN SCHEMA fundus
    GRANT SELECT ON SEQUENCES TO fundus_sicherung;

-- Erweiterungen kann nur der Superuser anlegen. btree_gist braucht PostgreSQL für
-- zeitliche Schlüssel über normale Spalten (z. B. "partner_id, gueltig WITHOUT OVERLAPS").
CREATE EXTENSION IF NOT EXISTS btree_gist SCHEMA public;

-- pg_trgm: fehlertolerante Suche im Adressverzeichnis über Trigramme („Manheim“ findet „Mannheim“; 18.7, E-55).
-- Bestehende Installationen bekommen sie beim nächsten Start über fundus:erststart.
CREATE EXTENSION IF NOT EXISTS pg_trgm SCHEMA public;
