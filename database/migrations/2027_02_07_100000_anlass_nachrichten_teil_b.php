<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nachrichten zu weiteren Anlässen und Systemmails im Kommunikationsverlauf (Fachkonzept 11.3; 23.11.2026,
 * Backlog 17, Teil B).
 *
 * Vier Zwecke für die Anlässe Widerruf, Kontowechsel, Beitragsänderung und Streichung, alle Pflichtkommunikation aus
 * der Mitgliedschaft (keine Einwilligung), E-Mail oder Brief:
 *
 *   mandat_widerruf       Bestätigung, dass ein SEPA-Mandat widerrufen ist
 *   mandat_kontowechsel   Mitteilung, dass das Mandat auf ein anderes Konto umgestellt ist
 *   beitragsaenderung     Mitteilung über einen geänderten Beitrag
 *   streichung            Mitteilung über die Streichung von der Mitgliederliste
 *
 * Tabelle systemmail: Systemmails an einen bekannten Partner (Portal-Zugang, Anmeldelink, Änderungsmeldung …) mit
 * vollem Inhalt, damit der Kommunikationsverlauf zeigt, was die Person bekommen hat (23.11.2026). Anmelde- und
 * Bestätigungslinks stehen dort nur unkenntlich; der CHECK sichert, dass kein langer Schlüssel in einer Adresse
 * steht. Ereignistabelle ohne Änderungsprotokoll wie die Ablage-Tabellen (2027_01_25): Der Inhalt enthält Namen und
 * soll mit der Anonymisierung verschwinden, nicht im Protokoll stehen bleiben. Die Anwendung darf anfügen und löschen,
 * nie ändern (Rechte::verknuepfen).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['mandat_widerruf', 'Bestätigung des Mandatswiderrufs'],
            ['mandat_kontowechsel', 'Mitteilung zum Kontowechsel'],
            ['beitragsaenderung', 'Mitteilung zur Beitragsänderung'],
            ['streichung', 'Mitteilung über die Streichung'],
        ] as [$schluessel, $bezeichnung]) {
            DB::insert(
                'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
                 values (?, ?, ?, ?, ?, ?::text[], ?)',
                [$schluessel, $bezeichnung, true, 'nie', null, '{email,brief}', 'email'],
            );
        }

        DB::statement(<<<'SQL'
            create table systemmail (
                id           bigint generated always as identity primary key,
                partner_id   bigint      not null references partner (id),
                an           text        not null check (an <> ''),
                betreff      text        not null,
                inhalt_html  text        not null,
                gesendet_am  timestamptz not null default now(),
                constraint systemmail_links_unkenntlich check (inhalt_html !~ 'https?://[^\s"<>]*[A-Za-z0-9_-]{32}')
            )
            SQL);
        Rechte::verknuepfen('systemmail');
    }
};
