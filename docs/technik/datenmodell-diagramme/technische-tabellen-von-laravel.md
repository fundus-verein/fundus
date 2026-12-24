# Technische Tabellen von Laravel

<!-- Erzeugt von scripts/er-diagramme.php aus dem migrierten Schema. Nicht von Hand ändern. -->

Teil der [ER-Diagramme](../datenmodell-diagramme.md); Bedeutung der Tabellen und Spalten im Datenwörterbuch [datenmodell.md](../datenmodell.md). Lesehilfe auf der Übersichtsseite.

Tabellen: `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, `sessions`.

```mermaid
erDiagram
    cache {
        varchar key PK
        text value
        bigint expiration
    }
    cache_locks {
        varchar key PK
        varchar owner
        bigint expiration
    }
    failed_jobs {
        bigint id PK
        varchar uuid UK
        varchar connection
        varchar queue
        text payload
        text exception
        timestamp failed_at
    }
    job_batches {
        varchar id PK
        varchar name
        integer total_jobs
        integer pending_jobs
        integer failed_jobs
        text failed_job_ids
        text options
        integer cancelled_at
        integer created_at
        integer finished_at
    }
    jobs {
        bigint id PK
        varchar queue
        text payload
        smallint attempts
        integer reserved_at
        integer available_at
        integer created_at
    }
    migrations {
        integer id PK
        varchar migration
        integer batch
    }
    password_reset_tokens {
        varchar email PK
        varchar token
        timestamp created_at
    }
    sessions {
        varchar id PK
        bigint user_id
        varchar ip_address
        text user_agent
        text payload
        integer last_activity
    }
```
